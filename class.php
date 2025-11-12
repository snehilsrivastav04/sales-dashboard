<?php
// edit-interaction-standalone.php
session_start();

// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'sales_tracker');
define('DB_USER', 'root');
define('DB_PASS', '');

// Create database connection
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Simple authentication (replace with your actual auth logic)
function checkAuth() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
    return $_SESSION['user_id'];
}

// Get user ID from session
$user_id = checkAuth();
$success = '';
$error = '';
$interaction = null;

// Get interaction ID from URL
$interaction_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$interaction_id) {
    header('Location: interactions-history.php');
    exit;
}

// Fetch the interaction data
$query = "SELECT * FROM interactions WHERE id = :id AND user_id = :user_id";
$stmt = $pdo->prepare($query);
$stmt->execute([':id' => $interaction_id, ':user_id' => $user_id]);
$interaction = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$interaction) {
    header('Location: interactions-history.php');
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_interaction'])) {
    $notes = $_POST['notes'] ?? '';
    $requirements = $_POST['requirements'] ?? '';
    $follow_up_date = $_POST['follow_up_date'] ?? '';
    $contact_number = $_POST['contact_number'] ?? '';
    $location = $_POST['location'] ?? '';

    try {
        $update_query = "UPDATE interactions SET 
                        notes = :notes,
                        requirements = :requirements,
                        follow_up_date = :follow_up_date,
                        contact_number = :contact_number,
                        location = :location,
                        updated_at = NOW()
                        WHERE id = :id AND user_id = :user_id";
        
        $stmt = $pdo->prepare($update_query);
        $result = $stmt->execute([
            ':notes' => $notes,
            ':requirements' => $requirements,
            ':follow_up_date' => $follow_up_date ?: null,
            ':contact_number' => $contact_number,
            ':location' => $location,
            ':id' => $interaction_id,
            ':user_id' => $user_id
        ]);

        if ($result) {
            $success = 'Interaction updated successfully!';
            // Refresh interaction data
            $stmt = $pdo->prepare($query);
            $stmt->execute([':id' => $interaction_id, ':user_id' => $user_id]);
            $interaction = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $error = 'Failed to update interaction. Please try again.';
        }
    } catch (PDOException $e) {
        $error = 'Database error: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Interaction - Sales Tracker</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #2d3748;
        }
        
        .page-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .header {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        
        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        .header-text h1 {
            font-size: 2.5rem;
            font-weight: 700;
            color: #2d3748;
            margin-bottom: 10px;
        }
        
        .header-text p {
            font-size: 1.2rem;
            color: #718096;
        }
        
        .header-actions {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .btn {
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            font-size: 14px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .btn-secondary {
            background: #e2e8f0;
            color: #4a5568;
        }
        
        .btn-secondary:hover {
            background: #cbd5e0;
            transform: translateY(-2px);
        }
        
        .btn-success {
            background: #059669;
            color: white;
        }
        
        .btn-success:hover {
            background: #047857;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(5, 150, 105, 0.4);
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .alert-success {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            color: #15803d;
        }
        
        .alert-error {
            background: #fed7d7;
            border: 1px solid #feb2b2;
            color: #742a2a;
        }
        
        .edit-container {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 30px;
        }
        
        @media (max-width: 1024px) {
            .edit-container {
                grid-template-columns: 1fr;
            }
        }
        
        .edit-form-section {
            background: white;
            border-radius: 16px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .preview-section {
            background: white;
            border-radius: 16px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .section-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f1f5f9;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 8px;
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 14px;
            color: #2d3748;
            transition: all 0.3s ease;
            background: white;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        textarea.form-control {
            resize: vertical;
            min-height: 120px;
            font-family: inherit;
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #f1f5f9;
        }
        
        .preview-card {
            background: #f8fafc;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 20px;
        }
        
        .preview-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .preview-client {
            font-size: 1.5rem;
            font-weight: 600;
            color: #2d3748;
        }
        
        .preview-meta {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .preview-item {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #475569;
            font-size: 14px;
        }
        
        .preview-item i {
            color: #94a3b8;
            width: 16px;
            text-align: center;
        }
        
        .preview-content {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin-top: 15px;
        }
        
        .preview-section-title {
            font-size: 14px;
            font-weight: 600;
            color: #2d3748;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .preview-text {
            color: #475569;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .badge-visit { background: #dbeafe; color: #1e40af; }
        .badge-call { background: #d1fae5; color: #047857; }
        .badge-approved { background: #d1fae5; color: #047857; }
        .badge-pending { background: #fef3c7; color: #b45309; }
        .badge-rejected { background: #fee2e2; color: #b91c1c; }
        
        .image-preview {
            margin-top: 15px;
        }
        
        .image-preview img {
            max-width: 100%;
            border-radius: 8px;
            border: 2px solid #e2e8f0;
        }
        
        .status-indicator {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 15px;
            background: #f1f5f9;
            border-radius: 8px;
            margin-bottom: 15px;
        }
        
        .status-text {
            font-size: 14px;
            font-weight: 500;
            color: #475569;
        }
        
        .tips-box {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 8px;
            padding: 20px;
            margin-top: 20px;
        }
        
        .tips-title {
            font-size: 14px;
            font-weight: 600;
            color: #15803d;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .tips-list {
            color: #475569;
            font-size: 14px;
            line-height: 1.5;
            padding-left: 20px;
        }
        
        .tips-list li {
            margin-bottom: 5px;
        }
        
        @media (max-width: 768px) {
            .page-container {
                padding: 15px;
            }
            
            .header-content {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .header-actions {
                width: 100%;
                justify-content: center;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .header-text h1 {
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>
    <div class="page-container">
        <!-- Header Section -->
        <div class="header">
            <div class="header-content">
                <div class="header-text">
                    <h1>Edit Interaction</h1>
                    <p>Update client interaction details</p>
                </div>
                <div class="header-actions">
                    <a href="interactions-history.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to History
                    </a>
                    <a href="interactions.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> New Interaction
                    </a>
                </div>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if ($success): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo $success; ?>
        </div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="alert alert-error">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo $error; ?>
        </div>
        <?php endif; ?>

        <div class="edit-container">
            <!-- Edit Form -->
            <div class="edit-form-section">
                <h2 class="section-title">
                    <i class="fas fa-edit"></i> Edit Interaction Details
                </h2>
                
                <form method="POST" id="editInteractionForm">
                    <!-- Contact Information -->
                    <div class="form-group">
                        <label for="contact_number">
                            <i class="fas fa-phone"></i> Contact Number
                        </label>
                        <input type="text" id="contact_number" name="contact_number" 
                               value="<?php echo htmlspecialchars($interaction['contact_number'] ?? ''); ?>" 
                               class="form-control" placeholder="Enter contact number">
                    </div>

                    <!-- Location -->
                    <div class="form-group">
                        <label for="location">
                            <i class="fas fa-map-marker-alt"></i> Location
                        </label>
                        <input type="text" id="location" name="location" 
                               value="<?php echo htmlspecialchars($interaction['location'] ?? ''); ?>" 
                               class="form-control" placeholder="Enter location">
                    </div>

                    <!-- Follow-up Date -->
                    <div class="form-group">
                        <label for="follow_up_date">
                            <i class="fas fa-bell"></i> Follow-up Date
                        </label>
                        <input type="date" id="follow_up_date" name="follow_up_date" 
                               value="<?php echo $interaction['follow_up_date'] ?? ''; ?>" 
                               class="form-control">
                        <small style="color: #64748b; font-size: 12px; margin-top: 5px; display: block;">
                            Set a future date for follow-up reminders
                        </small>
                    </div>

                    <!-- Discussion Notes -->
                    <div class="form-group">
                        <label for="notes">
                            <i class="fas fa-sticky-note"></i> Discussion Notes
                        </label>
                        <textarea id="notes" name="notes" class="form-control" 
                                  placeholder="Enter detailed discussion notes..." rows="6"><?php echo htmlspecialchars($interaction['notes'] ?? ''); ?></textarea>
                    </div>

                    <!-- Requirements & Feedback -->
                    <div class="form-group">
                        <label for="requirements">
                            <i class="fas fa-clipboard-list"></i> Requirements & Feedback
                        </label>
                        <textarea id="requirements" name="requirements" class="form-control" 
                                  placeholder="Enter client requirements and feedback..." rows="4"><?php echo htmlspecialchars($interaction['requirements'] ?? ''); ?></textarea>
                    </div>

                    <!-- Form Actions -->
                    <div class="form-actions">
                        <a href="interactions-history.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                        <button type="submit" name="update_interaction" class="btn btn-success">
                            <i class="fas fa-save"></i> Save Changes
                        </button>
                    </div>
                </form>
            </div>

            <!-- Preview Section -->
            <div class="preview-section">
                <h2 class="section-title">
                    <i class="fas fa-eye"></i> Live Preview
                </h2>
                
                <div class="preview-card">
                    <!-- Interaction Header -->
                    <div class="preview-header">
                        <div class="preview-client"><?php echo htmlspecialchars($interaction['client_name']); ?></div>
                        <div class="badge <?php echo $interaction['type'] == 'visit' ? 'badge-visit' : 'badge-call'; ?>">
                            <i class="fas <?php echo $interaction['type'] == 'visit' ? 'fa-walking' : 'fa-phone-alt'; ?>"></i>
                            <?php echo ucfirst($interaction['type']); ?>
                        </div>
                    </div>

                    <!-- Status Indicator -->
                    <div class="status-indicator">
                        <div class="status-text">
                            <strong>Status:</strong> 
                            <span class="badge <?php echo 'badge-' . $interaction['status']; ?>">
                                <?php echo ucfirst($interaction['status']); ?>
                            </span>
                        </div>
                    </div>

                    <!-- Contact & Location Preview -->
                    <div class="preview-meta">
                        <div class="preview-item" id="preview-contact">
                            <i class="fas fa-phone"></i>
                            <span><?php echo $interaction['contact_number'] ? htmlspecialchars($interaction['contact_number']) : 'Not provided'; ?></span>
                        </div>
                        <div class="preview-item" id="preview-location">
                            <i class="fas fa-map-marker-alt"></i>
                            <span><?php echo $interaction['location'] ? htmlspecialchars($interaction['location']) : 'Not specified'; ?></span>
                        </div>
                        <div class="preview-item" id="preview-followup">
                            <i class="fas fa-bell"></i>
                            <span>
                                <?php if ($interaction['follow_up_date']): ?>
                                    Follow-up: <?php echo date('M j, Y', strtotime($interaction['follow_up_date'])); ?>
                                    <?php if (strtotime($interaction['follow_up_date']) < time()): ?>
                                    <span class="badge badge-rejected" style="margin-left: 8px;">Overdue</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    No follow-up scheduled
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>

                    <!-- Discussion Notes Preview -->
                    <div class="preview-content">
                        <div class="preview-section-title">
                            <i class="fas fa-sticky-note"></i> Discussion Notes
                        </div>
                        <div class="preview-text" id="preview-notes">
                            <?php echo $interaction['notes'] ? nl2br(htmlspecialchars($interaction['notes'])) : 'No discussion notes added yet.'; ?>
                        </div>
                    </div>

                    <!-- Requirements Preview -->
                    <?php if ($interaction['requirements']): ?>
                    <div class="preview-content">
                        <div class="preview-section-title">
                            <i class="fas fa-clipboard-list"></i> Requirements & Feedback
                        </div>
                        <div class="preview-text" id="preview-requirements">
                            <?php echo nl2br(htmlspecialchars($interaction['requirements'])); ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Image Preview -->
                    <?php if ($interaction['image']): ?>
                    <div class="preview-content">
                        <div class="preview-section-title">
                            <i class="fas fa-image"></i> Attached Image
                        </div>
                        <div class="image-preview">
                            <img src="uploads/interactions/<?php echo $interaction['image']; ?>" 
                                 alt="Interaction image">
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Timestamps -->
                    <div class="preview-meta" style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #e2e8f0;">
                        <div class="preview-item">
                            <i class="fas fa-calendar"></i>
                            <span>Created: <?php echo date('M j, Y g:i A', strtotime($interaction['created_at'])); ?></span>
                        </div>
                        <?php if ($interaction['updated_at'] && $interaction['updated_at'] != $interaction['created_at']): ?>
                        <div class="preview-item">
                            <i class="fas fa-edit"></i>
                            <span>Last Updated: <?php echo date('M j, Y g:i A', strtotime($interaction['updated_at'])); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Tips -->
                <div class="tips-box">
                    <div class="tips-title">
                        <i class="fas fa-lightbulb"></i> Quick Tips
                    </div>
                    <ul class="tips-list">
                        <li>Changes are saved immediately when you click "Save Changes"</li>
                        <li>Use clear, detailed notes for better tracking</li>
                        <li>Set follow-up dates to get reminder notifications</li>
                        <li>All changes are logged and timestamped</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script>
    // Live preview updates
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('editInteractionForm');
        const inputs = form.querySelectorAll('input, textarea');
        
        function updatePreview() {
            // Update contact number
            const contactInput = document.getElementById('contact_number');
            const contactPreview = document.getElementById('preview-contact');
            if (contactPreview) {
                contactPreview.querySelector('span').textContent = contactInput.value || 'Not provided';
            }
            
            // Update location
            const locationInput = document.getElementById('location');
            const locationPreview = document.getElementById('preview-location');
            if (locationPreview) {
                locationPreview.querySelector('span').textContent = locationInput.value || 'Not specified';
            }
            
            // Update follow-up date
            const followUpInput = document.getElementById('follow_up_date');
            const followUpPreview = document.getElementById('preview-followup');
            if (followUpPreview) {
                const followUpSpan = followUpPreview.querySelector('span');
                
                if (followUpInput.value) {
                    const date = new Date(followUpInput.value);
                    const now = new Date();
                    const isOverdue = date < now;
                    
                    const formattedDate = date.toLocaleDateString('en-US', { 
                        month: 'short', 
                        day: 'numeric', 
                        year: 'numeric' 
                    });
                    
                    let content = `Follow-up: ${formattedDate}`;
                    if (isOverdue) {
                        content += ' <span class="badge badge-rejected" style="margin-left: 8px;">Overdue</span>';
                    }
                    
                    followUpSpan.innerHTML = content;
                    followUpPreview.style.color = isOverdue ? '#b91c1c' : '#1e40af';
                } else {
                    followUpSpan.textContent = 'No follow-up scheduled';
                    followUpPreview.style.color = '#475569';
                }
            }
            
            // Update notes
            const notesInput = document.getElementById('notes');
            const notesPreview = document.getElementById('preview-notes');
            if (notesPreview) {
                notesPreview.innerHTML = notesInput.value ? notesInput.value.replace(/\n/g, '<br>') : 'No discussion notes added yet.';
            }
            
            // Update requirements
            const requirementsInput = document.getElementById('requirements');
            const requirementsPreview = document.getElementById('preview-requirements');
            if (requirementsPreview) {
                requirementsPreview.innerHTML = requirementsInput.value ? requirementsInput.value.replace(/\n/g, '<br>') : 'No requirements specified.';
            }
        }
        
        // Add event listeners to all inputs
        inputs.forEach(input => {
            input.addEventListener('input', updatePreview);
            input.addEventListener('change', updatePreview);
        });
        
        // Form submission handling
        form.addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn && !submitBtn.disabled) {
                submitBtn.disabled = true;
                const originalContent = submitBtn.innerHTML;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            }
        });
        
        // Initialize preview
        updatePreview();
    });

    // Keyboard shortcuts
    document.addEventListener('keydown', function(e) {
        if (e.ctrlKey && e.key === 's') {
            e.preventDefault();
            document.querySelector('button[type="submit"]').click();
        }
    });
    </script>
</body>
</html>