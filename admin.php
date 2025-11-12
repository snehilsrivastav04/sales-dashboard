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

// Handle commission actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        if (isset($_POST['approve_commission'])) {
            $commission_id = $_POST['commission_id'];
            $notes = $_POST['approval_notes'] ?? '';
            
        $query = "UPDATE commission_earnings SET 
                  status = 'approved', 
                  approved_by = :admin_id, 
                  approved_at = NOW(),
                  notes = :notes
                  WHERE id = :commission_id";
        $stmt = $functions->conn->prepare($query);
        if ($stmt->execute([
            ':admin_id' => $user['id'],
            ':notes' => $notes,
            ':commission_id' => $commission_id
        ])) {
            $success = 'Commission approved successfully!';
        } else {
            $error = 'Failed to approve commission.';
        }
    }
    elseif (isset($_POST['reject_commission'])) {
        $commission_id = $_POST['commission_id'];
        $notes = $_POST['rejection_notes'] ?? '';
        
        $query = "UPDATE commission_earnings SET 
                  status = 'rejected', 
                  approved_by = :admin_id, 
                  approved_at = NOW(),
                  notes = :notes
                  WHERE id = :commission_id";
        $stmt = $functions->conn->prepare($query);
        if ($stmt->execute([
            ':admin_id' => $user['id'],
            ':notes' => $notes,
            ':commission_id' => $commission_id
        ])) {
            $success = 'Commission rejected successfully!';
        } else {
            $error = 'Failed to reject commission.';
        }
    }
    elseif (isset($_POST['approve_interaction'])) {
        $interaction_id = $_POST['interaction_id'];
        
        // Update interaction status
        $query = "UPDATE interactions SET 
                  status = 'approved', 
                  approved_by = :admin_id, 
                  approved_at = NOW()
                  WHERE id = :interaction_id";
        $stmt = $functions->conn->prepare($query);
        if ($stmt->execute([
            ':admin_id' => $user['id'],
            ':interaction_id' => $interaction_id
        ])) {
            
            // Check if commission should be generated
            $interaction_query = "SELECT i.*, u.name as salesperson_name 
                                 FROM interactions i 
                                 JOIN users u ON i.user_id = u.id 
                                 WHERE i.id = :interaction_id";
            $stmt = $functions->conn->prepare($interaction_query);
            $stmt->execute([':interaction_id' => $interaction_id]);
            $interaction = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($interaction) {
                // Check daily target for this salesperson
                $daily_query = "SELECT COUNT(*) as approved_count FROM interactions 
                               WHERE user_id = :user_id AND DATE(created_at) = DATE(:created_at) 
                               AND status = 'approved'";
                $stmt = $functions->conn->prepare($daily_query);
                $stmt->execute([
                    ':user_id' => $interaction['user_id'],
                    ':created_at' => $interaction['created_at']
                ]);
                $daily_approved = $stmt->fetch(PDO::FETCH_ASSOC)['approved_count'];
                
                // Get commission rules
                $commission_query = "SELECT * FROM commission_rules ORDER BY effective_date DESC, id DESC LIMIT 1";
                $stmt = $functions->conn->prepare($commission_query);
                $stmt->execute();
                $commission_rule = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['base_target' => 3, 'commission_per_extra' => 50.00];
                
                // Generate commission when daily target is reached or exceeded
                if ($daily_approved >= $commission_rule['base_target']) {
                    $commission_amount = $commission_rule['commission_per_extra'];
                    
                    $insert_query = "INSERT INTO commission_earnings 
                                    (user_id, interaction_id, commission_amount, commission_date, status, created_at)
                                    VALUES (:user_id, :interaction_id, :amount, DATE(:created_at), 'pending', NOW())";
                    $stmt = $functions->conn->prepare($insert_query);
                    $stmt->execute([
                        ':user_id' => $interaction['user_id'],
                        ':interaction_id' => $interaction_id,
                        ':amount' => $commission_amount,
                        ':created_at' => $interaction['created_at']
                    ]);
                }
            }
            
            $success = 'Interaction approved successfully!';
        } else {
            $error = 'Failed to approve interaction.';
        }
    }
    elseif (isset($_POST['reject_interaction'])) {
        $interaction_id = $_POST['interaction_id'];
        $rejection_reason = $_POST['rejection_reason'] ?? '';
        
        $query = "UPDATE interactions SET 
                  status = 'rejected', 
                  approved_by = :admin_id, 
                  approved_at = NOW(),
                  rejection_reason = :reason
                  WHERE id = :interaction_id";
        $stmt = $functions->conn->prepare($query);
        if ($stmt->execute([
            ':admin_id' => $user['id'],
            ':reason' => $rejection_reason,
            ':interaction_id' => $interaction_id
        ])) {
            $success = 'Interaction rejected successfully!';
        } else {
            $error = 'Failed to reject interaction.';
        }
    }
    elseif (isset($_POST['update_commission_rules'])) {
        $base_target = filter_input(INPUT_POST, 'base_target', FILTER_VALIDATE_INT);
        $commission_per_extra = filter_input(INPUT_POST, 'commission_per_extra', FILTER_VALIDATE_FLOAT);
        
        if ($base_target === false || $base_target < 1 || $commission_per_extra === false || $commission_per_extra < 0) {
            $error = 'Invalid input values. Base target must be a positive integer and commission must be a positive number.';
        } else {
            try {
                // Start transaction
                $functions->conn->beginTransaction();
                
                // Insert new commission rule (keeping history)
                $query = "INSERT INTO commission_rules 
                          (name, description, base_target, commission_per_extra, effective_date)
                          VALUES (:name, :description, :base_target, :commission_per_extra, CURDATE())";
                
                $stmt = $functions->conn->prepare($query);
                $result = $stmt->execute([
                    ':name' => 'Standard Commission Rule',
                    ':description' => 'Base target: ' . $base_target . ' clients/day, ₹' . $commission_per_extra . ' commission per extra client',
                    ':base_target' => $base_target,
                    ':commission_per_extra' => $commission_per_extra
                ]);
                
                if ($result && $stmt->rowCount() > 0) {
                    $functions->conn->commit();
                    $success = 'Commission rules updated successfully!';
                } else {
                    throw new Exception('Failed to insert new commission rule');
                }
            } catch (Exception $e) {
                $functions->conn->rollBack();
                $error = 'Failed to update commission rules: ' . $e->getMessage();
                error_log('Error updating commission rules: ' . $e->getMessage());
            }
        }
    }
    elseif (isset($_POST['update_targets'])) {
        $user_id = $_POST['user_id'];
        $daily_target = $_POST['daily_target'];
        $monthly_target = $_POST['monthly_target'];
        
        // Check if target exists
        $check_query = "SELECT id FROM lead_targets WHERE user_id = :user_id";
        $stmt = $functions->conn->prepare($check_query);
        $stmt->execute([':user_id' => $user_id]);
        
        if ($stmt->fetch()) {
            // Update existing target
            $query = "UPDATE lead_targets SET 
                      daily_target = :daily_target, 
                      monthly_target = :monthly_target,
                      effective_date = CURDATE()
                      WHERE user_id = :user_id";
        } else {
            // Insert new target
            $query = "INSERT INTO lead_targets 
                      (user_id, daily_target, monthly_target, effective_date)
                      VALUES (:user_id, :daily_target, :monthly_target, CURDATE())";
        }
        
        $stmt = $functions->conn->prepare($query);
        if ($stmt->execute([
            ':user_id' => $user_id,
            ':daily_target' => $daily_target,
            ':monthly_target' => $monthly_target
        ])) {
            $success = 'Targets updated successfully!';
        } else {
            $error = 'Failed to update targets.';
        }
    }
    } catch (PDOException $e) {
        $error = 'Database error: ' . $e->getMessage();
        error_log('Database error in admin.php: ' . $e->getMessage());
    } catch (Exception $e) {
        $error = 'An error occurred: ' . $e->getMessage();
        error_log('Error in admin.php: ' . $e->getMessage());
    }
}

// Get all data for admin panel
$all_interactions = $functions->getAllInteractions();

// Get all users for filtering
$query = "SELECT id, name, email, created_at FROM users WHERE role = 'salesperson' ORDER BY name";
$stmt = $functions->conn->prepare($query);
$stmt->execute();
$salespersons = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get attendance data
$query = "SELECT a.*, u.name as user_name FROM attendance a 
          JOIN users u ON a.user_id = u.id 
          ORDER BY a.date DESC, a.check_in DESC 
          LIMIT 50";
$stmt = $functions->conn->prepare($query);
$stmt->execute();
$attendance_records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get commission data
$commission_query = "SELECT 
    ce.*,
    i.client_name,
    i.type as interaction_type,
    u.name as salesperson_name,
    admin.name as approved_by_name
FROM commission_earnings ce
JOIN interactions i ON ce.interaction_id = i.id
JOIN users u ON ce.user_id = u.id
LEFT JOIN users admin ON ce.approved_by = admin.id
ORDER BY ce.created_at DESC
LIMIT 100";
$stmt = $functions->conn->prepare($commission_query);
$stmt->execute();
$commission_earnings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get pending approvals count
$pending_interactions_query = "SELECT COUNT(*) as count FROM interactions WHERE status = 'pending'";
$stmt = $functions->conn->prepare($pending_interactions_query);
$stmt->execute();
$pending_interactions = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$pending_commissions_query = "SELECT COUNT(*) as count FROM commission_earnings WHERE status = 'pending'";
$stmt = $functions->conn->prepare($pending_commissions_query);
$stmt->execute();
$pending_commissions = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Get commission rules
$commission_rules_query = "SELECT * FROM commission_rules ORDER BY effective_date DESC, id DESC LIMIT 1";
$stmt = $functions->conn->prepare($commission_rules_query);
$stmt->execute();
$commission_rule = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['base_target' => 3, 'commission_per_extra' => 50.00];

// Get user targets
$targets_query = "SELECT lt.*, u.name as user_name FROM lead_targets lt 
                  JOIN users u ON lt.user_id = u.id 
                  ORDER BY lt.effective_date DESC";
$stmt = $functions->conn->prepare($targets_query);
$stmt->execute();
$user_targets = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle filters
$filter_user = $_GET['user'] ?? '';
$filter_type = $_GET['type'] ?? '';
$filter_date = $_GET['date'] ?? '';
$filter_date_range = $_GET['date_range'] ?? '';
$filter_status = $_GET['status'] ?? '';

$where_conditions = [];
$params = [];

if ($filter_user) {
    $where_conditions[] = "i.user_id = :user_id";
    $params[':user_id'] = $filter_user;
}

if ($filter_type) {
    $where_conditions[] = "i.type = :type";
    $params[':type'] = $filter_type;
}

if ($filter_date) {
    $where_conditions[] = "DATE(i.created_at) = :date";
    $params[':date'] = $filter_date;
}

if ($filter_status) {
    $where_conditions[] = "i.status = :status";
    $params[':status'] = $filter_status;
}

if ($filter_date_range) {
    $date_range = explode(' to ', $filter_date_range);
    if (count($date_range) == 2) {
        $where_conditions[] = "DATE(i.created_at) BETWEEN :start_date AND :end_date";
        $params[':start_date'] = trim($date_range[0]);
        $params[':end_date'] = trim($date_range[1]);
    }
}

$where_sql = '';
if (!empty($where_conditions)) {
    $where_sql = 'WHERE ' . implode(' AND ', $where_conditions);
}

$query = "SELECT i.*, u.name as salesperson_name 
          FROM interactions i 
          JOIN users u ON i.user_id = u.id 
          $where_sql 
          ORDER BY i.created_at DESC";
$stmt = $functions->conn->prepare($query);
$stmt->execute($params);
$filtered_interactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate stats
$total_visits = array_filter($all_interactions, function($item) {
    return $item['type'] == 'visit';
});
$total_calls = array_filter($all_interactions, function($item) {
    return $item['type'] == 'call';
});

$today_interactions = array_filter($all_interactions, function($item) {
    return date('Y-m-d') == date('Y-m-d', strtotime($item['created_at']));
});

// Calculate commission statistics
$total_commission = 0;
$approved_commission = 0;
$pending_commission = 0;
foreach ($commission_earnings as $earning) {
    $total_commission += $earning['commission_amount'];
    if ($earning['status'] == 'approved') {
        $approved_commission += $earning['commission_amount'];
    } elseif ($earning['status'] == 'pending') {
        $pending_commission += $earning['commission_amount'];
    }
}

// Get performance stats
$performance_stats = [];
foreach ($salespersons as $person) {
    $query = "SELECT 
                COUNT(*) as total_interactions,
                SUM(CASE WHEN type = 'visit' THEN 1 ELSE 0 END) as visits,
                SUM(CASE WHEN type = 'call' THEN 1 ELSE 0 END) as calls,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                MAX(created_at) as last_activity
              FROM interactions 
              WHERE user_id = :user_id";
    $stmt = $functions->conn->prepare($query);
    $stmt->execute([':user_id' => $person['id']]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $performance_stats[$person['id']] = $stats;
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
                <h2 class="text-3xl font-bold text-gray-800">Admin Dashboard</h2>
                <p class="text-gray-600 mt-2">Monitor team performance and manage commissions</p>
            </div>
            <div class="flex space-x-3">
                <button onclick="exportToCSV()" class="bg-green-600 text-white py-2 px-4 rounded-lg hover:bg-green-700 transition duration-200 font-medium flex items-center">
                    <i class="fas fa-download mr-2"></i>Export CSV
                </button>
                <button onclick="printReport()" class="bg-blue-600 text-white py-2 px-4 rounded-lg hover:bg-blue-700 transition duration-200 font-medium flex items-center">
                    <i class="fas fa-print mr-2"></i>Print Report
                </button>
            </div>
        </div>
    </div>

    <!-- Stats Overview -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <!-- Team Members -->
        <div class="stats-card bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-xl shadow-lg p-6 transform hover:scale-105 transition-transform duration-200">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-blue-100 text-sm font-medium">Sales Team</p>
                    <h3 class="text-3xl font-bold mt-2"><?php echo count($salespersons); ?></h3>
                    <p class="text-blue-100 text-xs mt-2">Active members</p>
                </div>
                <div class="p-3 bg-blue-400 bg-opacity-30 rounded-full">
                    <i class="fas fa-users text-2xl"></i>
                </div>
            </div>
        </div>
        
        <!-- Pending Approvals -->
        <div class="stats-card bg-gradient-to-r from-yellow-500 to-yellow-600 text-white rounded-xl shadow-lg p-6 transform hover:scale-105 transition-transform duration-200">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-yellow-100 text-sm font-medium">Pending Approvals</p>
                    <h3 class="text-3xl font-bold mt-2"><?php echo $pending_interactions + $pending_commissions; ?></h3>
                    <div class="text-yellow-100 text-xs mt-2">
                        <?php echo $pending_interactions; ?> interactions, <?php echo $pending_commissions; ?> commissions
                    </div>
                </div>
                <div class="p-3 bg-yellow-400 bg-opacity-30 rounded-full">
                    <i class="fas fa-clock text-2xl"></i>
                </div>
            </div>
        </div>
        
        <!-- Total Commission -->
        <div class="stats-card bg-gradient-to-r from-green-500 to-green-600 text-white rounded-xl shadow-lg p-6 transform hover:scale-105 transition-transform duration-200">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-green-100 text-sm font-medium">Total Commission</p>
                    <h3 class="text-3xl font-bold mt-2">$<?php echo number_format($total_commission, 2); ?></h3>
                    <div class="text-green-100 text-xs mt-2">
                        $<?php echo number_format($approved_commission, 2); ?> approved
                    </div>
                </div>
                <div class="p-3 bg-green-400 bg-opacity-30 rounded-full">
                    <i class="fas fa-money-bill-wave text-2xl"></i>
                </div>
            </div>
        </div>
        
        <!-- Today's Activities -->
        <div class="stats-card bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-xl shadow-lg p-6 transform hover:scale-105 transition-transform duration-200">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-purple-100 text-sm font-medium">Today's Activities</p>
                    <h3 class="text-3xl font-bold mt-2"><?php echo count($today_interactions); ?></h3>
                    <p class="text-purple-100 text-xs mt-2">Real-time tracking</p>
                </div>
                <div class="p-3 bg-purple-400 bg-opacity-30 rounded-full">
                    <i class="fas fa-chart-line text-2xl"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions Tabs -->
    <div class="bg-white rounded-xl shadow-lg p-6 mb-8">
        <div class="flex space-x-4 border-b mb-6">
            <button onclick="showTab('interactions')" id="tab-interactions" class="tab-button py-2 px-4 border-b-2 border-blue-500 text-blue-600 font-medium">Interactions</button>
            <button onclick="showTab('commissions')" id="tab-commissions" class="tab-button py-2 px-4 border-b-2 border-transparent text-gray-500 hover:text-gray-700 font-medium">Commissions</button>
            <button onclick="showTab('targets')" id="tab-targets" class="tab-button py-2 px-4 border-b-2 border-transparent text-gray-500 hover:text-gray-700 font-medium">Targets</button>
            <button onclick="showTab('approvals')" id="tab-approvals" class="tab-button py-2 px-4 border-b-2 border-transparent text-gray-500 hover:text-gray-700 font-medium">Pending Approvals</button>
        </div>

        <!-- Interactions Tab -->
        <div id="tab-content-interactions" class="tab-content">
            <!-- Filters Section -->
            <div class="mb-6">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-xl font-bold text-gray-800">Filter Interactions</h3>
                    <button type="button" onclick="resetFilters()" class="text-sm text-gray-500 hover:text-gray-700 flex items-center">
                        <i class="fas fa-redo mr-1"></i> Reset Filters
                    </button>
                </div>
                
                <form method="GET" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                    <div>
                        <label for="user" class="block text-sm font-medium text-gray-700 mb-2">Salesperson</label>
                        <select id="user" name="user" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white">
                            <option value="">All Team Members</option>
                            <?php foreach($salespersons as $person): ?>
                            <option value="<?php echo $person['id']; ?>" <?php echo $filter_user == $person['id'] ? 'selected' : ''; ?>>
                                <?php echo $person['name']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div>
                        <label for="type" class="block text-sm font-medium text-gray-700 mb-2">Interaction Type</label>
                        <select id="type" name="type" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white">
                            <option value="">All Types</option>
                            <option value="visit" <?php echo $filter_type == 'visit' ? 'selected' : ''; ?>>Physical Visit</option>
                            <option value="call" <?php echo $filter_type == 'call' ? 'selected' : ''; ?>>Phone Call</option>
                        </select>
                    </div>
                    
                    <div>
                        <label for="status" class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                        <select id="status" name="status" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white">
                            <option value="">All Status</option>
                            <option value="pending" <?php echo $filter_status == 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $filter_status == 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="rejected" <?php echo $filter_status == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        </select>
                    </div>
                    
                    <div>
                        <label for="date" class="block text-sm font-medium text-gray-700 mb-2">Specific Date</label>
                        <input type="date" id="date" name="date" value="<?php echo $filter_date; ?>" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    
                    <div class="flex items-end">
                        <button type="submit" class="w-full bg-gradient-to-r from-blue-500 to-blue-600 text-white py-3 px-6 rounded-lg hover:from-blue-600 hover:to-blue-700 transition duration-200 font-medium shadow-lg">
                            <i class="fas fa-filter mr-2"></i>Apply Filters
                        </button>
                    </div>
                </form>
            </div>

            <!-- Interactions Table -->
            <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                <div class="px-6 py-4 border-b bg-gradient-to-r from-gray-50 to-gray-100">
                    <div class="flex justify-between items-center">
                        <h3 class="text-xl font-bold text-gray-800">Client Interactions</h3>
                        <span class="text-sm text-gray-600">
                            <?php echo count($filtered_interactions); ?> records found
                        </span>
                    </div>
                </div>
                
                <div class="p-6">
                    <?php if (count($filtered_interactions) > 0): ?>
                    <div class="overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date & Time</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Salesperson</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Client</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach($filtered_interactions as $interaction): 
                                    $status_colors = [
                                        'approved' => 'bg-green-100 text-green-800',
                                        'pending' => 'bg-yellow-100 text-yellow-800',
                                        'rejected' => 'bg-red-100 text-red-800'
                                    ];
                                ?>
                                <tr class="hover:bg-gray-50 transition duration-150">
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-gray-900"><?php echo date('M j, Y', strtotime($interaction['created_at'])); ?></div>
                                        <div class="text-sm text-gray-500"><?php echo date('g:i A', strtotime($interaction['created_at'])); ?></div>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center mr-3">
                                                <span class="text-blue-600 font-bold text-sm"><?php echo strtoupper(substr($interaction['salesperson_name'], 0, 1)); ?></span>
                                            </div>
                                            <div class="text-sm font-medium text-gray-900"><?php echo $interaction['salesperson_name']; ?></div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4">
                                        <div class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($interaction['client_name']); ?></div>
                                        <?php if ($interaction['contact_number']): ?>
                                        <div class="text-sm text-gray-500"><?php echo $interaction['contact_number']; ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $interaction['type'] == 'visit' ? 'bg-blue-100 text-blue-800' : 'bg-green-100 text-green-800'; ?>">
                                            <?php echo ucfirst($interaction['type']); ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium <?php echo $status_colors[$interaction['status']]; ?>">
                                            <?php echo ucfirst($interaction['status']); ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap text-sm font-medium">
                                        <button onclick="viewInteraction(<?php echo $interaction['id']; ?>)" class="text-blue-600 hover:text-blue-900 mr-3">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <?php if ($interaction['status'] == 'pending'): ?>
                                        <button onclick="approveInteraction(<?php echo $interaction['id']; ?>)" class="text-green-600 hover:text-green-900 mr-3">
                                            <i class="fas fa-check"></i>
                                        </button>
                                        <button onclick="rejectInteraction(<?php echo $interaction['id']; ?>)" class="text-red-600 hover:text-red-900">
                                            <i class="fas fa-times"></i>
                                        </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-12">
                        <div class="mx-auto w-24 h-24 bg-gray-100 rounded-full flex items-center justify-center mb-4">
                            <i class="fas fa-search text-gray-400 text-3xl"></i>
                        </div>
                        <h3 class="text-lg font-medium text-gray-900 mb-2">No interactions found</h3>
                        <p class="text-gray-500">Try adjusting your search criteria.</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Commissions Tab -->
        <div id="tab-content-commissions" class="tab-content hidden">
            <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                <div class="px-6 py-4 border-b bg-gradient-to-r from-gray-50 to-gray-100">
                    <div class="flex justify-between items-center">
                        <h3 class="text-xl font-bold text-gray-800">Commission Management</h3>
                        <div class="text-sm text-gray-600">
                            Base Target: <?php echo $commission_rule['base_target']; ?> clients • Rate: $<?php echo number_format($commission_rule['commission_per_extra'], 2); ?>
                        </div>
                    </div>
                </div>
                
                <div class="p-6">
                    <?php if (count($commission_earnings) > 0): ?>
                    <div class="overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Salesperson</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Client</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Approved By</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach($commission_earnings as $earning): 
                                    $status_colors = [
                                        'approved' => 'bg-green-100 text-green-800',
                                        'pending' => 'bg-yellow-100 text-yellow-800',
                                        'rejected' => 'bg-red-100 text-red-800'
                                    ];
                                ?>
                                <tr class="hover:bg-gray-50 transition duration-150">
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-gray-900"><?php echo date('M j, Y', strtotime($earning['commission_date'])); ?></div>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-gray-900"><?php echo $earning['salesperson_name']; ?></div>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="text-sm text-gray-900"><?php echo htmlspecialchars($earning['client_name']); ?></div>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="text-sm font-bold text-green-600">$<?php echo number_format($earning['commission_amount'], 2); ?></div>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium <?php echo $status_colors[$earning['status']]; ?>">
                                            <?php echo ucfirst($earning['status']); ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <?php echo $earning['approved_by_name'] ?: '--'; ?>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap text-sm font-medium">
                                        <?php if ($earning['status'] == 'pending'): ?>
                                        <button onclick="approveCommission(<?php echo $earning['id']; ?>)" class="text-green-600 hover:text-green-900 mr-3">
                                            <i class="fas fa-check"></i> Approve
                                        </button>
                                        <button onclick="rejectCommission(<?php echo $earning['id']; ?>)" class="text-red-600 hover:text-red-900">
                                            <i class="fas fa-times"></i> Reject
                                        </button>
                                        <?php else: ?>
                                        <span class="text-gray-400">Processed</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Commission Summary -->
                    <div class="mt-6 grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="bg-green-50 p-4 rounded-lg border border-green-200">
                            <div class="text-2xl font-bold text-green-600">$<?php echo number_format($approved_commission, 2); ?></div>
                            <div class="text-sm text-green-700">Approved Commission</div>
                        </div>
                        <div class="bg-yellow-50 p-4 rounded-lg border border-yellow-200">
                            <div class="text-2xl font-bold text-yellow-600">$<?php echo number_format($pending_commission, 2); ?></div>
                            <div class="text-sm text-yellow-700">Pending Commission</div>
                        </div>
                        <div class="bg-blue-50 p-4 rounded-lg border border-blue-200">
                            <div class="text-2xl font-bold text-blue-600">$<?php echo number_format($total_commission, 2); ?></div>
                            <div class="text-sm text-blue-700">Total Commission</div>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-12">
                        <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                            <i class="fas fa-coins text-gray-400 text-3xl"></i>
                        </div>
                        <h4 class="text-lg font-medium text-gray-900 mb-2">No commission records</h4>
                        <p class="text-gray-500">Commission earnings will appear here once team members exceed their daily targets.</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Targets Tab -->
        <div id="tab-content-targets" class="tab-content hidden">
            <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                <div class="px-6 py-4 border-b bg-gradient-to-r from-gray-50 to-gray-100">
                    <div class="flex justify-between items-center">
                        <h3 class="text-xl font-bold text-gray-800">Sales Targets Management</h3>
                        <div class="text-sm text-gray-600">
                            Set individual targets for team members
                        </div>
                    </div>
                </div>
                
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Current Targets -->
                        <div>
                            <h4 class="text-lg font-semibold text-gray-800 mb-4">Current Targets</h4>
                            <div class="space-y-4">
                                <?php foreach($salespersons as $person): 
                                    $user_target = array_filter($user_targets, function($target) use ($person) {
                                        return $target['user_id'] == $person['id'];
                                    });
                                    $user_target = $user_target ? array_values($user_target)[0] : ['daily_target' => 3, 'monthly_target' => 60];
                                ?>
                                <div class="border rounded-lg p-4">
                                    <div class="flex justify-between items-center mb-2">
                                        <h5 class="font-semibold text-gray-800"><?php echo $person['name']; ?></h5>
                                        <button onclick="editTargets(<?php echo $person['id']; ?>, <?php echo $user_target['daily_target']; ?>, <?php echo $user_target['monthly_target']; ?>)" 
                                                class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                                            Edit Targets
                                        </button>
                                    </div>
                                    <div class="grid grid-cols-2 gap-4 text-sm">
                                        <div>
                                            <span class="text-gray-600">Daily:</span>
                                            <span class="font-semibold ml-2"><?php echo $user_target['daily_target']; ?> clients</span>
                                        </div>
                                        <div>
                                            <span class="text-gray-600">Monthly:</span>
                                            <span class="font-semibold ml-2"><?php echo $user_target['monthly_target']; ?> clients</span>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Commission Rules -->
                        <div>
                            <h4 class="text-lg font-semibold text-gray-800 mb-4">Commission Rules</h4>
                            <form method="POST" class="space-y-4">
                                <div class="bg-blue-50 rounded-lg p-4 border border-blue-200">
                                    <div class="space-y-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Base Target (Clients/Day)</label>
                                            <input type="number" name="base_target" 
                                                   value="<?php echo $commission_rule['base_target']; ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                                                   min="1" required>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Commission per Extra Client (₹)</label>
                                            <input type="number" name="commission_per_extra" 
                                                   value="<?php echo $commission_rule['commission_per_extra']; ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                                                   min="0" step="0.01" required>
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <button type="submit" name="update_commission_rules"
                                            class="w-full bg-blue-600 text-white py-2 px-4 rounded-lg hover:bg-blue-700 transition duration-200">
                                        Update Commission Rules
                                    </button>
                                </div>
                            </form>
                            <h4 class="text-lg font-semibold text-gray-800 mb-4">Commission Rules</h4>
                            <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-4">
                                <div class="flex justify-between items-center mb-2">
                                    <h5 class="font-semibold text-blue-800">Current Rules</h5>
                                    <span class="text-sm text-blue-600">Effective: <?php echo date('M j, Y', strtotime($commission_rule['effective_date'])); ?></span>
                                </div>
                                <div class="space-y-2 text-sm">
                                    <div class="flex justify-between">
                                        <span class="text-blue-700">Base Target:</span>
                                        <span class="font-semibold"><?php echo $commission_rule['base_target']; ?> clients/day</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-blue-700">Commission Rate:</span>
                                        <span class="font-semibold">$<?php echo number_format($commission_rule['commission_per_extra'], 2); ?>/extra client</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Update Commission Rules -->
                            <div class="border rounded-lg p-4">
                                <h5 class="font-semibold text-gray-800 mb-3">Update Commission Rules</h5>
                                <form method="POST" class="space-y-3">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Base Target (clients/day)</label>
                                        <input type="number" name="base_target" value="<?php echo $commission_rule['base_target']; ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" min="1" required>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Commission per Extra Client ($)</label>
                                        <input type="number" name="commission_per_extra" value="<?php echo $commission_rule['commission_per_extra']; ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" min="0" step="0.01" required>
                                    </div>
                                    <button type="submit" name="update_commission_rules" 
                                            class="w-full bg-blue-600 text-white py-2 px-4 rounded-lg hover:bg-blue-700 transition duration-200">
                                        Update Rules
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Approvals Tab -->
        <div id="tab-content-approvals" class="tab-content hidden">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Pending Interactions -->
                <div class="bg-white rounded-xl shadow-lg p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-xl font-bold text-gray-800">Pending Interactions</h3>
                        <span class="bg-yellow-100 text-yellow-800 px-2 py-1 rounded-full text-sm font-medium">
                            <?php echo $pending_interactions; ?> pending
                        </span>
                    </div>
                    <?php
                    $pending_interactions_list = array_filter($all_interactions, function($interaction) {
                        return $interaction['status'] == 'pending';
                    });
                    ?>
                    <?php if (count($pending_interactions_list) > 0): ?>
                    <div class="space-y-4">
                        <?php foreach(array_slice($pending_interactions_list, 0, 5) as $interaction): ?>
                        <div class="border border-yellow-200 rounded-lg p-4 bg-yellow-50">
                            <div class="flex justify-between items-start mb-2">
                                <div>
                                    <h4 class="font-semibold text-gray-800"><?php echo htmlspecialchars($interaction['client_name']); ?></h4>
                                    <p class="text-sm text-gray-600">by <?php echo $interaction['salesperson_name']; ?></p>
                                </div>
                                <span class="text-xs text-yellow-600 bg-yellow-100 px-2 py-1 rounded">Pending</span>
                            </div>
                            <p class="text-sm text-gray-700 mb-3 line-clamp-2"><?php echo $interaction['notes']; ?></p>
                            <div class="flex space-x-2">
                                <form method="POST" class="flex-1">
                                    <input type="hidden" name="interaction_id" value="<?php echo $interaction['id']; ?>">
                                    <button type="submit" name="approve_interaction" 
                                            class="w-full bg-green-600 text-white py-1 px-3 rounded text-sm hover:bg-green-700 transition duration-200">
                                        Approve
                                    </button>
                                </form>
                                <button onclick="showRejectionForm(<?php echo $interaction['id']; ?>)" 
                                        class="flex-1 bg-red-600 text-white py-1 px-3 rounded text-sm hover:bg-red-700 transition duration-200">
                                    Reject
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-8 text-gray-500">
                        <i class="fas fa-check-circle text-green-400 text-2xl mb-2"></i>
                        <div>No pending interactions</div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Pending Commissions -->
                <div class="bg-white rounded-xl shadow-lg p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-xl font-bold text-gray-800">Pending Commissions</h3>
                        <span class="bg-yellow-100 text-yellow-800 px-2 py-1 rounded-full text-sm font-medium">
                            <?php echo $pending_commissions; ?> pending
                        </span>
                    </div>
                    <?php
                    $pending_commissions_list = array_filter($commission_earnings, function($earning) {
                        return $earning['status'] == 'pending';
                    });
                    ?>
                    <?php if (count($pending_commissions_list) > 0): ?>
                    <div class="space-y-4">
                        <?php foreach(array_slice($pending_commissions_list, 0, 5) as $earning): ?>
                        <div class="border border-yellow-200 rounded-lg p-4 bg-yellow-50">
                            <div class="flex justify-between items-start mb-2">
                                <div>
                                    <h4 class="font-semibold text-gray-800"><?php echo htmlspecialchars($earning['client_name']); ?></h4>
                                    <p class="text-sm text-gray-600">by <?php echo $earning['salesperson_name']; ?></p>
                                </div>
                                <span class="text-lg font-bold text-green-600">$<?php echo number_format($earning['commission_amount'], 2); ?></span>
                            </div>
                            <div class="text-sm text-gray-600 mb-3">
                                Date: <?php echo date('M j, Y', strtotime($earning['commission_date'])); ?>
                            </div>
                            <div class="flex space-x-2">
                                <form method="POST" class="flex-1">
                                    <input type="hidden" name="commission_id" value="<?php echo $earning['id']; ?>">
                                    <button type="submit" name="approve_commission" 
                                            class="w-full bg-green-600 text-white py-1 px-3 rounded text-sm hover:bg-green-700 transition duration-200">
                                        Approve
                                    </button>
                                </form>
                                <button onclick="showCommissionRejectionForm(<?php echo $earning['id']; ?>)" 
                                        class="flex-1 bg-red-600 text-white py-1 px-3 rounded text-sm hover:bg-red-700 transition duration-200">
                                    Reject
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-8 text-gray-500">
                        <i class="fas fa-check-circle text-green-400 text-2xl mb-2"></i>
                        <div>No pending commissions</div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modals -->
<!-- Edit Targets Modal -->
<div id="editTargetsModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-xl bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">Edit Sales Targets</h3>
            <button onclick="closeModal('editTargetsModal')" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" id="targetsForm">
            <input type="hidden" name="user_id" id="target_user_id">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Daily Target</label>
                    <input type="number" name="daily_target" id="daily_target" 
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" min="1" required>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Monthly Target</label>
                    <input type="number" name="monthly_target" id="monthly_target" 
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" min="1" required>
                </div>
            </div>
            <div class="mt-6 flex space-x-3">
                <button type="button" onclick="closeModal('editTargetsModal')" 
                        class="flex-1 bg-gray-300 text-gray-700 py-2 px-4 rounded-lg hover:bg-gray-400 transition duration-200">
                    Cancel
                </button>
                <button type="submit" name="update_targets" 
                        class="flex-1 bg-blue-600 text-white py-2 px-4 rounded-lg hover:bg-blue-700 transition duration-200">
                    Update Targets
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Rejection Modal -->
<div id="rejectionModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-xl bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">Reject Interaction</h3>
            <button onclick="closeModal('rejectionModal')" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" id="rejectionForm">
            <input type="hidden" name="interaction_id" id="reject_interaction_id">
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Rejection Reason</label>
                <textarea name="rejection_reason" rows="3" 
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" 
                          placeholder="Please provide a reason for rejection..." required></textarea>
            </div>
            <div class="flex space-x-3">
                <button type="button" onclick="closeModal('rejectionModal')" 
                        class="flex-1 bg-gray-300 text-gray-700 py-2 px-4 rounded-lg hover:bg-gray-400 transition duration-200">
                    Cancel
                </button>
                <button type="submit" name="reject_interaction" 
                        class="flex-1 bg-red-600 text-white py-2 px-4 rounded-lg hover:bg-red-700 transition duration-200">
                    Reject
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Commission Rejection Modal -->
<div id="commissionRejectionModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-xl bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">Reject Commission</h3>
            <button onclick="closeModal('commissionRejectionModal')" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" id="commissionRejectionForm">
            <input type="hidden" name="commission_id" id="reject_commission_id">
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Rejection Notes</label>
                <textarea name="rejection_notes" rows="3" 
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" 
                          placeholder="Please provide a reason for rejecting this commission..." required></textarea>
            </div>
            <div class="flex space-x-3">
                <button type="button" onclick="closeModal('commissionRejectionModal')" 
                        class="flex-1 bg-gray-300 text-gray-700 py-2 px-4 rounded-lg hover:bg-gray-400 transition duration-200">
                    Cancel
                </button>
                <button type="submit" name="reject_commission" 
                        class="flex-1 bg-red-600 text-white py-2 px-4 rounded-lg hover:bg-red-700 transition duration-200">
                    Reject Commission
                </button>
            </div>
        </form>
    </div>
</div>

<!-- JavaScript for enhanced functionality -->
<script>
// Tab functionality
function showTab(tabName) {
    // Hide all tab contents
    document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.add('hidden');
    });
    
    // Remove active state from all tabs
    document.querySelectorAll('.tab-button').forEach(button => {
        button.classList.remove('border-blue-500', 'text-blue-600');
        button.classList.add('border-transparent', 'text-gray-500');
    });
    
    // Show selected tab content
    document.getElementById('tab-content-' + tabName).classList.remove('hidden');
    
    // Activate selected tab
    document.getElementById('tab-' + tabName).classList.remove('border-transparent', 'text-gray-500');
    document.getElementById('tab-' + tabName).classList.add('border-blue-500', 'text-blue-600');
}

// Modal functions
function editTargets(userId, dailyTarget, monthlyTarget) {
    document.getElementById('target_user_id').value = userId;
    document.getElementById('daily_target').value = dailyTarget;
    document.getElementById('monthly_target').value = monthlyTarget;
    document.getElementById('editTargetsModal').classList.remove('hidden');
}

function showRejectionForm(interactionId) {
    document.getElementById('reject_interaction_id').value = interactionId;
    document.getElementById('rejectionModal').classList.remove('hidden');
}

function showCommissionRejectionForm(commissionId) {
    document.getElementById('reject_commission_id').value = commissionId;
    document.getElementById('commissionRejectionModal').classList.remove('hidden');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.add('hidden');
}

// Close modals when clicking outside
document.addEventListener('click', function(event) {
    if (event.target.classList.contains('bg-gray-600')) {
        event.target.classList.add('hidden');
    }
});

// Quick action functions
function approveInteraction(id) {
    if (confirm('Are you sure you want to approve this interaction?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="interaction_id" value="${id}">
            <input type="hidden" name="approve_interaction" value="1">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function rejectInteraction(id) {
    showRejectionForm(id);
}

function approveCommission(id) {
    if (confirm('Are you sure you want to approve this commission?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="commission_id" value="${id}">
            <input type="hidden" name="approve_commission" value="1">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function rejectCommission(id) {
    showCommissionRejectionForm(id);
}

// Utility functions
function resetFilters() {
    window.location.href = 'admin.php';
}

function exportToCSV() {
    alert('Export feature would generate a CSV report.');
}

function printReport() {
    window.print();
}

function viewInteraction(id) {
    alert('View details for interaction ID: ' + id);
}

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    // Add any initialization code here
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

.line-clamp-2 {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

@media print {
    .stats-card, button, .bg-gradient-to-r, .tab-button {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    
    button, .flex.items-end, .text-right, .tab-button {
        display: none !important;
    }
    
    .tab-content {
        display: block !important;
    }
}
</style>

<?php include 'includes/footer.php'; ?>