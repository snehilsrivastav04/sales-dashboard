<?php
require_once 'includes/auth.php';
require_once 'includes/functions.php';

if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$user = $auth->getCurrentUser();
$today_attendance = $functions->getTodayAttendance($user['id']);

// Handle attendance actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['check_in'])) {
        $location = $_POST['location'] ?? null;
        $selfie_data = $_POST['selfie_data'] ?? null;
        
        // Handle selfie upload
        $selfie_filename = null;
        if ($selfie_data) {
            $upload_dir = 'uploads/selfies/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            // Convert base64 to image file
            $selfie_data = str_replace('data:image/png;base64,', '', $selfie_data);
            $selfie_data = str_replace(' ', '+', $selfie_data);
            $selfie_filename = uniqid() . '_selfie.png';
            $filepath = $upload_dir . $selfie_filename;
            
            file_put_contents($filepath, base64_decode($selfie_data));
        }
        
        $functions->checkIn($user['id'], $location, $selfie_filename);
        header('Location: attendance.php');
        exit;
    } elseif (isset($_POST['check_out'])) {
        $functions->checkOut($user['id']);
        header('Location: attendance.php');
        exit;
    }
}

// Get attendance history
$query = "SELECT * FROM attendance WHERE user_id = :user_id ORDER BY date DESC LIMIT 30";
$stmt = $functions->conn->prepare($query);
$stmt->execute([':user_id' => $user['id']]);
$attendance_history = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate attendance stats
$total_days = count($attendance_history);
$present_days = array_filter($attendance_history, function($record) {
    return $record['check_out'] !== null;
});
$present_count = count($present_days);
$attendance_rate = $total_days > 0 ? round(($present_count / $total_days) * 100) : 0;
?>

<?php include 'includes/header.php'; ?>

<div class="p-6">
    <!-- Header Section -->
    <div class="mb-8">
        <h2 class="text-3xl font-bold text-gray-800">Attendance Management</h2>
        <p class="text-gray-600 mt-2">Track your daily check-ins with location verification</p>
    </div>

    <!-- Stats Overview -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="stats-card bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-xl shadow-lg p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-blue-100 text-sm font-medium">Current Status</p>
                    <h3 class="text-2xl font-bold mt-2">
                        <?php 
                        if ($today_attendance) {
                            echo $today_attendance['check_out'] ? 'Checked Out' : 'Checked In';
                        } else {
                            echo 'Not Checked In';
                        }
                        ?>
                    </h3>
                </div>
                <div class="p-3 bg-blue-400 bg-opacity-30 rounded-full">
                    <i class="fas fa-user-clock text-xl"></i>
                </div>
            </div>
        </div>
        
        <div class="stats-card bg-gradient-to-r from-green-500 to-green-600 text-white rounded-xl shadow-lg p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-green-100 text-sm font-medium">Attendance Rate</p>
                    <h3 class="text-2xl font-bold mt-2"><?php echo $attendance_rate; ?>%</h3>
                    <p class="text-green-100 text-xs mt-1">Last 30 days</p>
                </div>
                <div class="p-3 bg-green-400 bg-opacity-30 rounded-full">
                    <i class="fas fa-chart-line text-xl"></i>
                </div>
            </div>
        </div>
        
        <div class="stats-card bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-xl shadow-lg p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-purple-100 text-sm font-medium">Present Days</p>
                    <h3 class="text-2xl font-bold mt-2"><?php echo $present_count; ?>/<?php echo $total_days; ?></h3>
                    <p class="text-purple-100 text-xs mt-1">Completed shifts</p>
                </div>
                <div class="p-3 bg-purple-400 bg-opacity-30 rounded-full">
                    <i class="fas fa-calendar-check text-xl"></i>
                </div>
            </div>
        </div>
        
        <div class="stats-card bg-gradient-to-r from-orange-500 to-orange-600 text-white rounded-xl shadow-lg p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-orange-100 text-sm font-medium">Today's Hours</p>
                    <h3 class="text-2xl font-bold mt-2">
                        <?php 
                        if ($today_attendance && $today_attendance['check_out']) {
                            $check_in = new DateTime($today_attendance['check_in']);
                            $check_out = new DateTime($today_attendance['check_out']);
                            $diff = $check_out->diff($check_in);
                            echo $diff->h . 'h ' . $diff->i . 'm';
                        } else {
                            echo '--';
                        }
                        ?>
                    </h3>
                </div>
                <div class="p-3 bg-orange-400 bg-opacity-30 rounded-full">
                    <i class="fas fa-clock text-xl"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Current Status Card -->
    <div class="bg-white rounded-xl shadow-lg p-6 mb-8">
        <div class="flex justify-between items-center mb-6">
            <h3 class="text-xl font-bold text-gray-800">Today's Attendance</h3>
            <div class="flex items-center space-x-2">
                <div class="w-3 h-3 rounded-full bg-<?php echo $today_attendance ? ($today_attendance['check_out'] ? 'green' : 'yellow') : 'red'; ?>-500 animate-pulse"></div>
                <span class="text-sm text-gray-600">
                    <?php echo $today_attendance ? ($today_attendance['check_out'] ? 'Shift Completed' : 'Currently Working') : 'Not Started'; ?>
                </span>
            </div>
        </div>
        
        <?php if ($today_attendance): ?>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <div>
                    <div class="space-y-4">
                        <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center">
                                    <i class="fas fa-sign-in-alt text-green-600"></i>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-600">Check In Time</p>
                                    <p class="text-lg font-semibold text-gray-800"><?php echo date('g:i A', strtotime($today_attendance['check_in'])); ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <?php if ($today_attendance['check_out']): ?>
                        <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 bg-red-100 rounded-full flex items-center justify-center">
                                    <i class="fas fa-sign-out-alt text-red-600"></i>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-600">Check Out Time</p>
                                    <p class="text-lg font-semibold text-gray-800"><?php echo date('g:i A', strtotime($today_attendance['check_out'])); ?></p>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($today_attendance['location']): ?>
                        <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center">
                                    <i class="fas fa-map-marker-alt text-blue-600"></i>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-600">Location</p>
                                    <p class="text-lg font-semibold text-gray-800"><?php echo $today_attendance['location']; ?></p>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (!$today_attendance['check_out']): ?>
                    <div class="mt-6">
                        <form method="POST">
                            <button type="submit" name="check_out" 
                                class="w-full bg-gradient-to-r from-red-500 to-red-600 text-white py-4 px-6 rounded-lg hover:from-red-600 hover:to-red-700 transition duration-200 font-medium text-lg shadow-lg flex items-center justify-center">
                                <i class="fas fa-sign-out-alt mr-3"></i>
                                Check Out Now
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
                
                <?php if ($today_attendance['selfie_image']): ?>
                <div class="flex flex-col items-center justify-center">
                    <div class="text-center mb-4">
                        <h4 class="font-semibold text-gray-800 mb-2">Check-in Selfie</h4>
                        <p class="text-sm text-gray-600">Verified at <?php echo date('g:i A', strtotime($today_attendance['check_in'])); ?></p>
                    </div>
                    <div class="w-48 h-48 rounded-lg overflow-hidden border-4 border-green-200 shadow-lg">
                        <img src="uploads/selfies/<?php echo $today_attendance['selfie_image']; ?>" 
                             alt="Check-in selfie" 
                             class="w-full h-full object-cover">
                    </div>
                </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="text-center py-8">
                <div class="w-24 h-24 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-6">
                    <i class="fas fa-fingerprint text-blue-600 text-3xl"></i>
                </div>
                <h3 class="text-xl font-semibold text-gray-800 mb-4">Ready to Start Your Day?</h3>
                <p class="text-gray-600 mb-8 max-w-md mx-auto">
                    Check in with your current location and take a quick selfie to verify your attendance.
                </p>
                
                <!-- Check In Form -->
                <form method="POST" id="checkinForm" class="max-w-md mx-auto space-y-4">
                    <!-- Location Section -->
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                        <div class="flex items-center justify-between mb-3">
                            <h4 class="font-semibold text-blue-800 flex items-center">
                                <i class="fas fa-map-marker-alt mr-2"></i>
                                Location Verification
                            </h4>
                            <button type="button" onclick="getLocation()" class="text-sm bg-blue-600 text-white px-3 py-1 rounded hover:bg-blue-700 transition duration-200">
                                Get Location
                            </button>
                        </div>
                        <div id="locationStatus" class="text-sm text-blue-700">
                            Click "Get Location" to automatically detect your current location
                        </div>
                        <input type="hidden" name="location" id="locationInput">
                    </div>
                    
                    <!-- Selfie Section -->
                    <div class="bg-purple-50 border border-purple-200 rounded-lg p-4">
                        <div class="flex items-center justify-between mb-3">
                            <h4 class="font-semibold text-purple-800 flex items-center">
                                <i class="fas fa-camera mr-2"></i>
                                Selfie Verification
                            </h4>
                            <button type="button" onclick="startCamera()" class="text-sm bg-purple-600 text-white px-3 py-1 rounded hover:bg-purple-700 transition duration-200">
                                Take Selfie
                            </button>
                        </div>
                        <div id="cameraSection" class="hidden text-center">
                            <div class="relative bg-black rounded-lg overflow-hidden mb-3">
                                <video id="video" width="320" height="240" autoplay class="w-full"></video>
                                <canvas id="canvas" class="hidden"></canvas>
                            </div>
                            <button type="button" onclick="captureSelfie()" class="bg-purple-600 text-white px-4 py-2 rounded hover:bg-purple-700 transition duration-200">
                                <i class="fas fa-camera mr-2"></i>Capture
                            </button>
                        </div>
                        <div id="selfiePreview" class="hidden text-center">
                            <div class="text-green-600 mb-2">
                                <i class="fas fa-check-circle text-lg"></i>
                                <span class="ml-1">Selfie captured successfully!</span>
                            </div>
                            <img id="selfieImage" src="" class="w-32 h-32 rounded-lg border-2 border-green-300 mx-auto">
                        </div>
                        <input type="hidden" name="selfie_data" id="selfieData">
                    </div>
                    
                    <!-- Check In Button -->
                    <button type="submit" 
                            name="check_in" 
                            id="checkInButton"
                            disabled
                            class="w-full bg-gradient-to-r from-blue-500 to-blue-600 text-white py-4 px-6 rounded-lg hover:from-blue-600 hover:to-blue-700 transition duration-200 font-medium text-lg shadow-lg disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center">
                        <i class="fas fa-check-circle mr-3"></i>
                        Check In Now
                    </button>
                    
                    <p class="text-xs text-gray-500 text-center">
                        Both location and selfie verification are required for attendance tracking
                    </p>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- Attendance History -->
    <div class="bg-white rounded-xl shadow-lg">
        <div class="px-6 py-4 border-b bg-gradient-to-r from-gray-50 to-gray-100">
            <div class="flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Attendance History (Last 30 Days)</h3>
                <span class="text-sm text-gray-600"><?php echo count($attendance_history); ?> records</span>
            </div>
        </div>
        
        <div class="p-6">
            <?php if (count($attendance_history) > 0): ?>
            <div class="overflow-x-auto rounded-lg border border-gray-200">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Check In</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Check Out</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Duration</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Location</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Verification</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach($attendance_history as $record): 
                            $duration = '--';
                            if ($record['check_out']) {
                                $check_in = new DateTime($record['check_in']);
                                $check_out = new DateTime($record['check_out']);
                                $diff = $check_out->diff($check_in);
                                $duration = $diff->h . 'h ' . $diff->i . 'm';
                            }
                        ?>
                        <tr class="hover:bg-gray-50 transition duration-150">
                            <td class="px-4 py-4 whitespace-nowrap">
                                <div class="text-sm font-medium text-gray-900"><?php echo date('M j, Y', strtotime($record['date'])); ?></div>
                                <div class="text-sm text-gray-500"><?php echo date('D', strtotime($record['date'])); ?></div>
                            </td>
                            <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-900">
                                <?php echo date('g:i A', strtotime($record['check_in'])); ?>
                            </td>
                            <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-900">
                                <?php echo $record['check_out'] ? date('g:i A', strtotime($record['check_out'])) : '--'; ?>
                            </td>
                            <td class="px-4 py-4 whitespace-nowrap text-sm font-medium <?php echo $record['check_out'] ? 'text-green-600' : 'text-yellow-600'; ?>">
                                <?php echo $duration; ?>
                            </td>
                            <td class="px-4 py-4 text-sm text-gray-900">
                                <?php if ($record['location']): ?>
                                <div class="flex items-center">
                                    <i class="fas fa-map-marker-alt mr-2 text-gray-400 text-xs"></i>
                                    <span class="truncate max-w-xs"><?php echo $record['location']; ?></span>
                                </div>
                                <?php else: ?>
                                <span class="text-gray-400">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-4 whitespace-nowrap">
                                <?php if ($record['selfie_image']): ?>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                    <i class="fas fa-camera mr-1"></i>Selfie
                                </span>
                                <?php else: ?>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                    <i class="fas fa-times mr-1"></i>None
                                </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium <?php echo $record['check_out'] ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'; ?>">
                                    <i class="fas fa-circle mr-1 text-xs"></i>
                                    <?php echo $record['check_out'] ? 'Completed' : 'Active'; ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="text-center py-12">
                <div class="mx-auto w-24 h-24 bg-gray-100 rounded-full flex items-center justify-center mb-4">
                    <i class="fas fa-calendar-times text-gray-400 text-3xl"></i>
                </div>
                <h3 class="text-lg font-medium text-gray-900 mb-2">No attendance records</h3>
                <p class="text-gray-500">Start tracking your attendance by checking in today!</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- JavaScript for enhanced attendance features -->
<script>
let stream = null;
let locationCaptured = false;
let selfieCaptured = false;

function updateCheckInButton() {
    const checkInButton = document.getElementById('checkInButton');
    if (locationCaptured && selfieCaptured) {
        checkInButton.disabled = false;
    } else {
        checkInButton.disabled = true;
    }
}

// Location Functions
function getLocation() {
    if (!navigator.geolocation) {
        document.getElementById('locationStatus').innerHTML = '<span class="text-red-600">Geolocation is not supported by this browser.</span>';
        return;
    }

    document.getElementById('locationStatus').innerHTML = '<span class="text-blue-600"><i class="fas fa-spinner fa-spin mr-1"></i>Detecting location...</span>';
    
    navigator.geolocation.getCurrentPosition(
        function(position) {
            const latitude = position.coords.latitude;
            const longitude = position.coords.longitude;
            
            // Reverse geocoding to get address
            fetch(`https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${latitude}&longitude=${longitude}&localityLanguage=en`)
                .then(response => response.json())
                .then(data => {
                    const location = `${data.locality}, ${data.city}, ${data.countryName}`;
                    document.getElementById('locationInput').value = location;
                    document.getElementById('locationStatus').innerHTML = 
                        `<span class="text-green-600"><i class="fas fa-check-circle mr-1"></i>Location detected: ${location}</span>`;
                    locationCaptured = true;
                    updateCheckInButton();
                })
                .catch(error => {
                    // Fallback to coordinates
                    const location = `Lat: ${latitude.toFixed(4)}, Long: ${longitude.toFixed(4)}`;
                    document.getElementById('locationInput').value = location;
                    document.getElementById('locationStatus').innerHTML = 
                        `<span class="text-green-600"><i class="fas fa-check-circle mr-1"></i>Location detected: ${location}</span>`;
                    locationCaptured = true;
                    updateCheckInButton();
                });
        },
        function(error) {
            let errorMessage = 'Unable to retrieve your location. ';
            switch(error.code) {
                case error.PERMISSION_DENIED:
                    errorMessage += 'Please allow location access to check in.';
                    break;
                case error.POSITION_UNAVAILABLE:
                    errorMessage += 'Location information is unavailable.';
                    break;
                case error.TIMEOUT:
                    errorMessage += 'Location request timed out.';
                    break;
                default:
                    errorMessage += 'An unknown error occurred.';
                    break;
            }
            document.getElementById('locationStatus').innerHTML = `<span class="text-red-600">${errorMessage}</span>`;
        },
        {
            enableHighAccuracy: true,
            timeout: 10000,
            maximumAge: 0
        }
    );
}

// Camera Functions
async function startCamera() {
    try {
        stream = await navigator.mediaDevices.getUserMedia({ 
            video: { 
                facingMode: 'user',
                width: { ideal: 320 },
                height: { ideal: 240 }
            },
            audio: false 
        });
        
        const video = document.getElementById('video');
        video.srcObject = stream;
        document.getElementById('cameraSection').classList.remove('hidden');
    } catch (error) {
        alert('Error accessing camera: ' + error.message);
    }
}

function captureSelfie() {
    const video = document.getElementById('video');
    const canvas = document.getElementById('canvas');
    const context = canvas.getContext('2d');
    
    // Set canvas dimensions to match video
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    
    // Draw current video frame to canvas
    context.drawImage(video, 0, 0, canvas.width, canvas.height);
    
    // Convert to base64 for form submission
    const selfieData = canvas.toDataURL('image/png');
    document.getElementById('selfieData').value = selfieData;
    
    // Show preview
    document.getElementById('selfieImage').src = selfieData;
    document.getElementById('selfiePreview').classList.remove('hidden');
    document.getElementById('cameraSection').classList.add('hidden');
    
    // Stop camera stream
    if (stream) {
        stream.getTracks().forEach(track => track.stop());
    }
    
    selfieCaptured = true;
    updateCheckInButton();
}

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    updateCheckInButton();
});
</script>

<style>
.stats-card {
    transition: all 0.3s ease;
}

.stats-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
}

#video {
    transform: scaleX(-1); /* Mirror the video for selfie mode */
}
</style>

<?php include 'includes/footer.php'; ?>