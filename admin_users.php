<?php
require_once 'includes/auth.php';
require_once 'includes/functions.php';

if (!$auth->isLoggedIn() || !$auth->isAdmin()) {
    header('Location: login.php');
    exit;
}

$user = $auth->getCurrentUser();
$success = '';
$error = '';

// Handle user management actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        if (isset($_POST['add_user'])) {
            $name = trim($_POST['name']);
            $email = trim($_POST['email']);
            $mobile = trim($_POST['mobile']);
            $password = $_POST['password'];
            $role = $_POST['role'];
            
            // Validate inputs
            if (empty($name) || empty($email) || empty($password)) {
                $error = 'Name, email, and password are required.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Invalid email format.';
            } else {
                // Check if email already exists
                $check_query = "SELECT id FROM users WHERE email = :email";
                $stmt = $functions->conn->prepare($check_query);
                $stmt->execute([':email' => $email]);
                
                if ($stmt->fetch()) {
                    $error = 'Email already exists.';
                } else {
                    // Hash password
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    
                    $query = "INSERT INTO users (name, email, mobile, password, role, created_at) 
                              VALUES (:name, :email, :mobile, :password, :role, NOW())";
                    $stmt = $functions->conn->prepare($query);
                    
                    if ($stmt->execute([
                        ':name' => $name,
                        ':email' => $email,
                        ':mobile' => $mobile,
                        ':password' => $hashed_password,
                        ':role' => $role
                    ])) {
                        $new_user_id = $functions->conn->lastInsertId();
                        
                        // Log the activity
                        $activity_query = "INSERT INTO user_activity_log 
                                          (user_id, activity_type, description, ip_address, user_agent)
                                          VALUES (:admin_id, 'user_created', :description, :ip, :agent)";
                        $stmt = $functions->conn->prepare($activity_query);
                        $stmt->execute([
                            ':admin_id' => $user['id'],
                            ':description' => "Created new user: {$name} ({$email}) with role: {$role}",
                            ':ip' => $_SERVER['REMOTE_ADDR'],
                            ':agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
                        ]);
                        
                        $success = 'User created successfully!';
                    } else {
                        $error = 'Failed to create user.';
                    }
                }
            }
        }
        elseif (isset($_POST['update_user'])) {
            $user_id = $_POST['user_id'];
            $name = trim($_POST['name']);
            $email = trim($_POST['email']);
            $mobile = trim($_POST['mobile']);
            $role = $_POST['role'];
            $status = $_POST['status'];
            
            // Check if email already exists for other users
            $check_query = "SELECT id FROM users WHERE email = :email AND id != :user_id";
            $stmt = $functions->conn->prepare($check_query);
            $stmt->execute([':email' => $email, ':user_id' => $user_id]);
            
            if ($stmt->fetch()) {
                $error = 'Email already exists for another user.';
            } else {
                $query = "UPDATE users SET 
                         name = :name, 
                         email = :email, 
                         mobile = :mobile, 
                         role = :role, 
                         status = :status,
                         updated_at = NOW()
                         WHERE id = :user_id";
                $stmt = $functions->conn->prepare($query);
                
                if ($stmt->execute([
                    ':name' => $name,
                    ':email' => $email,
                    ':mobile' => $mobile,
                    ':role' => $role,
                    ':status' => $status,
                    ':user_id' => $user_id
                ])) {
                    // Log the activity
                    $activity_query = "INSERT INTO user_activity_log 
                                      (user_id, activity_type, description, ip_address, user_agent)
                                      VALUES (:admin_id, 'user_updated', :description, :ip, :agent)";
                    $stmt = $functions->conn->prepare($activity_query);
                    $stmt->execute([
                        ':admin_id' => $user['id'],
                        ':description' => "Updated user ID: {$user_id} - Name: {$name}, Role: {$role}, Status: {$status}",
                        ':ip' => $_SERVER['REMOTE_ADDR'],
                        ':agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
                    ]);
                    
                    $success = 'User updated successfully!';
                } else {
                    $error = 'Failed to update user.';
                }
            }
        }
        elseif (isset($_POST['reset_password'])) {
            $user_id = $_POST['user_id'];
            $new_password = $_POST['new_password'];
            
            if (empty($new_password)) {
                $error = 'New password is required.';
            } else {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                
                $query = "UPDATE users SET password = :password, updated_at = NOW() WHERE id = :user_id";
                $stmt = $functions->conn->prepare($query);
                
                if ($stmt->execute([
                    ':password' => $hashed_password,
                    ':user_id' => $user_id
                ])) {
                    // Log the activity
                    $activity_query = "INSERT INTO user_activity_log 
                                      (user_id, activity_type, description, ip_address, user_agent)
                                      VALUES (:admin_id, 'password_reset', :description, :ip, :agent)";
                    $stmt = $functions->conn->prepare($activity_query);
                    $stmt->execute([
                        ':admin_id' => $user['id'],
                        ':description' => "Reset password for user ID: {$user_id}",
                        ':ip' => $_SERVER['REMOTE_ADDR'],
                        ':agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
                    ]);
                    
                    $success = 'Password reset successfully!';
                } else {
                    $error = 'Failed to reset password.';
                }
            }
        }
        elseif (isset($_POST['delete_user'])) {
            $user_id = $_POST['user_id'];
            
            // Prevent admin from deleting themselves
            if ($user_id == $user['id']) {
                $error = 'You cannot delete your own account.';
            } else {
                // Get user info for logging
                $user_query = "SELECT name, email FROM users WHERE id = :user_id";
                $stmt = $functions->conn->prepare($user_query);
                $stmt->execute([':user_id' => $user_id]);
                $user_to_delete = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user_to_delete) {
                    // Soft delete by setting status to inactive
                    $query = "UPDATE users SET status = 'inactive', updated_at = NOW() WHERE id = :user_id";
                    $stmt = $functions->conn->prepare($query);
                    
                    if ($stmt->execute([':user_id' => $user_id])) {
                        // Log the activity
                        $activity_query = "INSERT INTO user_activity_log 
                                          (user_id, activity_type, description, ip_address, user_agent)
                                          VALUES (:admin_id, 'user_deactivated', :description, :ip, :agent)";
                        $stmt = $functions->conn->prepare($activity_query);
                        $stmt->execute([
                            ':admin_id' => $user['id'],
                            ':description' => "Deactivated user: {$user_to_delete['name']} ({$user_to_delete['email']})",
                            ':ip' => $_SERVER['REMOTE_ADDR'],
                            ':agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
                        ]);
                        
                        $success = 'User deactivated successfully!';
                    } else {
                        $error = 'Failed to deactivate user.';
                    }
                } else {
                    $error = 'User not found.';
                }
            }
        }
    } catch (PDOException $e) {
        $error = 'Database error: ' . $e->getMessage();
        error_log('Database error in admin_users.php: ' . $e->getMessage());
    } catch (Exception $e) {
        $error = 'An error occurred: ' . $e->getMessage();
        error_log('Error in admin_users.php: ' . $e->getMessage());
    }
}

// Get all users
$query = "SELECT * FROM users ORDER BY role, name";
$stmt = $functions->conn->prepare($query);
$stmt->execute();
$all_users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get user activity logs
$activity_query = "SELECT al.*, u.name as user_name 
                  FROM user_activity_log al 
                  JOIN users u ON al.user_id = u.id 
                  ORDER BY al.created_at DESC 
                  LIMIT 100";
$stmt = $functions->conn->prepare($activity_query);
$stmt->execute();
$activity_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get detailed user statistics
$user_stats = [];
foreach ($all_users as $user_item) {
    if ($user_item['role'] == 'salesperson') {
        // Get interaction stats
        $interaction_query = "SELECT 
                    COUNT(*) as total_interactions,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_interactions,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_interactions,
                    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_interactions,
                    SUM(CASE WHEN type = 'visit' THEN 1 ELSE 0 END) as visits,
                    SUM(CASE WHEN type = 'call' THEN 1 ELSE 0 END) as calls,
                    MAX(created_at) as last_interaction
                  FROM interactions 
                  WHERE user_id = :user_id";
        $stmt = $functions->conn->prepare($interaction_query);
        $stmt->execute([':user_id' => $user_item['id']]);
        $interaction_stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get commission stats
        $commission_query = "SELECT 
                    COUNT(*) as total_commissions,
                    SUM(CASE WHEN status = 'approved' THEN commission_amount ELSE 0 END) as approved_commission,
                    SUM(CASE WHEN status = 'pending' THEN commission_amount ELSE 0 END) as pending_commission,
                    SUM(commission_amount) as total_commission
                  FROM commission_earnings 
                  WHERE user_id = :user_id";
        $stmt = $functions->conn->prepare($commission_query);
        $stmt->execute([':user_id' => $user_item['id']]);
        $commission_stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get attendance stats
        $attendance_query = "SELECT 
                    COUNT(*) as total_days,
                    COUNT(DISTINCT date) as unique_days,
                    MAX(date) as last_attendance
                  FROM attendance 
                  WHERE user_id = :user_id";
        $stmt = $functions->conn->prepare($attendance_query);
        $stmt->execute([':user_id' => $user_item['id']]);
        $attendance_stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $user_stats[$user_item['id']] = [
            'interactions' => $interaction_stats ?: [],
            'commissions' => $commission_stats ?: [],
            'attendance' => $attendance_stats ?: []
        ];
    }
}
?>

<?php include 'includes/header.php'; ?>

<div class="p-6">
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

    <!-- Header Section -->
    <div class="mb-8">
        <div class="flex justify-between items-center">
            <div>
                <h2 class="text-3xl font-bold text-gray-800">User Management</h2>
                <p class="text-gray-600 mt-2">Manage sales team members and monitor their activities</p>
            </div>
            <button onclick="showAddUserModal()" class="bg-blue-600 text-white py-2 px-4 rounded-lg hover:bg-blue-700 transition duration-200 font-medium flex items-center">
                <i class="fas fa-user-plus mr-2"></i>Add New User
            </button>
        </div>
    </div>

    <!-- Stats Overview -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="stats-card bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-xl shadow-lg p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-blue-100 text-sm font-medium">Total Users</p>
                    <h3 class="text-3xl font-bold mt-2"><?php echo count($all_users); ?></h3>
                </div>
                <i class="fas fa-users text-2xl opacity-80"></i>
            </div>
        </div>
        
        <div class="stats-card bg-gradient-to-r from-green-500 to-green-600 text-white rounded-xl shadow-lg p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-green-100 text-sm font-medium">Sales Team</p>
                    <h3 class="text-3xl font-bold mt-2">
                        <?php echo count(array_filter($all_users, function($u) { return $u['role'] == 'salesperson'; })); ?>
                    </h3>
                </div>
                <i class="fas fa-user-tie text-2xl opacity-80"></i>
            </div>
        </div>
        
        <div class="stats-card bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-xl shadow-lg p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-purple-100 text-sm font-medium">Active Users</p>
                    <h3 class="text-3xl font-bold mt-2">
                        <?php echo count(array_filter($all_users, function($u) { return $u['status'] == 'active'; })); ?>
                    </h3>
                </div>
                <i class="fas fa-user-check text-2xl opacity-80"></i>
            </div>
        </div>
        
        <div class="stats-card bg-gradient-to-r from-orange-500 to-orange-600 text-white rounded-xl shadow-lg p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-orange-100 text-sm font-medium">Today's Activities</p>
                    <h3 class="text-3xl font-bold mt-2">
                        <?php 
                        $today_activities = array_filter($activity_logs, function($log) {
                            return date('Y-m-d') == date('Y-m-d', strtotime($log['created_at']));
                        });
                        echo count($today_activities);
                        ?>
                    </h3>
                </div>
                <i class="fas fa-chart-line text-2xl opacity-80"></i>
            </div>
        </div>
    </div>

    <!-- Users Table -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden mb-8">
        <div class="px-6 py-4 border-b bg-gradient-to-r from-gray-50 to-gray-100">
            <div class="flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">All Users</h3>
                <span class="text-sm text-gray-600">
                    <?php echo count($all_users); ?> users total
                </span>
            </div>
        </div>
        
        <div class="p-6">
            <div class="overflow-x-auto rounded-lg border border-gray-200">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Contact</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Role & Status</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Activity</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Performance</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach($all_users as $user_item): 
                            $stats = $user_stats[$user_item['id']] ?? [];
                            $status_colors = [
                                'active' => 'bg-green-100 text-green-800',
                                'inactive' => 'bg-gray-100 text-gray-800',
                                'suspended' => 'bg-red-100 text-red-800'
                            ];
                            $role_colors = [
                                'admin' => 'bg-purple-100 text-purple-800',
                                'salesperson' => 'bg-blue-100 text-blue-800'
                            ];
                        ?>
                        <tr class="hover:bg-gray-50 transition duration-150">
                            <!-- User Info -->
                            <td class="px-4 py-4 whitespace-nowrap">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center mr-3">
                                        <span class="text-blue-600 font-bold text-sm">
                                            <?php echo strtoupper(substr($user_item['name'], 0, 1)); ?>
                                        </span>
                                    </div>
                                    <div>
                                        <div class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($user_item['name']); ?></div>
                                        <div class="text-sm text-gray-500">Joined: <?php echo date('M j, Y', strtotime($user_item['created_at'])); ?></div>
                                    </div>
                                </div>
                            </td>
                            
                            <!-- Contact Info -->
                            <td class="px-4 py-4 whitespace-nowrap">
                                <div class="text-sm text-gray-900"><?php echo htmlspecialchars($user_item['email']); ?></div>
                                <div class="text-sm text-gray-500"><?php echo $user_item['mobile'] ?: 'No mobile'; ?></div>
                            </td>
                            
                            <!-- Role & Status -->
                            <td class="px-4 py-4 whitespace-nowrap">
                                <div class="space-y-1">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $role_colors[$user_item['role']]; ?>">
                                        <?php echo ucfirst($user_item['role']); ?>
                                    </span>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $status_colors[$user_item['status']]; ?>">
                                        <?php echo ucfirst($user_item['status']); ?>
                                    </span>
                                </div>
                            </td>
                            
                            <!-- Activity -->
                            <td class="px-4 py-4 whitespace-nowrap">
                                <div class="text-sm text-gray-900">
                                    <?php if ($user_item['last_login']): ?>
                                        Last login: <?php echo date('M j, g:i A', strtotime($user_item['last_login'])); ?>
                                    <?php else: ?>
                                        Never logged in
                                    <?php endif; ?>
                                </div>
                                <div class="text-sm text-gray-500">
                                    <?php 
                                    $user_activities = array_filter($activity_logs, function($log) use ($user_item) {
                                        return $log['user_id'] == $user_item['id'];
                                    });
                                    echo count($user_activities) . ' activities';
                                    ?>
                                </div>
                            </td>
                            
                            <!-- Performance (for salespersons) -->
                            <td class="px-4 py-4 whitespace-nowrap">
                                <?php if ($user_item['role'] == 'salesperson' && isset($stats['interactions'])): ?>
                                    <div class="text-sm">
                                        <div class="text-gray-900 font-semibold">
                                            <?php echo $stats['interactions']['total_interactions'] ?? 0; ?> interactions
                                        </div>
                                        <div class="text-gray-500 text-xs">
                                            <?php echo $stats['commissions']['approved_commission'] ?? 0; ?> earned
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="text-sm text-gray-400">N/A</div>
                                <?php endif; ?>
                            </td>
                            
                            <!-- Actions -->
                            <td class="px-4 py-4 whitespace-nowrap text-sm font-medium">
                                <div class="flex space-x-2">
                                    <button onclick="viewUserDetails(<?php echo $user_item['id']; ?>)" 
                                            class="text-blue-600 hover:text-blue-900" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <button onclick="editUser(<?php echo $user_item['id']; ?>)" 
                                            class="text-green-600 hover:text-green-900" title="Edit User">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button onclick="resetUserPassword(<?php echo $user_item['id']; ?>)" 
                                            class="text-orange-600 hover:text-orange-900" title="Reset Password">
                                        <i class="fas fa-key"></i>
                                    </button>
                                    <?php if ($user_item['id'] != $user['id']): ?>
                                    <button onclick="deleteUser(<?php echo $user_item['id']; ?>)" 
                                            class="text-red-600 hover:text-red-900" title="Deactivate User">
                                        <i class="fas fa-user-slash"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- User Activity Logs -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <div class="px-6 py-4 border-b bg-gradient-to-r from-gray-50 to-gray-100">
            <div class="flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Recent Activity Logs</h3>
                <span class="text-sm text-gray-600">
                    Last 100 activities
                </span>
            </div>
        </div>
        
        <div class="p-6">
            <?php if (count($activity_logs) > 0): ?>
            <div class="space-y-4">
                <?php foreach($activity_logs as $log): ?>
                <div class="border-l-4 border-blue-500 bg-gray-50 rounded-r-lg p-4">
                    <div class="flex justify-between items-start">
                        <div class="flex-1">
                            <div class="flex items-center space-x-2 mb-1">
                                <span class="font-semibold text-gray-800"><?php echo $log['user_name']; ?></span>
                                <span class="text-sm text-gray-500">•</span>
                                <span class="text-sm text-gray-600 capitalize"><?php echo str_replace('_', ' ', $log['activity_type']); ?></span>
                            </div>
                            <p class="text-gray-700 text-sm"><?php echo $log['description']; ?></p>
                            <div class="flex items-center space-x-4 mt-2 text-xs text-gray-500">
                                <span><?php echo date('M j, Y g:i A', strtotime($log['created_at'])); ?></span>
                                <?php if ($log['ip_address']): ?>
                                <span>•</span>
                                <span>IP: <?php echo $log['ip_address']; ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="text-center py-12 text-gray-500">
                <i class="fas fa-clipboard-list text-3xl mb-3"></i>
                <div>No activity logs found</div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modals -->
<!-- Add User Modal -->
<div id="addUserModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-xl bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">Add New User</h3>
            <button onclick="closeModal('addUserModal')" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Full Name</label>
                    <input type="text" name="name" required 
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                    <input type="email" name="email" required 
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Mobile</label>
                    <input type="text" name="mobile" 
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                    <input type="password" name="password" required 
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Role</label>
                    <select name="role" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        <option value="salesperson">Salesperson</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
            </div>
            <div class="mt-6 flex space-x-3">
                <button type="button" onclick="closeModal('addUserModal')" 
                        class="flex-1 bg-gray-300 text-gray-700 py-2 px-4 rounded-lg hover:bg-gray-400 transition duration-200">
                    Cancel
                </button>
                <button type="submit" name="add_user" 
                        class="flex-1 bg-blue-600 text-white py-2 px-4 rounded-lg hover:bg-blue-700 transition duration-200">
                    Create User
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit User Modal -->
<div id="editUserModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-xl bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">Edit User</h3>
            <button onclick="closeModal('editUserModal')" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" id="editUserForm">
            <input type="hidden" name="user_id" id="edit_user_id">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Full Name</label>
                    <input type="text" name="name" id="edit_name" required 
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                    <input type="email" name="email" id="edit_email" required 
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Mobile</label>
                    <input type="text" name="mobile" id="edit_mobile" 
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Role</label>
                    <select name="role" id="edit_role" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        <option value="salesperson">Salesperson</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <select name="status" id="edit_status" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </div>
            </div>
            <div class="mt-6 flex space-x-3">
                <button type="button" onclick="closeModal('editUserModal')" 
                        class="flex-1 bg-gray-300 text-gray-700 py-2 px-4 rounded-lg hover:bg-gray-400 transition duration-200">
                    Cancel
                </button>
                <button type="submit" name="update_user" 
                        class="flex-1 bg-blue-600 text-white py-2 px-4 rounded-lg hover:bg-blue-700 transition duration-200">
                    Update User
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reset Password Modal -->
<div id="resetPasswordModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-xl bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">Reset Password</h3>
            <button onclick="closeModal('resetPasswordModal')" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" id="resetPasswordForm">
            <input type="hidden" name="user_id" id="reset_user_id">
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">New Password</label>
                <input type="password" name="new_password" required 
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="flex space-x-3">
                <button type="button" onclick="closeModal('resetPasswordModal')" 
                        class="flex-1 bg-gray-300 text-gray-700 py-2 px-4 rounded-lg hover:bg-gray-400 transition duration-200">
                    Cancel
                </button>
                <button type="submit" name="reset_password" 
                        class="flex-1 bg-orange-600 text-white py-2 px-4 rounded-lg hover:bg-orange-700 transition duration-200">
                    Reset Password
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Delete User Modal -->
<div id="deleteUserModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-xl bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">Deactivate User</h3>
            <button onclick="closeModal('deleteUserModal')" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" id="deleteUserForm">
            <input type="hidden" name="user_id" id="delete_user_id">
            <div class="mb-4">
                <p class="text-gray-700">Are you sure you want to deactivate this user? They will no longer be able to access the system.</p>
            </div>
            <div class="flex space-x-3">
                <button type="button" onclick="closeModal('deleteUserModal')" 
                        class="flex-1 bg-gray-300 text-gray-700 py-2 px-4 rounded-lg hover:bg-gray-400 transition duration-200">
                    Cancel
                </button>
                <button type="submit" name="delete_user" 
                        class="flex-1 bg-red-600 text-white py-2 px-4 rounded-lg hover:bg-red-700 transition duration-200">
                    Deactivate User
                </button>
            </div>
        </form>
    </div>
</div>

<!-- User Details Modal -->
<div id="userDetailsModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-full max-w-4xl shadow-lg rounded-xl bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">User Details</h3>
            <button onclick="closeModal('userDetailsModal')" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div id="userDetailsContent">
            <!-- User details will be loaded here via AJAX -->
        </div>
    </div>
</div>

<script>
// Modal functions
function showAddUserModal() {
    document.getElementById('addUserModal').classList.remove('hidden');
}

function editUser(userId) {
    // In a real implementation, you would fetch user data via AJAX
    // For now, we'll use a simplified approach
    document.getElementById('edit_user_id').value = userId;
    document.getElementById('editUserModal').classList.remove('hidden');
}

function resetUserPassword(userId) {
    document.getElementById('reset_user_id').value = userId;
    document.getElementById('resetPasswordModal').classList.remove('hidden');
}

function deleteUser(userId) {
    document.getElementById('delete_user_id').value = userId;
    document.getElementById('deleteUserModal').classList.remove('hidden');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.add('hidden');
}

function viewUserDetails(userId) {
    // Load user details via AJAX
    fetch(`get_user_details.php?id=${userId}`)
        .then(response => response.text())
        .then(data => {
            document.getElementById('userDetailsContent').innerHTML = data;
            document.getElementById('userDetailsModal').classList.remove('hidden');
            // Initialize tabs after content is loaded
            initializeTabs();
        })
        .catch(error => {
            console.error('Error loading user details:', error);
            alert('Error loading user details');
        });
}

// Initialize tabs functionality
function initializeTabs() {
    const tabButtons = document.querySelectorAll('[data-tab-button]');
    const tabPanels = document.querySelectorAll('[data-tab-panel]');

    // Add click handlers to all tab buttons
    tabButtons.forEach(button => {
        button.addEventListener('click', () => {
            const targetTab = button.getAttribute('data-tab-button');
            
            // Update active states of tab buttons
            tabButtons.forEach(btn => {
                if (btn.getAttribute('data-tab-button') === targetTab) {
                    btn.classList.add('bg-blue-600', 'text-white');
                    btn.classList.remove('text-gray-600', 'hover:text-gray-900');
                } else {
                    btn.classList.remove('bg-blue-600', 'text-white');
                    btn.classList.add('text-gray-600', 'hover:text-gray-900');
                }
            });

            // Show/hide appropriate tab panels
            tabPanels.forEach(panel => {
                if (panel.getAttribute('data-tab-panel') === targetTab) {
                    panel.classList.remove('hidden');
                } else {
                    panel.classList.add('hidden');
                }
            });
        });
    });

    // Activate the first tab by default if none are active
    const activeButton = document.querySelector('[data-tab-button].bg-blue-600');
    if (!activeButton && tabButtons.length > 0) {
        tabButtons[0].click();
    }
}

// Close modals when clicking outside
document.addEventListener('click', function(event) {
    if (event.target.classList.contains('bg-gray-600')) {
        event.target.classList.add('hidden');
    }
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
</style>

<?php include 'includes/footer.php'; ?>