<?php
require_once 'includes/auth.php';
require_once 'includes/functions.php';

if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$user = $auth->getCurrentUser();
$success = '';
$error = '';

// AJAX: Return interaction details
if (isset($_GET['action']) && $_GET['action'] === 'details') {
    header('Content-Type: application/json');
    $interactionId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($interactionId <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Invalid interaction id']);
        exit;
    }
    $interaction = $functions->getInteractionById($interactionId, $user['id']);
    if (!$interaction) {
        echo json_encode(['ok' => false, 'error' => 'Interaction not found']);
        exit;
    }
    $comments = $functions->getInteractionComments($interactionId);
    echo json_encode([
        'ok' => true,
        'interaction' => $interaction,
        'comments' => $comments,
    ]);
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $interactionType = $_POST['interaction_type'] ?? '';
    $locationValue = $_POST['location'] ?? null;

    // Server-side validation: require location for visits
    if ($interactionType === 'visit' && (is_null($locationValue) || trim($locationValue) === '')) {
        $error = 'Location is required for a physical visit.';
    }

    $data = [
        ':user_id' => $user['id'],
        ':client_name' => $_POST['client_name'] ?? '',
        ':contact' => $_POST['contact_number'] ?? null,
        ':type' => $interactionType,
        ':location' => $locationValue,
        ':notes' => $_POST['notes'] ?? '',
        ':requirements' => $_POST['requirements'] ?? null,
        ':image' => null,
        ':follow_up' => !empty($_POST['follow_up_date']) ? $_POST['follow_up_date'] : null
    ];

    // Handle file upload or camera capture
    $image_data = null;
    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $image_data = $_FILES['image'];
    } elseif (isset($_POST['camera_image']) && !empty($_POST['camera_image'])) {
        $image_data = $_POST['camera_image'];
    }

    if ($image_data) {
        $upload_dir = 'uploads/interactions/';
        if (!is_dir($upload_dir)) {
            if (!mkdir($upload_dir, 0777, true)) {
                $error = 'Failed to create directory: ' . error_get_last()['message'];
            }
        }
        
        if (is_array($image_data)) {
            // File upload
            $file_extension = pathinfo($image_data['name'], PATHINFO_EXTENSION);
            $filename = uniqid() . '.' . $file_extension;
            $filepath = $upload_dir . $filename;
            
            if (!move_uploaded_file($image_data['tmp_name'], $filepath)) {
                $error = 'Failed to move uploaded file: ' . error_get_last()['message'];
            } else {
                $data[':image'] = $filename;
                chmod($filepath, 0666); // Make file readable and writable
            }
        } else {
            // Camera capture (base64)
            $image_data = str_replace('data:image/png;base64,', '', $image_data);
            $image_data = str_replace(' ', '+', $image_data);
            $filename = uniqid() . '_camera.png';
            $filepath = $upload_dir . $filename;
            
            $decoded_data = base64_decode($image_data);
            if ($decoded_data === false) {
                $error = 'Failed to decode base64 image data';
            } else if (file_put_contents($filepath, $decoded_data) === false) {
                $error = 'Failed to save camera image: ' . error_get_last()['message'];
            } else {
                $data[':image'] = $filename;
                chmod($filepath, 0666); // Make file readable and writable
            }
        }
    }

    if (empty($error) && $functions->addInteraction($data)) {
        $interaction_id = $functions->conn->lastInsertId();
        
        // Add initial comment if provided
        if (!empty($_POST['initial_comment'])) {
            $comment_query = "INSERT INTO interaction_comments (interaction_id, user_id, comment, created_at) 
                             VALUES (:interaction_id, :user_id, :comment, NOW())";
            $stmt = $functions->conn->prepare($comment_query);
            $stmt->execute([
                ':interaction_id' => $interaction_id,
                ':user_id' => $user['id'],
                ':comment' => $_POST['initial_comment']
            ]);
        }
        
        $success = 'Interaction recorded successfully!';
    } else if (empty($error)) {
        $error = 'Failed to record interaction. Please try again.';
    }
}

// Handle comment submission
if (isset($_POST['add_comment'])) {
    $interaction_id = $_POST['interaction_id'];
    $comment = $_POST['comment_text'];
    
    $query = "INSERT INTO interaction_comments (interaction_id, user_id, comment, created_at) 
              VALUES (:interaction_id, :user_id, :comment, NOW())";
    $stmt = $functions->conn->prepare($query);
    if ($stmt->execute([
        ':interaction_id' => $interaction_id,
        ':user_id' => $user['id'],
        ':comment' => $comment
    ])) {
        $success = 'Comment added successfully!';
    } else {
        $error = 'Failed to add comment.';
    }
}

$user_interactions = $functions->getUserInteractions($user['id']);

// Get comments for interactions
$interaction_comments = [];
if (count($user_interactions) > 0) {
    $interaction_ids = array_column($user_interactions, 'id');
    $placeholders = str_repeat('?,', count($interaction_ids) - 1) . '?';
    
    $query = "SELECT ic.*, u.name as user_name 
              FROM interaction_comments ic 
              JOIN users u ON ic.user_id = u.id 
              WHERE ic.interaction_id IN ($placeholders) 
              ORDER BY ic.created_at DESC";
    $stmt = $functions->conn->prepare($query);
    $stmt->execute($interaction_ids);
    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($comments as $comment) {
        $interaction_comments[$comment['interaction_id']][] = $comment;
    }
}
?>

<?php include 'includes/header.php'; ?>

<div class="p-6">
    <!-- Header Section -->
    <div class="mb-8">
        <h2 class="text-3xl font-bold text-gray-800">Client Interactions</h2>
        <p class="text-gray-600 mt-2">Record and manage your client visits and calls</p>
    </div>

    <!-- Success/Error Messages -->
    <?php if ($success): ?>
    <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg mb-6 flex items-center">
        <i class="fas fa-check-circle mr-3 text-lg"></i>
        <?php echo $success; ?>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg mb-6 flex items-center">
        <i class="fas fa-exclamation-circle mr-3 text-lg"></i>
        <?php echo $error; ?>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-8">
        <!-- Add Interaction Form -->
        <div class="xl:col-span-2">
            <div class="bg-white rounded-xl shadow-lg p-6">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-xl font-bold text-gray-800">Add New Interaction</h3>
                    <div class="flex items-center space-x-2 text-sm text-gray-500">
                        <i class="fas fa-info-circle"></i>
                        <span>All fields are required for visits</span>
                    </div>
                </div>
                
                <form method="POST" enctype="multipart/form-data" class="space-y-6" id="interactionForm">
                    <!-- Interaction Type -->
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <label class="block text-sm font-semibold text-gray-700 mb-3">Interaction Type</label>
                        <div class="flex space-x-6">
                            <label class="flex items-center cursor-pointer">
                                <input type="radio" name="interaction_type" value="visit" class="form-radio text-blue-600 h-5 w-5" checked>
                                <span class="ml-3 flex items-center">
                                    <i class="fas fa-walking text-blue-600 text-lg mr-2"></i>
                                    <span class="font-medium">Physical Visit</span>
                                </span>
                            </label>
                            <label class="flex items-center cursor-pointer">
                                <input type="radio" name="interaction_type" value="call" class="form-radio text-green-600 h-5 w-5">
                                <span class="ml-3 flex items-center">
                                    <i class="fas fa-phone-alt text-green-600 text-lg mr-2"></i>
                                    <span class="font-medium">Phone Call</span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <!-- Client Details -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label for="client_name" class="block text-sm font-semibold text-gray-700 mb-2">
                                Client Name *
                                <span class="text-red-500">*</span>
                            </label>
                            <input type="text" id="client_name" name="client_name" 
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200"
                                   placeholder="Enter client name" required>
                        </div>
                        <div>
                            <label for="contact_number" class="block text-sm font-semibold text-gray-700 mb-2">
                                Contact Number
                                <span class="text-gray-500 text-xs">(Optional)</span>
                            </label>
                            <input type="tel" id="contact_number" name="contact_number" 
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200"
                                   placeholder="+1 (555) 123-4567">
                        </div>
                    </div>

                    <!-- Location Section -->
                    <div id="location-section" class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                        <div class="flex items-center justify-between mb-4">
                            <label class="block text-sm font-semibold text-blue-800 flex items-center">
                                <i class="fas fa-map-marker-alt mr-2"></i>
                                Location Details
                                <span class="text-red-500 ml-1">*</span>
                            </label>
                            <button type="button" onclick="getCurrentLocation()" 
                                    class="text-sm bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition duration-200 flex items-center">
                                <i class="fas fa-crosshairs mr-2"></i>
                                Get My Location
                            </button>
                        </div>
                        
                        <div class="space-y-4">
                            <div>
                                <label for="location" class="block text-sm font-medium text-gray-700 mb-2">Address</label>
                                <input type="text" id="location" name="location" 
                                       class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200"
                                       placeholder="Enter client address or use location detection">
                            </div>
                            
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label for="latitude" class="block text-sm font-medium text-gray-700 mb-2">Latitude</label>
                                    <input type="text" id="latitude" name="latitude" readonly
                                           class="w-full px-4 py-3 bg-gray-100 border border-gray-300 rounded-lg text-gray-600">
                                </div>
                                <div>
                                    <label for="longitude" class="block text-sm font-medium text-gray-700 mb-2">Longitude</label>
                                    <input type="text" id="longitude" name="longitude" readonly
                                           class="w-full px-4 py-3 bg-gray-100 border border-gray-300 rounded-lg text-gray-600">
                                </div>
                            </div>
                            
                            <div id="location-status" class="text-sm text-blue-600">
                                Click "Get My Location" to automatically detect your coordinates
                            </div>
                            
                            <div id="map-preview" class="hidden h-48 bg-gray-200 rounded-lg overflow-hidden border border-gray-300">
                                <!-- Map will be displayed here -->
                            </div>
                        </div>
                    </div>

                    <!-- Notes & Requirements -->
                    <div class="grid grid-cols-1 gap-6">
                        <div>
                            <label for="notes" class="block text-sm font-semibold text-gray-700 mb-2">
                                Discussion Notes
                                <span class="text-red-500">*</span>
                            </label>
                            <textarea id="notes" name="notes" rows="4" 
                                      class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200"
                                      placeholder="Detailed notes about the discussion, client needs, and outcomes..."
                                      required></textarea>
                        </div>

                        <div>
                            <label for="requirements" class="block text-sm font-semibold text-gray-700 mb-2">
                                Requirements & Feedback
                            </label>
                            <textarea id="requirements" name="requirements" rows="3" 
                                      class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200"
                                      placeholder="Client requirements, feedback, or specific requests..."></textarea>
                        </div>
                    </div>

                    <!-- Image Capture Section -->
                    <div class="bg-purple-50 border border-purple-200 rounded-lg p-4">
                        <div class="flex items-center justify-between mb-4">
                            <label class="block text-sm font-semibold text-purple-800 flex items-center">
                                <i class="fas fa-camera mr-2"></i>
                                Image Capture
                                <span class="text-gray-500 text-xs ml-2">(Optional but recommended)</span>
                            </label>
                            <div class="flex space-x-2">
                                <button type="button" onclick="startCamera()" 
                                        class="text-sm bg-purple-600 text-white px-4 py-2 rounded-lg hover:bg-purple-700 transition duration-200 flex items-center">
                                    <i class="fas fa-camera mr-2"></i>
                                    Take Photo
                                </button>
                                <label for="image-upload" 
                                       class="text-sm bg-gray-600 text-white px-4 py-2 rounded-lg hover:bg-gray-700 transition duration-200 flex items-center cursor-pointer">
                                    <i class="fas fa-upload mr-2"></i>
                                    Upload File
                                </label>
                                <input type="file" id="image-upload" name="image" accept="image/*" class="hidden">
                            </div>
                        </div>
                        
                        <div id="camera-section" class="hidden text-center space-y-4">
                            <div class="relative bg-black rounded-lg overflow-hidden mx-auto max-w-md">
                                <video id="video" width="400" height="300" autoplay class="w-full"></video>
                                <canvas id="canvas" class="hidden"></canvas>
                            </div>
                            <div class="flex justify-center space-x-4">
                                <button type="button" onclick="captureImage()" 
                                        class="bg-purple-600 text-white px-6 py-2 rounded-lg hover:bg-purple-700 transition duration-200 flex items-center">
                                    <i class="fas fa-camera mr-2"></i>Capture
                                </button>
                                <button type="button" onclick="stopCamera()" 
                                        class="bg-gray-600 text-white px-6 py-2 rounded-lg hover:bg-gray-700 transition duration-200">
                                    Cancel
                                </button>
                            </div>
                        </div>
                        
                        <div id="image-preview" class="hidden text-center space-y-4">
                            <div class="text-green-600 font-medium flex items-center justify-center">
                                <i class="fas fa-check-circle mr-2"></i>
                                Image captured successfully!
                            </div>
                            <div class="flex justify-center">
                                <img id="preview-image" src="" class="w-48 h-48 rounded-lg border-2 border-green-300 object-cover shadow-lg">
                            </div>
                            <button type="button" onclick="retakeImage()" 
                                    class="text-sm bg-yellow-600 text-white px-4 py-2 rounded-lg hover:bg-yellow-700 transition duration-200">
                                <i class="fas fa-redo mr-2"></i>Retake Photo
                            </button>
                        </div>
                        
                        <input type="hidden" name="camera_image" id="camera-image">
                    </div>

                    <!-- Follow-up & Comments -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label for="follow_up_date" class="block text-sm font-semibold text-gray-700 mb-2">
                                Follow-up Date
                                <span class="text-gray-500 text-xs">(Optional)</span>
                            </label>
                            <input type="date" id="follow_up_date" name="follow_up_date" 
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200"
                                   min="<?php echo date('Y-m-d'); ?>">
                        </div>
                        
                        <div>
                            <label for="initial_comment" class="block text-sm font-semibold text-gray-700 mb-2">
                                Initial Comment
                                <span class="text-gray-500 text-xs">(Optional)</span>
                            </label>
                            <textarea id="initial_comment" name="initial_comment" rows="2"
                                      class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200"
                                      placeholder="Add any additional notes or comments..."></textarea>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <button type="submit" 
                            class="w-full bg-gradient-to-r from-blue-500 to-blue-600 text-white py-4 px-6 rounded-lg hover:from-blue-600 hover:to-blue-700 transition duration-200 font-semibold text-lg shadow-lg flex items-center justify-center">
                        <i class="fas fa-save mr-3 text-xl"></i>
                        Save Interaction Record
                    </button>
                </form>
            </div>
        </div>

        <!-- Recent Interactions & Comments -->
        <div class="space-y-8">
            <!-- Quick Stats -->
            <div class="bg-white rounded-xl shadow-lg p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Today's Summary</h3>
                <div class="space-y-4">
                    <?php
                    $today_visits = array_filter($user_interactions, function($interaction) {
                        return $interaction['type'] == 'visit' && date('Y-m-d') == date('Y-m-d', strtotime($interaction['created_at']));
                    });
                    
                    $today_calls = array_filter($user_interactions, function($interaction) {
                        return $interaction['type'] == 'call' && date('Y-m-d') == date('Y-m-d', strtotime($interaction['created_at']));
                    });
                    ?>
                    <div class="flex items-center justify-between p-3 bg-blue-50 rounded-lg">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center mr-3">
                                <i class="fas fa-walking text-blue-600"></i>
                            </div>
                            <span class="font-medium text-gray-700">Today's Visits</span>
                        </div>
                        <span class="text-2xl font-bold text-blue-600"><?php echo count($today_visits); ?></span>
                    </div>
                    
                    <div class="flex items-center justify-between p-3 bg-green-50 rounded-lg">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center mr-3">
                                <i class="fas fa-phone-alt text-green-600"></i>
                            </div>
                            <span class="font-medium text-gray-700">Today's Calls</span>
                        </div>
                        <span class="text-2xl font-bold text-green-600"><?php echo count($today_calls); ?></span>
                    </div>
                    
                    <div class="flex items-center justify-between p-3 bg-purple-50 rounded-lg">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-purple-100 rounded-full flex items-center justify-center mr-3">
                                <i class="fas fa-handshake text-purple-600"></i>
                            </div>
                            <span class="font-medium text-gray-700">Total Interactions</span>
                        </div>
                        <span class="text-2xl font-bold text-purple-600"><?php echo count($user_interactions); ?></span>
                    </div>
                </div>
            </div>

            <!-- Recent Interactions -->
            <div class="bg-white rounded-xl shadow-lg">
                <div class="px-6 py-4 border-b bg-gradient-to-r from-gray-50 to-gray-100">
                    <h3 class="text-lg font-bold text-gray-800">Recent Interactions</h3>
                </div>
                <div class="p-6">
                    <?php if (count($user_interactions) > 0): ?>
                    <div class="space-y-4 max-h-96 overflow-y-auto">
                        <?php foreach(array_slice($user_interactions, 0, 8) as $interaction): ?>
                        <div class="border border-gray-200 rounded-lg p-4 hover:border-blue-300 transition duration-200">
                            <div class="flex justify-between items-start mb-3">
                                <div>
                                    <h4 class="font-semibold text-gray-800 text-lg"><?php echo htmlspecialchars($interaction['client_name']); ?></h4>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium <?php echo $interaction['type'] == 'visit' ? 'bg-blue-100 text-blue-800' : 'bg-green-100 text-green-800'; ?> mt-1">
                                        <i class="fas <?php echo $interaction['type'] == 'visit' ? 'fa-walking' : 'fa-phone-alt'; ?> mr-1"></i>
                                        <?php echo ucfirst($interaction['type']); ?>
                                    </span>
                                </div>
                                <span class="text-sm text-gray-500"><?php echo date('M j', strtotime($interaction['created_at'])); ?></span>
                            </div>
                            
                            <?php if ($interaction['location']): ?>
                            <div class="flex items-center text-sm text-gray-600 mb-2">
                                <i class="fas fa-map-marker-alt mr-2 text-gray-400"></i>
                                <?php echo $interaction['location']; ?>
                            </div>
                            <?php endif; ?>
                            
                            <p class="text-sm text-gray-700 mb-3 line-clamp-2">
                                <?php echo $interaction['notes']; ?>
                            </p>
                            
                            <!-- Comments Preview -->
                            <?php if (isset($interaction_comments[$interaction['id']])): ?>
                            <div class="border-t pt-3 mt-3">
                                <div class="flex items-center text-sm text-gray-600 mb-2">
                                    <i class="fas fa-comments mr-2 text-gray-400"></i>
                                    <?php echo count($interaction_comments[$interaction['id']]); ?> comments
                                </div>
                                <div class="text-xs text-gray-500 bg-gray-50 p-2 rounded">
                                    Latest: <?php echo substr($interaction_comments[$interaction['id']][0]['comment'], 0, 50); ?>...
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="flex justify-between items-center mt-3 pt-3 border-t">
                                <span class="text-xs text-gray-500">
                                    <?php echo date('g:i A', strtotime($interaction['created_at'])); ?>
                                </span>
                                <button onclick="viewInteractionDetails(<?php echo $interaction['id']; ?>)" 
                                        class="text-xs text-blue-600 hover:text-blue-800 font-medium">
                                    View Details
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="mt-4 text-center">
                        <a href="interactions-history.php" class="text-blue-600 hover:text-blue-800 font-medium text-sm">
                            View All Interactions →
                        </a>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-8">
                        <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                            <i class="fas fa-users text-gray-400 text-2xl"></i>
                        </div>
                        <h4 class="text-lg font-medium text-gray-900 mb-2">No interactions yet</h4>
                        <p class="text-gray-500 text-sm">Start by adding your first client interaction!</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Interaction Details Modal -->
<div id="interactionModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-11/12 md:w-3/4 lg:w-1/2 shadow-lg rounded-xl bg-white">
        <!-- Modal content will be loaded here -->
    </div>
</div>

<!-- JavaScript for enhanced features -->
<script>
let stream = null;
let currentInteractionType = 'visit';

// Update form based on interaction type
document.querySelectorAll('input[name="interaction_type"]').forEach(radio => {
    radio.addEventListener('change', function() {
        currentInteractionType = this.value;
        const locationSection = document.getElementById('location-section');
        
        if (this.value === 'call') {
            locationSection.style.display = 'none';
            // Remove required attribute from location fields for calls
            document.getElementById('location').removeAttribute('required');
        } else {
            locationSection.style.display = 'block';
            // Add required attribute for visits
            document.getElementById('location').setAttribute('required', 'required');
        }
    });
});

// Location Functions
function getCurrentLocation() {
    const statusElement = document.getElementById('location-status');
    
    if (!navigator.geolocation) {
        statusElement.innerHTML = '<span class="text-red-600">Geolocation is not supported by this browser.</span>';
        return;
    }

    statusElement.innerHTML = '<span class="text-blue-600"><i class="fas fa-spinner fa-spin mr-2"></i>Detecting your location...</span>';
    
    navigator.geolocation.getCurrentPosition(
        async function(position) {
            const latitude = position.coords.latitude;
            const longitude = position.coords.longitude;
            
            // Update coordinate fields
            document.getElementById('latitude').value = latitude;
            document.getElementById('longitude').value = longitude;
            
            try {
                // Get address using reverse geocoding
                const response = await fetch(`https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${latitude}&longitude=${longitude}&localityLanguage=en`);
                const data = await response.json();
                
                const address = `${data.locality ? data.locality + ', ' : ''}${data.city}, ${data.countryName}`;
                document.getElementById('location').value = address;
                
                statusElement.innerHTML = `<span class="text-green-600"><i class="fas fa-check-circle mr-2"></i>Location detected: ${address}</span>`;
                
                // Show map preview
                showMapPreview(latitude, longitude, address);
                
            } catch (error) {
                // Fallback to coordinates
                const location = `Latitude: ${latitude.toFixed(6)}, Longitude: ${longitude.toFixed(6)}`;
                document.getElementById('location').value = location;
                statusElement.innerHTML = `<span class="text-green-600"><i class="fas fa-check-circle mr-2"></i>Location detected (coordinates only)</span>`;
                showMapPreview(latitude, longitude, 'Current Location');
            }
        },
        function(error) {
            let errorMessage = 'Unable to retrieve your location. ';
            switch(error.code) {
                case error.PERMISSION_DENIED:
                    errorMessage = 'Location access denied. Please allow location permissions in your browser settings.';
                    break;
                case error.POSITION_UNAVAILABLE:
                    errorMessage = 'Location information is unavailable. Please check your connection.';
                    break;
                case error.TIMEOUT:
                    errorMessage = 'Location request timed out. Please try again.';
                    break;
                default:
                    errorMessage = 'An unknown error occurred while detecting location.';
                    break;
            }
            statusElement.innerHTML = `<span class="text-red-600"><i class="fas fa-exclamation-triangle mr-2"></i>${errorMessage}</span>`;
        },
        {
            enableHighAccuracy: true,
            timeout: 15000,
            maximumAge: 0
        }
    );
}

function showMapPreview(lat, lng, address) {
    const mapPreview = document.getElementById('map-preview');
    mapPreview.classList.remove('hidden');
    
    // Simple static map implementation (in real app, use Google Maps or Leaflet)
    mapPreview.innerHTML = `
        <div class="w-full h-full bg-blue-100 flex items-center justify-center relative">
            <div class="text-center">
                <i class="fas fa-map-marker-alt text-red-600 text-3xl mb-2"></i>
                <div class="text-sm font-medium text-gray-800">${address}</div>
                <div class="text-xs text-gray-600 mt-1">${lat.toFixed(6)}, ${lng.toFixed(6)}</div>
            </div>
            <div class="absolute bottom-2 right-2 text-xs text-gray-500">
                <i class="fas fa-map mr-1"></i>Map Preview
            </div>
        </div>
    `;
}

// Camera Functions
async function startCamera() {
    try {
        stream = await navigator.mediaDevices.getUserMedia({ 
            video: { 
                facingMode: 'environment',
                width: { ideal: 1280 },
                height: { ideal: 720 }
            },
            audio: false 
        });
        
        const video = document.getElementById('video');
        video.srcObject = stream;
        document.getElementById('camera-section').classList.remove('hidden');
        
    } catch (error) {
        alert('Error accessing camera: ' + error.message);
        // Fallback to file upload
        document.getElementById('image-upload').click();
    }
}

function stopCamera() {
    if (stream) {
        stream.getTracks().forEach(track => track.stop());
    }
    document.getElementById('camera-section').classList.add('hidden');
}

function captureImage() {
    const video = document.getElementById('video');
    const canvas = document.getElementById('canvas');
    const context = canvas.getContext('2d');
    
    // Set canvas dimensions to match video
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    
    // Draw current video frame to canvas
    context.drawImage(video, 0, 0, canvas.width, canvas.height);
    
    // Convert to base64 for form submission
    const imageData = canvas.toDataURL('image/png');
    document.getElementById('camera-image').value = imageData;
    
    // Show preview
    document.getElementById('preview-image').src = imageData;
    document.getElementById('image-preview').classList.remove('hidden');
    document.getElementById('camera-section').classList.add('hidden');
    
    // Stop camera stream
    stopCamera();
}

function retakeImage() {
    document.getElementById('image-preview').classList.add('hidden');
    document.getElementById('camera-image').value = '';
    startCamera();
}

// File upload handling
document.getElementById('image-upload').addEventListener('change', function(e) {
    if (this.files && this.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('preview-image').src = e.target.result;
            document.getElementById('image-preview').classList.remove('hidden');
        }
        reader.readAsDataURL(this.files[0]);
    }
});

// Modal Functions
function viewInteractionDetails(interactionId) {
    const modal = document.getElementById('interactionModal');
    modal.classList.remove('hidden');
    const container = modal.querySelector('.relative');
    container.innerHTML = `
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800">Interaction Details</h3>
            <button onclick="closeModal()" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times text-xl"></i>
            </button>
        </div>
        <div class="text-center py-8">
            <i class="fas fa-spinner fa-spin text-3xl text-blue-600 mb-4"></i>
            <p>Loading interaction details...</p>
        </div>
    `;

    fetch(`interactions.php?action=details&id=${encodeURIComponent(interactionId)}`)
        .then(r => r.json())
        .then(data => {
            if (!data.ok) {
                container.innerHTML = `
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-xl font-bold text-gray-800">Interaction Details</h3>
                        <button onclick="closeModal()" class="text-gray-500 hover:text-gray-700">
                            <i class="fas fa-times text-xl"></i>
                        </button>
                    </div>
                    <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-4">
                        <i class="fas fa-exclamation-circle mr-2"></i>${data.error || 'Failed to load details.'}
                    </div>`;
                return;
            }

            const i = data.interaction;
            const comments = data.comments || [];
            const imageHtml = i.image ? `
                <div class="mt-4">
                    <img src="uploads/interactions/${i.image}" alt="Interaction Image" class="w-full max-h-64 object-cover rounded-lg border" />
                </div>` : '';

            const locationHtml = i.location ? `
                <div class="flex items-center text-sm text-gray-700">
                    <i class="fas fa-map-marker-alt mr-2 text-gray-400"></i>${i.location}
                </div>` : '';

            const followUpHtml = i.follow_up_date ? `
                <div class="text-sm text-gray-700">
                    <span class="font-medium">Follow-up:</span> ${i.follow_up_date}
                </div>` : '';

            const commentsHtml = comments.length ? `
                <div class="mt-6">
                    <h4 class="font-semibold text-gray-800 mb-2 flex items-center"><i class="fas fa-comments mr-2"></i>Comments (${comments.length})</h4>
                    <div class="space-y-3 max-h-60 overflow-y-auto">
                        ${comments.map(c => `
                            <div class="border border-gray-200 rounded-lg p-3">
                                <div class="text-xs text-gray-500 mb-1">${c.user_name} • ${new Date(c.created_at).toLocaleString()}</div>
                                <div class="text-sm text-gray-800">${escapeHtml(c.comment)}</div>
                            </div>
                        `).join('')}
                    </div>
                </div>` : '';

            container.innerHTML = `
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-xl font-bold text-gray-800">Interaction Details</h3>
                    <button onclick="closeModal()" class="text-gray-500 hover:text-gray-700">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                <div class="space-y-3">
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="text-lg font-semibold text-gray-900">${escapeHtml(i.client_name)}</div>
                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${i.type === 'visit' ? 'bg-blue-100 text-blue-800' : 'bg-green-100 text-green-800'} mt-1">
                                <i class="fas ${i.type === 'visit' ? 'fa-walking' : 'fa-phone-alt'} mr-1"></i>${i.type.charAt(0).toUpperCase() + i.type.slice(1)}
                            </span>
                        </div>
                        <div class="text-xs text-gray-500">${new Date(i.created_at).toLocaleString()}</div>
                    </div>
                    ${locationHtml}
                    <div class="text-sm text-gray-700"><span class="font-medium">Notes:</span> ${escapeHtml(i.notes || '')}</div>
                    ${i.requirements ? `<div class=\"text-sm text-gray-700\"><span class=\"font-medium\">Requirements:</span> ${escapeHtml(i.requirements)}</div>` : ''}
                    ${followUpHtml}
                    ${imageHtml}
                    ${commentsHtml}
                </div>
            `;
        })
        .catch(() => {
            container.innerHTML = `
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-xl font-bold text-gray-800">Interaction Details</h3>
                    <button onclick="closeModal()" class="text-gray-500 hover:text-gray-700">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-4">
                    <i class="fas fa-exclamation-circle mr-2"></i>Failed to load details. Please try again.
                </div>`;
        });
}

function escapeHtml(str) {
    return String(str)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function closeModal() {
    document.getElementById('interactionModal').classList.add('hidden');
}

// Close modal when clicking outside
document.getElementById('interactionModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeModal();
    }
});

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    // Set minimum date for follow-up to today
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('follow_up_date').min = today;
});
</script>

<style>
.line-clamp-2 {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.stats-card {
    transition: all 0.3s ease;
}

.stats-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
}

#video {
    transform: scaleX(-1); /* Mirror the video for better user experience */
}
</style>

<?php include 'includes/footer.php'; ?>