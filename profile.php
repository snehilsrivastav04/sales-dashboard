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

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $mobile = trim($_POST['mobile']);
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Basic validation
    if (empty($name) || empty($email)) {
        $error = 'Name and email are required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    }

    // Check if email already exists (excluding current user)
    if (empty($error)) {
        $check_email = $functions->conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $check_email->execute([$email, $user['id']]);
        if ($check_email->fetch()) {
            $error = 'This email address is already registered.';
        }
    }

    // Handle password change if provided
    if (empty($error) && (!empty($current_password) || !empty($new_password) || !empty($confirm_password))) {
        if (empty($current_password)) {
            $error = 'Current password is required to change password.';
        } elseif (!password_verify($current_password, $user['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (empty($new_password)) {
            $error = 'New password cannot be empty.';
        } elseif (strlen($new_password) < 6) {
            $error = 'New password must be at least 6 characters long.';
        } elseif ($new_password !== $confirm_password) {
            $error = 'New passwords do not match.';
        }
    }

    // Update profile if no errors
    if (empty($error)) {
        try {
            $functions->conn->beginTransaction();

            if (!empty($new_password)) {
                // Update with new password
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $query = "UPDATE users SET name = ?, email = ?, mobile = ?, password = ? WHERE id = ?";
                $stmt = $functions->conn->prepare($query);
                $stmt->execute([$name, $email, $mobile, $hashed_password, $user['id']]);
                
                // Update session with new password
                $_SESSION['user_password'] = $hashed_password;
            } else {
                // Update without changing password
                $query = "UPDATE users SET name = ?, email = ?, mobile = ? WHERE id = ?";
                $stmt = $functions->conn->prepare($query);
                $stmt->execute([$name, $email, $mobile, $user['id']]);
            }

            $functions->conn->commit();

            // Update session data
            $_SESSION['user_name'] = $name;
            $_SESSION['user_email'] = $email;
            $user = $auth->getCurrentUser(); // Refresh user data

            $success = 'Profile updated successfully!';
        } catch (Exception $e) {
            $functions->conn->rollBack();
            $error = 'Failed to update profile. Please try again.';
        }
    }
}

// Get user statistics for dashboard
$user_stats = [];
try {
    // Total interactions
    $stmt = $functions->conn->prepare("SELECT COUNT(*) as total FROM interactions WHERE user_id = ?");
    $stmt->execute([$user['id']]);
    $user_stats['total_interactions'] = $stmt->fetchColumn();

    // This month's interactions
    $stmt = $functions->conn->prepare("SELECT COUNT(*) as total FROM interactions WHERE user_id = ? AND MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
    $stmt->execute([$user['id']]);
    $user_stats['month_interactions'] = $stmt->fetchColumn();

    // This week's interactions
    $stmt = $functions->conn->prepare("SELECT COUNT(*) as total FROM interactions WHERE user_id = ? AND YEARWEEK(created_at) = YEARWEEK(CURRENT_DATE())");
    $stmt->execute([$user['id']]);
    $user_stats['week_interactions'] = $stmt->fetchColumn();

    // Recent attendance count (last 7 days)
    $stmt = $functions->conn->prepare("SELECT COUNT(*) as total FROM attendance WHERE user_id = ? AND date >= DATE_SUB(CURRENT_DATE(), INTERVAL 7 DAY)");
    $stmt->execute([$user['id']]);
    $user_stats['recent_attendance'] = $stmt->fetchColumn();

} catch (Exception $e) {
    // Initialize with zeros if there's an error
    $user_stats = [
        'total_interactions' => 0,
        'month_interactions' => 0,
        'week_interactions' => 0,
        'recent_attendance' => 0
    ];
}
?>

<?php include 'includes/header.php'; ?>

<div class="min-h-screen bg-slate-50 py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        
        <!-- Header Section -->
        <div class="mb-12 text-center">
            <h1 class="text-4xl font-light text-slate-900 tracking-tight mb-4">Profile Settings</h1>
            <p class="text-lg text-slate-600 max-w-2xl mx-auto">Manage your account information, security settings, and track your activity metrics</p>
        </div>

        <!-- Success/Error Messages -->
        <?php if ($success): ?>
        <div class="max-w-4xl mx-auto mb-8 bg-emerald-50 border border-emerald-200 text-emerald-700 px-6 py-5 rounded-2xl flex items-center shadow-sm">
            <i class="fas fa-check-circle text-emerald-500 text-xl mr-4"></i>
            <span class="font-medium"><?php echo $success; ?></span>
        </div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="max-w-4xl mx-auto mb-8 bg-rose-50 border border-rose-200 text-rose-700 px-6 py-5 rounded-2xl flex items-center shadow-sm">
            <i class="fas fa-exclamation-circle text-rose-500 text-xl mr-4"></i>
            <span class="font-medium"><?php echo $error; ?></span>
        </div>
        <?php endif; ?>

        <div class="max-w-6xl mx-auto grid grid-cols-1 lg:grid-cols-3 gap-8">
            
            <!-- Left Column - Profile Form -->
            <div class="lg:col-span-2 space-y-8">
                
                <!-- Basic Information Card -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden transition-all duration-300 hover:shadow-md">
                    <div class="px-8 py-6 border-b border-slate-100 bg-gradient-to-r from-slate-50 to-white">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-blue-600 rounded-xl flex items-center justify-center mr-4">
                                <i class="fas fa-user text-white text-lg"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-light text-slate-900">Basic Information</h2>
                                <p class="text-slate-500 text-sm mt-1">Update your personal details and contact information</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="p-8">
                        <form method="POST" class="space-y-6">
                            <input type="hidden" name="update_profile" value="1">
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label for="name" class="block text-sm font-medium text-slate-700 mb-3">Full Name</label>
                                    <input type="text" id="name" name="name" 
                                           value="<?php echo htmlspecialchars($user['name']); ?>"
                                           class="w-full px-4 py-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200 text-slate-700 placeholder-slate-400"
                                           placeholder="Enter your full name" required>
                                </div>
                                
                                <div>
                                    <label for="email" class="block text-sm font-medium text-slate-700 mb-3">Email Address</label>
                                    <input type="email" id="email" name="email" 
                                           value="<?php echo htmlspecialchars($user['email']); ?>"
                                           class="w-full px-4 py-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200 text-slate-700 placeholder-slate-400"
                                           placeholder="your.email@example.com" required>
                                </div>
                            </div>
                            
                            <div>
                                <label for="mobile" class="block text-sm font-medium text-slate-700 mb-3">Mobile Number</label>
                                <input type="tel" id="mobile" name="mobile" 
                                       value="<?php echo htmlspecialchars($user['mobile'] ?? ''); ?>"
                                       class="w-full px-4 py-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200 text-slate-700 placeholder-slate-400"
                                       placeholder="+1 (555) 123-4567">
                            </div>
                            
                            <div class="pt-6 border-t border-slate-100">
                                <h3 class="text-lg font-medium text-slate-900 mb-4 flex items-center">
                                    <i class="fas fa-lock text-blue-600 mr-3"></i>
                                    Change Password
                                    <span class="text-sm font-normal text-slate-500 ml-3">(Optional)</span>
                                </h3>
                                
                                <div class="space-y-4">
                                    <div>
                                        <label for="current_password" class="block text-sm font-medium text-slate-700 mb-2">Current Password</label>
                                        <input type="password" id="current_password" name="current_password" 
                                               class="w-full px-4 py-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200 text-slate-700 placeholder-slate-400"
                                               placeholder="Enter current password">
                                    </div>
                                    
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <label for="new_password" class="block text-sm font-medium text-slate-700 mb-2">New Password</label>
                                            <input type="password" id="new_password" name="new_password" 
                                                   class="w-full px-4 py-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200 text-slate-700 placeholder-slate-400"
                                                   placeholder="Enter new password">
                                        </div>
                                        
                                        <div>
                                            <label for="confirm_password" class="block text-sm font-medium text-slate-700 mb-2">Confirm New Password</label>
                                            <input type="password" id="confirm_password" name="confirm_password" 
                                                   class="w-full px-4 py-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition duration-200 text-slate-700 placeholder-slate-400"
                                                   placeholder="Confirm new password">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="pt-6">
                                <button type="submit" 
                                        class="w-full bg-gradient-to-r from-blue-600 to-blue-700 text-white py-4 px-6 rounded-xl hover:from-blue-700 hover:to-blue-800 transition duration-300 font-medium text-lg shadow-lg flex items-center justify-center group">
                                    <i class="fas fa-save mr-3 group-hover:scale-110 transition-transform duration-200"></i>
                                    Update Profile
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Activity Statistics -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden transition-all duration-300 hover:shadow-md">
                    <div class="px-8 py-6 border-b border-slate-100 bg-gradient-to-r from-slate-50 to-white">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-blue-600 rounded-xl flex items-center justify-center mr-4">
                                <i class="fas fa-chart-line text-white text-lg"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-light text-slate-900">Activity Overview</h2>
                                <p class="text-slate-500 text-sm mt-1">Your performance and engagement metrics</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="p-8">
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-6">
                            <!-- Total Interactions -->
                            <div class="text-center p-6 bg-blue-50 rounded-2xl border border-blue-100 transition-all duration-300 hover:shadow-sm">
                                <div class="w-12 h-12 bg-blue-600 rounded-xl flex items-center justify-center mx-auto mb-4">
                                    <i class="fas fa-users text-white text-lg"></i>
                                </div>
                                <div class="text-3xl font-light text-blue-900 mb-2"><?php echo $user_stats['total_interactions']; ?></div>
                                <div class="text-sm text-blue-700 font-medium">Total Interactions</div>
                            </div>
                            
                            <!-- This Month -->
                            <div class="text-center p-6 bg-slate-50 rounded-2xl border border-slate-100 transition-all duration-300 hover:shadow-sm">
                                <div class="w-12 h-12 bg-slate-600 rounded-xl flex items-center justify-center mx-auto mb-4">
                                    <i class="fas fa-calendar-alt text-white text-lg"></i>
                                </div>
                                <div class="text-3xl font-light text-slate-900 mb-2"><?php echo $user_stats['month_interactions']; ?></div>
                                <div class="text-sm text-slate-700 font-medium">This Month</div>
                            </div>
                            
                            <!-- This Week -->
                            <div class="text-center p-6 bg-slate-50 rounded-2xl border border-slate-100 transition-all duration-300 hover:shadow-sm">
                                <div class="w-12 h-12 bg-slate-600 rounded-xl flex items-center justify-center mx-auto mb-4">
                                    <i class="fas fa-calendar-week text-white text-lg"></i>
                                </div>
                                <div class="text-3xl font-light text-slate-900 mb-2"><?php echo $user_stats['week_interactions']; ?></div>
                                <div class="text-sm text-slate-700 font-medium">This Week</div>
                            </div>
                            
                            <!-- Recent Attendance -->
                            <div class="text-center p-6 bg-emerald-50 rounded-2xl border border-emerald-100 transition-all duration-300 hover:shadow-sm">
                                <div class="w-12 h-12 bg-emerald-600 rounded-xl flex items-center justify-center mx-auto mb-4">
                                    <i class="fas fa-user-check text-white text-lg"></i>
                                </div>
                                <div class="text-3xl font-light text-emerald-900 mb-2"><?php echo $user_stats['recent_attendance']; ?></div>
                                <div class="text-sm text-emerald-700 font-medium">Recent Attendance</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Right Column - Profile Summary & Actions -->
            <div class="space-y-8">
                
                <!-- Profile Summary -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden transition-all duration-300 hover:shadow-md">
                    <div class="px-6 py-5 border-b border-slate-100 bg-gradient-to-r from-slate-50 to-white">
                        <h3 class="text-xl font-light text-slate-900">Profile Summary</h3>
                    </div>
                    
                    <div class="p-6">
                        <div class="text-center mb-6">
                            <div class="w-24 h-24 bg-gradient-to-br from-blue-600 to-blue-800 rounded-full flex items-center justify-center mx-auto mb-4 shadow-lg">
                                <span class="text-white text-3xl font-light"><?php echo strtoupper(substr($user['name'], 0, 1)); ?></span>
                            </div>
                            <h3 class="text-2xl font-light text-slate-900 mb-2"><?php echo htmlspecialchars($user['name']); ?></h3>
                            <p class="text-slate-600 mb-4"><?php echo ucfirst($user['role']); ?></p>
                            <span class="inline-flex items-center px-4 py-2 rounded-full text-sm font-medium bg-blue-100 text-blue-800">
                                <i class="fas fa-circle text-blue-500 text-xs mr-2"></i>
                                Active
                            </span>
                        </div>
                        
                        <div class="space-y-4 border-t border-slate-100 pt-6">
                            <div class="flex items-center text-slate-700">
                                <i class="fas fa-envelope text-slate-400 mr-3 w-5 text-center"></i>
                                <span class="text-sm"><?php echo htmlspecialchars($user['email']); ?></span>
                            </div>
                            
                            <?php if (!empty($user['mobile'])): ?>
                            <div class="flex items-center text-slate-700">
                                <i class="fas fa-phone text-slate-400 mr-3 w-5 text-center"></i>
                                <span class="text-sm"><?php echo htmlspecialchars($user['mobile']); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <div class="flex items-center text-slate-700">
                                <i class="fas fa-calendar-alt text-slate-400 mr-3 w-5 text-center"></i>
                                <span class="text-sm">Joined <?php echo date('M Y', strtotime($user['created_at'])); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden transition-all duration-300 hover:shadow-md">
                    <div class="px-6 py-5 border-b border-slate-100 bg-gradient-to-r from-slate-50 to-white">
                        <h3 class="text-xl font-light text-slate-900">Quick Actions</h3>
                    </div>
                    
                    <div class="p-6">
                        <div class="space-y-3">
                            <a href="attendance.php" 
                               class="flex items-center p-4 rounded-xl border border-slate-200 hover:border-blue-300 hover:bg-blue-50 transition duration-200 group">
                                <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center mr-4 group-hover:bg-blue-200 transition duration-200">
                                    <i class="fas fa-calendar-check text-blue-600"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-slate-900 group-hover:text-blue-700 transition duration-200">Mark Attendance</div>
                                    <div class="text-sm text-slate-500">Check in for today</div>
                                </div>
                            </a>
                            
                            <a href="interactions.php" 
                               class="flex items-center p-4 rounded-xl border border-slate-200 hover:border-blue-300 hover:bg-blue-50 transition duration-200 group">
                                <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center mr-4 group-hover:bg-blue-200 transition duration-200">
                                    <i class="fas fa-users text-blue-600"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-slate-900 group-hover:text-blue-700 transition duration-200">Add Interaction</div>
                                    <div class="text-sm text-slate-500">Record client meeting</div>
                                </div>
                            </a>
                            
                            <a href="reports.php" 
                               class="flex items-center p-4 rounded-xl border border-slate-200 hover:border-blue-300 hover:bg-blue-50 transition duration-200 group">
                                <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center mr-4 group-hover:bg-blue-200 transition duration-200">
                                    <i class="fas fa-chart-bar text-blue-600"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-slate-900 group-hover:text-blue-700 transition duration-200">View Reports</div>
                                    <div class="text-sm text-slate-500">Performance analytics</div>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Security Tips -->
                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-2xl border border-blue-200 p-6">
                    <div class="flex items-center mb-4">
                        <i class="fas fa-shield-alt text-blue-600 text-xl mr-3"></i>
                        <h3 class="text-lg font-medium text-blue-900">Security Tips</h3>
                    </div>
                    <ul class="space-y-3 text-sm text-blue-800">
                        <li class="flex items-start">
                            <i class="fas fa-check text-blue-500 text-xs mt-1 mr-2"></i>
                            Use a strong, unique password
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check text-blue-500 text-xs mt-1 mr-2"></i>
                            Update your password regularly
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check text-blue-500 text-xs mt-1 mr-2"></i>
                            Keep your contact info current
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Add smooth interactions to form elements
    const inputs = document.querySelectorAll('input, textarea, select');
    inputs.forEach(input => {
        input.addEventListener('focus', function() {
            this.parentElement.classList.add('ring-2', 'ring-blue-200', 'ring-opacity-50');
        });
        
        input.addEventListener('blur', function() {
            this.parentElement.classList.remove('ring-2', 'ring-blue-200', 'ring-opacity-50');
        });
    });

    // Password validation feedback
    const newPassword = document.getElementById('new_password');
    const confirmPassword = document.getElementById('confirm_password');
    
    function validatePasswords() {
        if (newPassword.value && confirmPassword.value) {
            if (newPassword.value !== confirmPassword.value) {
                confirmPassword.classList.add('border-rose-500', 'bg-rose-50');
                confirmPassword.classList.remove('border-slate-300');
            } else {
                confirmPassword.classList.remove('border-rose-500', 'bg-rose-50');
                confirmPassword.classList.add('border-slate-300');
            }
        }
    }
    
    if (newPassword && confirmPassword) {
        newPassword.addEventListener('input', validatePasswords);
        confirmPassword.addEventListener('input', validatePasswords);
    }
});
</script>

<?php include 'includes/footer.php'; ?>