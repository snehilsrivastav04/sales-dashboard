<?php
require_once 'includes/auth.php';
require_once 'includes/functions.php';

if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$user = $auth->getCurrentUser();
$today_stats = $functions->getTodayStats($user['id']);
$weekly_stats = $functions->getWeeklyStats($user['id']);
$today_attendance = $functions->getTodayAttendance($user['id']);
$recent_interactions = $functions->getUserInteractions($user['id']);

// Get lead targets and commission data
$targets_query = "SELECT * FROM lead_targets WHERE user_id = :user_id ORDER BY effective_date DESC LIMIT 1";
$stmt = $functions->conn->prepare($targets_query);
$stmt->execute([':user_id' => $user['id']]);
$lead_targets = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['daily_target' => 3, 'monthly_target' => 60];

$commission_query = "SELECT * FROM commission_rules ORDER BY effective_date DESC, id DESC LIMIT 1";
$stmt = $functions->conn->prepare($commission_query);
$stmt->execute();
$commission_rule = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['base_target' => 3, 'commission_per_extra' => 50.00];

// Calculate today's lead performance
$today_leads = $today_stats['visits'] + $today_stats['calls'];
$daily_target = $lead_targets['daily_target'];
$leads_remaining = max(0, $daily_target - $today_leads);
$extra_leads = max(0, $today_leads - $daily_target);
$target_completion = $daily_target > 0 ? min(100, round(($today_leads / $daily_target) * 100)) : 0;

// Calculate potential commission
$potential_commission = $extra_leads * $commission_rule['commission_per_extra'];

// Get approved interactions count for today
$approved_query = "SELECT COUNT(*) as approved_count FROM interactions 
                  WHERE user_id = :user_id AND DATE(created_at) = CURDATE() AND status = 'approved'";
$stmt = $functions->conn->prepare($approved_query);
$stmt->execute([':user_id' => $user['id']]);
$approved_today = $stmt->fetch(PDO::FETCH_ASSOC)['approved_count'];

// Get pending approvals count
$pending_query = "SELECT COUNT(*) as pending_count FROM interactions 
                 WHERE user_id = :user_id AND status = 'pending'";
$stmt = $functions->conn->prepare($pending_query);
$stmt->execute([':user_id' => $user['id']]);
$pending_approvals = $stmt->fetch(PDO::FETCH_ASSOC)['pending_count'];

// Get monthly performance
$monthly_query = "SELECT 
    COUNT(*) as total_leads,
    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_leads,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_leads
FROM interactions 
WHERE user_id = :user_id AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())";
$stmt = $functions->conn->prepare($monthly_query);
$stmt->execute([':user_id' => $user['id']]);
$monthly_performance = $stmt->fetch(PDO::FETCH_ASSOC);

// Calculate commission earnings
$commission_query = "SELECT SUM(commission_amount) as total_commission 
                    FROM commission_earnings 
                    WHERE user_id = :user_id AND status = 'approved' 
                    AND MONTH(commission_date) = MONTH(CURDATE())";
$stmt = $functions->conn->prepare($commission_query);
$stmt->execute([':user_id' => $user['id']]);
$monthly_commission = $stmt->fetch(PDO::FETCH_ASSOC)['total_commission'] ?? 0;

// Get upcoming follow-ups
$followups_query = "SELECT * FROM interactions 
                   WHERE user_id = :user_id AND follow_up_date >= CURDATE() 
                   ORDER BY follow_up_date ASC 
                   LIMIT 5";
$stmt = $functions->conn->prepare($followups_query);
$stmt->execute([':user_id' => $user['id']]);
$upcoming_followups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate productivity score
$productive_days = array_filter($weekly_stats, function($day) {
    return ($day['visits'] + $day['calls']) > 0;
});
$productivity_score = count($weekly_stats) > 0 ? round((count($productive_days) / count($weekly_stats)) * 100) : 0;

// Get detailed weekly data for calendar
$detailed_weekly_query = "SELECT 
    DATE(created_at) as date,
    SUM(CASE WHEN type = 'visit' THEN 1 ELSE 0 END) as visits,
    SUM(CASE WHEN type = 'call' THEN 1 ELSE 0 END) as calls,
    COUNT(*) as total
FROM interactions 
WHERE user_id = :user_id AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
GROUP BY DATE(created_at)
ORDER BY date ASC";

$stmt = $functions->conn->prepare($detailed_weekly_query);
$stmt->execute([':user_id' => $user['id']]);
$detailed_weekly = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Create a complete week array with all days
$week_days = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $day_name = date('D', strtotime($date));
    $day_number = date('j', strtotime($date));
    
    // Find data for this day
    $day_data = array_filter($detailed_weekly, function($item) use ($date) {
        return $item['date'] == $date;
    });
    
    if ($day_data) {
        $day_data = array_values($day_data)[0];
    } else {
        $day_data = ['visits' => 0, 'calls' => 0, 'total' => 0];
    }
    
    $week_days[] = [
        'date' => $date,
        'day_name' => $day_name,
        'day_number' => $day_number,
        'visits' => $day_data['visits'],
        'calls' => $day_data['calls'],
        'total' => $day_data['total'],
        'is_today' => $date == date('Y-m-d')
    ];
}

// Calculate weekly totals
$weekly_totals = [
    'visits' => array_sum(array_column($week_days, 'visits')),
    'calls' => array_sum(array_column($week_days, 'calls')),
    'total' => array_sum(array_column($week_days, 'total'))
];
?>

<?php include 'includes/header.php'; ?>

<style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&display=swap');
    
    body {
        font-family: 'Inter', sans-serif;
        background-color: #ffffff;
    }
    
    .fade-in {
        animation: fadeIn 0.6s ease-out;
    }
    
    @keyframes fadeIn {
        from {
            opacity: 0;
            transform: translateY(15px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    
    .stat-card {
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        border: 1px solid #e5e7eb;
    }
    
    .stat-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
        border-color: #1e3a8a;
    }
    
    .progress-bar {
        transition: width 0.8s cubic-bezier(0.4, 0, 0.2, 1);
    }
    
    .action-link {
        transition: all 0.3s ease;
        position: relative;
    }
    
    .action-link::after {
        content: '';
        position: absolute;
        width: 0;
        height: 1px;
        bottom: -2px;
        left: 0;
        background-color: #1e3a8a;
        transition: width 0.3s ease;
    }
    
    .action-link:hover::after {
        width: 100%;
    }
    
    .divider-line {
        height: 1px;
        background: linear-gradient(to right, transparent, #e5e7eb, transparent);
    }
    
    .interaction-card {
        transition: all 0.3s ease;
        border: 1px solid #f3f4f6;
    }
    
    .interaction-card:hover {
        border-color: #1e3a8a;
        background-color: #fafafa;
    }
    
    .calendar-day {
        transition: all 0.3s ease;
        border: 1px solid #f3f4f6;
    }
    
    .calendar-day:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    }
    
    .calendar-day.today {
        border-color: #1e3a8a;
        background-color: #f8fafc;
    }
    
    .activity-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        display: inline-block;
        margin: 0 1px;
    }
    
    .activity-bar {
        height: 4px;
        border-radius: 2px;
        transition: all 0.3s ease;
    }
</style>

<div class="min-h-screen bg-white px-6 py-12 md:px-12 lg:px-16 fade-in">
    <!-- Welcome Section -->
    <div class="max-w-7xl mx-auto mb-16">
        <?php
        $hour = date('H');
        if ($hour < 12) {
            $greeting = "Good Morning";
        } elseif ($hour < 17) {
            $greeting = "Good Afternoon";
        } else {
            $greeting = "Good Evening";
        }
        ?>
        <div class="flex items-end justify-between border-b border-gray-200 pb-8">
            <div>
                <h1 class="text-5xl font-light text-gray-900 tracking-tight mb-3">
                    <?php echo $greeting; ?>, <?php echo htmlspecialchars($user['name']); ?>
                </h1>
                <p class="text-gray-500 font-light text-lg">
                    Track your performance and reach your targets
                </p>
            </div>
            <div class="text-right">
                <div class="text-sm font-light text-gray-500 tracking-wide">
                    <?php echo date('l, F j, Y'); ?>
                </div>
                <div class="text-xs text-gray-400 font-light mt-1">
                    Daily Target: <?php echo $daily_target; ?> clients
                </div>
            </div>
        </div>
    </div>

    <!-- Main Stats Grid -->
    <div class="max-w-7xl mx-auto mb-20">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-8">
            <!-- Daily Lead Target -->
            <div class="stat-card bg-white rounded p-8">
                <div class="flex items-start justify-between mb-6">
                    <div class="text-xs font-light text-gray-500 tracking-widest uppercase">
                        Daily Target
                    </div>
                </div>
                <div class="space-y-4">
                    <div class="text-4xl font-light text-gray-900">
                        <?php echo $today_leads; ?><span class="text-2xl text-gray-400 font-light">/ <?php echo $daily_target; ?></span>
                    </div>
                    <div class="w-full bg-gray-100 h-1 rounded-full overflow-hidden">
                        <div class="progress-bar bg-blue-900 h-1 rounded-full" style="width: <?php echo $target_completion; ?>%"></div>
                    </div>
                    <div class="text-xs font-light text-gray-500">
                        <?php echo $target_completion; ?>% Complete
                    </div>
                </div>
            </div>
            
            <!-- Approved Leads -->
            <div class="stat-card bg-white rounded p-8 border-l-4 border-green-500">
                <div class="flex items-start justify-between mb-6">
                    <div class="text-xs font-light text-green-600 tracking-widest uppercase">
                        Approved
                    </div>
                </div>
                <div class="space-y-4">
                    <div class="text-4xl font-light text-green-600">
                        <?php echo $approved_today; ?>
                    </div>
                    <div class="text-xs font-light text-gray-500">
                        <?php if ($pending_approvals > 0): ?>
                            <span class="text-orange-500"><?php echo $pending_approvals; ?> pending approval</span>
                        <?php else: ?>
                            <span class="text-green-600">All leads processed</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Extra Leads -->
            <div class="stat-card bg-white rounded p-8 border-l-4 border-purple-500">
                <div class="flex items-start justify-between mb-6">
                    <div class="text-xs font-light text-purple-600 tracking-widest uppercase">
                        Extra Leads
                    </div>
                </div>
                <div class="space-y-4">
                    <div class="text-4xl font-light text-purple-600">
                        +<?php echo $extra_leads; ?>
                    </div>
                    <div class="text-xs font-light text-purple-500">
                        $<?php echo number_format($potential_commission, 2); ?> potential
                    </div>
                </div>
            </div>
            
            <!-- Monthly Commission -->
            <div class="stat-card bg-white rounded p-8 border-l-4 border-orange-500">
                <div class="flex items-start justify-between mb-6">
                    <div class="text-xs font-light text-orange-600 tracking-widest uppercase">
                        Commission
                    </div>
                </div>
                <div class="space-y-4">
                    <div class="text-4xl font-light text-orange-600">
                        $<?php echo number_format($monthly_commission, 2); ?>
                    </div>
                    <div class="text-xs font-light text-orange-500">
                        This month
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Weekly Activity Calendar & Progress Section -->
    <div class="max-w-7xl mx-auto mb-20">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-12">
            <!-- Progress Details -->
            <div class="lg:col-span-2 space-y-12">
                <div>
                    <h2 class="text-2xl font-light text-gray-900 tracking-tight mb-8">
                        Today's Progress
                    </h2>
                    
                    <div class="space-y-8">
                        <!-- Progress Bar -->
                        <div>
                            <div class="flex justify-between items-baseline mb-4">
                                <span class="text-sm font-light text-gray-600 tracking-wide">COMPLETION</span>
                                <span class="text-2xl font-light text-gray-900">
                                    <?php echo $today_leads; ?> <span class="text-base text-gray-400">/ <?php echo $daily_target; ?></span>
                                </span>
                            </div>
                            <div class="w-full bg-gray-100 h-2 rounded-full overflow-hidden">
                                <div class="progress-bar <?php echo $today_leads >= $daily_target ? 'bg-blue-900' : 'bg-blue-900'; ?> h-2 rounded-full" 
                                     style="width: <?php echo $target_completion; ?>%">
                                </div>
                            </div>
                        </div>

                        <!-- Breakdown Grid -->
                        <div class="grid grid-cols-3 gap-6 pt-4">
                            <div class="text-center p-6 border border-gray-200 rounded">
                                <div class="text-3xl font-light text-gray-900 mb-2"><?php echo $daily_target; ?></div>
                                <div class="text-xs font-light text-gray-500 tracking-wide uppercase">Base Target</div>
                            </div>
                            
                            <div class="text-center p-6 border border-gray-200 rounded">
                                <div class="text-3xl font-light text-gray-900 mb-2">+<?php echo $extra_leads; ?></div>
                                <div class="text-xs font-light text-gray-500 tracking-wide uppercase">Extra Leads</div>
                            </div>
                            
                            <div class="text-center p-6 border border-gray-200 rounded">
                                <div class="text-3xl font-light text-gray-900 mb-2">$<?php echo number_format($potential_commission, 2); ?></div>
                                <div class="text-xs font-light text-gray-500 tracking-wide uppercase">Potential</div>
                            </div>
                        </div>

                        <!-- Action Links -->
                        <div class="divider-line my-8"></div>
                        
                        <div class="grid grid-cols-2 gap-6">
                            <a href="interactions.php" class="action-link text-center py-4 px-6 border border-gray-900 text-gray-900 rounded font-light hover:bg-gray-900 hover:text-white transition-all duration-300">
                                Add New Lead
                            </a>
                            <a href="commission.php" class="action-link text-center py-4 px-6 border border-gray-200 text-gray-700 rounded font-light hover:border-gray-900 hover:text-gray-900 transition-all duration-300">
                                View Commission
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Weekly Activity Calendar -->
            <div class="space-y-8">
                <div>
                    <div class="flex justify-between items-baseline mb-6">
                        <h2 class="text-2xl font-light text-gray-900 tracking-tight">
                            Weekly Activity
                        </h2>
                        <span class="text-xs font-light text-gray-500">
                            <?php echo date('M j', strtotime($week_days[0]['date'])); ?> - <?php echo date('M j', strtotime(end($week_days)['date'])); ?>
                        </span>
                    </div>
                    
                    <!-- Weekly Summary -->
                    <div class="grid grid-cols-3 gap-4 mb-6">
                        <div class="text-center p-4 border border-gray-200 rounded">
                            <div class="text-2xl font-light text-blue-900 mb-1"><?php echo $weekly_totals['visits']; ?></div>
                            <div class="text-xs font-light text-gray-500">Visits</div>
                        </div>
                        <div class="text-center p-4 border border-gray-200 rounded">
                            <div class="text-2xl font-light text-green-600 mb-1"><?php echo $weekly_totals['calls']; ?></div>
                            <div class="text-xs font-light text-gray-500">Calls</div>
                        </div>
                        <div class="text-center p-4 border border-gray-200 rounded">
                            <div class="text-2xl font-light text-gray-900 mb-1"><?php echo $weekly_totals['total']; ?></div>
                            <div class="text-xs font-light text-gray-500">Total</div>
                        </div>
                    </div>

                    <!-- Calendar Grid -->
                    <div class="grid grid-cols-7 gap-2">
                        <?php foreach($week_days as $day): ?>
                        <div class="calendar-day text-center p-3 rounded <?php echo $day['is_today'] ? 'today' : ''; ?>">
                            <!-- Day Header -->
                            <div class="mb-2">
                                <div class="text-xs font-light text-gray-500 mb-1"><?php echo $day['day_name']; ?></div>
                                <div class="text-sm font-light <?php echo $day['is_today'] ? 'text-blue-900' : 'text-gray-900'; ?>">
                                    <?php echo $day['day_number']; ?>
                                </div>
                            </div>
                            
                            <!-- Activity Bars -->
                            <div class="space-y-1 mb-2">
                                <?php if ($day['visits'] > 0): ?>
                                <div class="activity-bar bg-blue-900" style="width: <?php echo min($day['visits'] * 20, 100); ?>%"></div>
                                <?php endif; ?>
                                <?php if ($day['calls'] > 0): ?>
                                <div class="activity-bar bg-green-600" style="width: <?php echo min($day['calls'] * 20, 100); ?>%"></div>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Activity Dots -->
                            <div class="flex justify-center space-x-1 mb-2">
                                <?php for($i = 0; $i < min($day['visits'], 3); $i++): ?>
                                <span class="activity-dot bg-blue-900"></span>
                                <?php endfor; ?>
                                <?php for($i = 0; $i < min($day['calls'], 3); $i++): ?>
                                <span class="activity-dot bg-green-600"></span>
                                <?php endfor; ?>
                                <?php if ($day['visits'] > 3 || $day['calls'] > 3): ?>
                                <span class="activity-dot bg-gray-400"></span>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Numbers -->
                            <div class="text-xs font-light text-gray-600 space-y-1">
                                <?php if ($day['visits'] > 0): ?>
                                <div class="flex items-center justify-center">
                                    <span class="w-2 h-2 bg-blue-900 rounded-full mr-1"></span>
                                    <?php echo $day['visits']; ?>
                                </div>
                                <?php endif; ?>
                                <?php if ($day['calls'] > 0): ?>
                                <div class="flex items-center justify-center">
                                    <span class="w-2 h-2 bg-green-600 rounded-full mr-1"></span>
                                    <?php echo $day['calls']; ?>
                                </div>
                                <?php endif; ?>
                                <?php if ($day['visits'] == 0 && $day['calls'] == 0): ?>
                                <div class="text-gray-400">-</div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Legend -->
                    <div class="flex justify-center space-x-6 mt-4 pt-4 border-t border-gray-200">
                        <div class="flex items-center space-x-2">
                            <span class="w-3 h-3 bg-blue-900 rounded-full"></span>
                            <span class="text-xs font-light text-gray-600">Visits</span>
                        </div>
                        <div class="flex items-center space-x-2">
                            <span class="w-3 h-3 bg-green-600 rounded-full"></span>
                            <span class="text-xs font-light text-gray-600">Calls</span>
                        </div>
                    </div>
                </div>

                <!-- Commission Rules -->
                <div class="border-t pt-8">
                    <h3 class="text-lg font-light text-gray-900 tracking-tight mb-4">
                        Commission Rules
                    </h3>
                    
                    <div class="space-y-4 text-sm">
                        <div class="flex justify-between pb-3 border-b border-gray-100">
                            <span class="font-light text-gray-600">Base Target</span>
                            <span class="font-light text-gray-900"><?php echo $commission_rule['base_target']; ?> clients/day</span>
                        </div>
                        <div class="flex justify-between pb-3 border-b border-gray-100">
                            <span class="font-light text-gray-600">Commission Rate</span>
                            <span class="font-light text-gray-900">$<?php echo number_format($commission_rule['commission_per_extra'], 2); ?>/client</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="font-light text-gray-600">Monthly Target</span>
                            <span class="font-light text-gray-900"><?php echo $lead_targets['monthly_target']; ?> clients</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Leads Section -->
    <div class="max-w-7xl mx-auto mb-20">
        <div class="flex justify-between items-baseline mb-8 pb-6 border-b border-gray-200">
            <h2 class="text-2xl font-light text-gray-900 tracking-tight">
                Recent Leads
            </h2>
            <span class="text-sm font-light text-gray-500">Today's interactions</span>
        </div>
        
        <?php 
        $today_interactions = array_filter($recent_interactions, function($interaction) {
            return date('Y-m-d') == date('Y-m-d', strtotime($interaction['created_at']));
        });
        ?>
        
        <?php if (count($today_interactions) > 0): ?>
        <div class="space-y-4">
            <?php 
            $today_interactions = array_slice($today_interactions, 0, 6);
            foreach($today_interactions as $interaction): 
            $status_color = [
                'approved' => 'bg-green-100 text-green-700',
                'pending' => 'bg-orange-100 text-orange-700', 
                'rejected' => 'bg-red-100 text-red-700'
            ][$interaction['status']] ?? 'bg-gray-100 text-gray-600';
            ?>
            <div class="interaction-card flex items-center justify-between p-6 rounded">
                <div class="flex items-center space-x-6 flex-1">
                    <div class="w-12 h-12 rounded flex items-center justify-center border border-gray-200 text-gray-600 font-light">
                        <?php echo strtoupper(substr($interaction['type'], 0, 1)); ?>
                    </div>
                    <div class="flex-1">
                        <div class="flex items-baseline space-x-4 mb-2">
                            <h4 class="font-light text-gray-900 text-lg"><?php echo htmlspecialchars($interaction['client_name']); ?></h4>
                            <span class="text-xs font-light px-3 py-1 rounded-full <?php echo $status_color; ?>">
                                <?php echo ucfirst($interaction['status']); ?>
                            </span>
                        </div>
                        <p class="text-sm font-light text-gray-500 line-clamp-1">
                            <?php echo htmlspecialchars($interaction['notes']); ?>
                        </p>
                    </div>
                </div>
                <div class="text-right ml-6">
                    <div class="text-xs font-light text-gray-500">
                        <?php echo date('g:i A', strtotime($interaction['created_at'])); ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        
        <div class="mt-12 text-center">
            <a href="interactions.php" class="action-link inline-block text-gray-700 hover:text-gray-900 font-light">
                View All Leads →
            </a>
        </div>
        
        <?php else: ?>
        <div class="text-center py-20">
            <div class="w-16 h-16 border border-gray-200 rounded-full flex items-center justify-center mx-auto mb-6">
                <span class="text-2xl text-gray-300 font-light">+</span>
            </div>
            <h4 class="text-lg font-light text-gray-900 mb-2">No leads today</h4>
            <p class="text-gray-500 font-light mb-8">Start adding leads to reach your daily target</p>
            <a href="interactions.php" class="inline-block py-3 px-8 border border-gray-900 text-gray-900 rounded font-light hover:bg-gray-900 hover:text-white transition-all duration-300">
                Add Your First Lead
            </a>
        </div>
        <?php endif; ?>
    </div>

    <!-- Target Message -->
    <?php if ($leads_remaining > 0 || $extra_leads > 0): ?>
    <div class="max-w-7xl mx-auto">
        <div class="border-l-4 <?php echo $leads_remaining > 0 ? 'border-blue-500 bg-blue-50' : 'border-green-500 bg-green-50'; ?> rounded p-8">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-xl font-light <?php echo $leads_remaining > 0 ? 'text-blue-900' : 'text-green-900'; ?> mb-2">
                        <?php if ($leads_remaining > 0): ?>
                            You need <?php echo $leads_remaining; ?> more client<?php echo $leads_remaining > 1 ? 's' : ''; ?> to reach your daily target
                        <?php else: ?>
                            Excellent work! You've exceeded your target by <?php echo $extra_leads; ?> client<?php echo $extra_leads > 1 ? 's' : ''; ?>
                        <?php endif; ?>
                    </h3>
                    <p class="<?php echo $leads_remaining > 0 ? 'text-blue-700' : 'text-green-700'; ?> font-light">
                        <?php if ($extra_leads > 0): ?>
                            Potential commission: <span class="font-medium">$<?php echo number_format($potential_commission, 2); ?></span>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="text-right">
                    <div class="text-4xl font-light <?php echo $leads_remaining > 0 ? 'text-blue-900' : 'text-green-900'; ?>"><?php echo $today_leads; ?></div>
                    <div class="text-xs font-light <?php echo $leads_remaining > 0 ? 'text-blue-600' : 'text-green-600'; ?> tracking-wide uppercase">Leads Today</div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Smooth reveal for cards
    const cards = document.querySelectorAll('.stat-card, .interaction-card, .calendar-day');
    cards.forEach((card, index) => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        setTimeout(() => {
            card.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
            card.style.opacity = '1';
            card.style.transform = 'translateY(0)';
        }, index * 50);
    });

    // Animate progress bars
    const progressBars = document.querySelectorAll('.progress-bar');
    progressBars.forEach(bar => {
        const width = bar.style.width;
        bar.style.width = '0';
        setTimeout(() => {
            bar.style.transition = 'width 1s ease-in-out';
            bar.style.width = width;
        }, 500);
    });

    // Animate activity bars in calendar
    const activityBars = document.querySelectorAll('.activity-bar');
    activityBars.forEach(bar => {
        const width = bar.style.width;
        bar.style.width = '0';
        setTimeout(() => {
            bar.style.transition = 'width 0.8s ease-in-out';
            bar.style.width = width;
        }, 800);
    });
});
</script>

<style>
.line-clamp-1 {
    display: -webkit-box;
    -webkit-line-clamp: 1;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
</style>

<?php include 'includes/footer.php'; ?>