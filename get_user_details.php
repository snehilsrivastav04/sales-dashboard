<?php
require_once 'includes/auth.php';
require_once 'includes/functions.php';

if (!$auth->isLoggedIn() || !$auth->isAdmin()) {
    header('HTTP/1.1 403 Forbidden');
    exit;
}

$user_id = $_GET['id'] ?? 0;

if (!$user_id) {
    header('HTTP/1.1 400 Bad Request');
    exit;
}

// Get user details
$query = "SELECT * FROM users WHERE id = :user_id";
$stmt = $functions->conn->prepare($query);
$stmt->execute([':user_id' => $user_id]);
$user_details = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user_details) {
    echo '<div class="text-center py-8 text-gray-500">User not found.</div>';
    exit;
}

// Get user interactions
$interactions_query = "SELECT * FROM interactions WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 10";
$stmt = $functions->conn->prepare($interactions_query);
$stmt->execute([':user_id' => $user_id]);
$user_interactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get user attendance
$attendance_query = "SELECT * FROM attendance WHERE user_id = :user_id ORDER BY date DESC LIMIT 10";
$stmt = $functions->conn->prepare($attendance_query);
$stmt->execute([':user_id' => $user_id]);
$user_attendance = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get user commissions
$commissions_query = "SELECT ce.*, i.client_name 
                     FROM commission_earnings ce 
                     JOIN interactions i ON ce.interaction_id = i.id 
                     WHERE ce.user_id = :user_id 
                     ORDER BY ce.created_at DESC LIMIT 10";
$stmt = $functions->conn->prepare($commissions_query);
$stmt->execute([':user_id' => $user_id]);
$user_commissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get user activity logs
$activity_query = "SELECT * FROM user_activity_log 
                  WHERE user_id = :user_id 
                  ORDER BY created_at DESC LIMIT 10";
$stmt = $functions->conn->prepare($activity_query);
$stmt->execute([':user_id' => $user_id]);
$user_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
    <!-- User Info Card -->
    <div class="col-span-1">
        <div class="bg-white rounded-lg border border-gray-200 p-6">
            <div class="text-center">
                <div class="w-20 h-20 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <span class="text-blue-600 font-bold text-2xl">
                        <?php echo strtoupper(substr($user_details['name'], 0, 1)); ?>
                    </span>
                </div>
                <h3 class="text-xl font-bold text-gray-800"><?php echo htmlspecialchars($user_details['name']); ?></h3>
                <p class="text-gray-600"><?php echo ucfirst($user_details['role']); ?></p>
                <div class="mt-4 space-y-2 text-sm text-gray-600 text-left">
                    <div><strong>Email:</strong> <?php echo $user_details['email']; ?></div>
                    <div><strong>Mobile:</strong> <?php echo $user_details['mobile'] ?: 'Not provided'; ?></div>
                    <div><strong>Status:</strong> 
                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium 
                            <?php echo $user_details['status'] == 'active' ? 'bg-green-100 text-green-800' : 
                                      ($user_details['status'] == 'inactive' ? 'bg-gray-100 text-gray-800' : 'bg-red-100 text-red-800'); ?>">
                            <?php echo ucfirst($user_details['status']); ?>
                        </span>
                    </div>
                    <div><strong>Joined:</strong> <?php echo date('M j, Y', strtotime($user_details['created_at'])); ?></div>
                    <?php if ($user_details['last_login']): ?>
                    <div><strong>Last Login:</strong> <?php echo date('M j, Y g:i A', strtotime($user_details['last_login'])); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistics -->
    <div class="col-span-2">
        <div class="grid grid-cols-2 gap-4">
            <div class="bg-blue-50 rounded-lg p-4 border border-blue-200">
                <div class="text-2xl font-bold text-blue-600"><?php echo count($user_interactions); ?></div>
                <div class="text-sm text-blue-700">Total Interactions</div>
            </div>
            <div class="bg-green-50 rounded-lg p-4 border border-green-200">
                <div class="text-2xl font-bold text-green-600">
                    <?php 
                    $approved_interactions = array_filter($user_interactions, function($i) {
                        return $i['status'] == 'approved';
                    });
                    echo count($approved_interactions);
                    ?>
                </div>
                <div class="text-sm text-green-700">Approved Interactions</div>
            </div>
            <div class="bg-purple-50 rounded-lg p-4 border border-purple-200">
                <div class="text-2xl font-bold text-purple-600"><?php echo count($user_attendance); ?></div>
                <div class="text-sm text-purple-700">Attendance Records</div>
            </div>
            <div class="bg-orange-50 rounded-lg p-4 border border-orange-200">
                <div class="text-2xl font-bold text-orange-600">
                    <?php
                    $total_commission = 0;
                    foreach ($user_commissions as $commission) {
                        if ($commission['status'] == 'approved') {
                            $total_commission += $commission['commission_amount'];
                        }
                    }
                    echo '$' . number_format($total_commission, 2);
                    ?>
                </div>
                <div class="text-sm text-orange-700">Total Commission</div>
            </div>
        </div>
    </div>
</div>

<!-- Tabs for different data sections -->
<div class="border-b mb-4">
    <button data-tab="interactions" class="tab-button active py-2 px-4 border-b-2 border-blue-500 text-blue-600 font-medium">Interactions</button>
    <button data-tab="attendance" class="tab-button py-2 px-4 border-b-2 border-transparent text-gray-500 hover:text-gray-700 font-medium">Attendance</button>
    <button data-tab="commissions" class="tab-button py-2 px-4 border-b-2 border-transparent text-gray-500 hover:text-gray-700 font-medium">Commissions</button>
    <button data-tab="activity" class="tab-button py-2 px-4 border-b-2 border-transparent text-gray-500 hover:text-gray-700 font-medium">Activity Log</button>
</div>

<!-- Interactions Tab -->
<div id="user-tab-interactions" class="user-tab-content">
    <h4 class="font-semibold text-gray-800 mb-3">Recent Interactions</h4>
    <?php if (count($user_interactions) > 0): ?>
    <div class="space-y-3">
        <?php foreach($user_interactions as $interaction): ?>
        <div class="border rounded-lg p-3">
            <div class="flex justify-between items-start">
                <div>
                    <h5 class="font-semibold"><?php echo htmlspecialchars($interaction['client_name']); ?></h5>
                    <p class="text-sm text-gray-600"><?php echo ucfirst($interaction['type']); ?> • <?php echo date('M j, Y g:i A', strtotime($interaction['created_at'])); ?></p>
                    <?php if ($interaction['notes']): ?>
                    <p class="text-sm text-gray-700 mt-1"><?php echo substr($interaction['notes'], 0, 100); ?>...</p>
                    <?php endif; ?>
                </div>
                <span class="text-xs px-2 py-1 rounded-full 
                    <?php echo $interaction['status'] == 'approved' ? 'bg-green-100 text-green-800' : 
                              ($interaction['status'] == 'pending' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800'); ?>">
                    <?php echo ucfirst($interaction['status']); ?>
                </span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <p class="text-gray-500 text-center py-4">No interactions found.</p>
    <?php endif; ?>
</div>

<!-- Attendance Tab -->
<div id="user-tab-attendance" class="user-tab-content hidden">
    <h4 class="font-semibold text-gray-800 mb-3">Recent Attendance</h4>
    <?php if (count($user_attendance) > 0): ?>
    <div class="space-y-3">
        <?php foreach($user_attendance as $attendance): ?>
        <div class="border rounded-lg p-3">
            <div class="flex justify-between items-center">
                <div>
                    <h5 class="font-semibold"><?php echo date('M j, Y', strtotime($attendance['date'])); ?></h5>
                    <p class="text-sm text-gray-600">
                        Check-in: <?php echo date('g:i A', strtotime($attendance['check_in'])); ?>
                        <?php if ($attendance['check_out']): ?>
                        • Check-out: <?php echo date('g:i A', strtotime($attendance['check_out'])); ?>
                        <?php endif; ?>
                    </p>
                    <?php if ($attendance['location']): ?>
                    <p class="text-sm text-gray-600">Location: <?php echo $attendance['location']; ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <p class="text-gray-500 text-center py-4">No attendance records found.</p>
    <?php endif; ?>
</div>

<!-- Commissions Tab -->
<div id="user-tab-commissions" class="user-tab-content hidden">
    <h4 class="font-semibold text-gray-800 mb-3">Recent Commissions</h4>
    <?php if (count($user_commissions) > 0): ?>
    <div class="space-y-3">
        <?php foreach($user_commissions as $commission): ?>
        <div class="border rounded-lg p-3">
            <div class="flex justify-between items-center">
                <div>
                    <h5 class="font-semibold"><?php echo htmlspecialchars($commission['client_name']); ?></h5>
                    <p class="text-sm text-gray-600"><?php echo date('M j, Y', strtotime($commission['commission_date'])); ?></p>
                </div>
                <div class="text-right">
                    <div class="font-bold text-green-600">$<?php echo number_format($commission['commission_amount'], 2); ?></div>
                    <span class="text-xs px-2 py-1 rounded-full 
                        <?php echo $commission['status'] == 'approved' ? 'bg-green-100 text-green-800' : 
                                  ($commission['status'] == 'pending' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800'); ?>">
                        <?php echo ucfirst($commission['status']); ?>
                    </span>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <p class="text-gray-500 text-center py-4">No commission records found.</p>
    <?php endif; ?>
</div>

<!-- Activity Log Tab -->
<div id="user-tab-activity" class="user-tab-content hidden">
    <h4 class="font-semibold text-gray-800 mb-3">Recent Activity</h4>
    <?php if (count($user_activities) > 0): ?>
    <div class="space-y-3">
        <?php foreach($user_activities as $activity): ?>
        <div class="border-l-4 border-blue-500 bg-gray-50 rounded-r-lg p-3">
            <p class="text-sm text-gray-700"><?php echo $activity['description']; ?></p>
            <p class="text-xs text-gray-500 mt-1"><?php echo date('M j, Y g:i A', strtotime($activity['created_at'])); ?></p>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <p class="text-gray-500 text-center py-4">No activity logs found.</p>
    <?php endif; ?>
</div>

<script>
// Tab functionality for user details
function initializeTabs() {
    const tabButtons = document.querySelectorAll('.tab-button');
    const tabContents = document.querySelectorAll('.user-tab-content');
    
    tabButtons.forEach(button => {
        button.addEventListener('click', function() {
            const tabName = this.getAttribute('data-tab');
            
            // Remove active state from all buttons
            tabButtons.forEach(btn => {
                btn.classList.remove('border-blue-500', 'text-blue-600');
                btn.classList.add('border-transparent', 'text-gray-500');
            });
            
            // Hide all tab contents
            tabContents.forEach(content => {
                content.classList.add('hidden');
            });
            
            // Activate current button
            this.classList.remove('border-transparent', 'text-gray-500');
            this.classList.add('border-blue-500', 'text-blue-600');
            
            // Show current tab content
            const activeTab = document.getElementById('user-tab-' + tabName);
            if (activeTab) {
                activeTab.classList.remove('hidden');
            }
        });
    });
}

// Initialize tabs immediately since this is loaded via AJAX
initializeTabs();

// Re-initialize if parent document loads this content directly
document.addEventListener('DOMContentLoaded', initializeTabs);
</script>