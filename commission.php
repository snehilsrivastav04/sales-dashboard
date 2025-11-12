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

// Get commission rules
$commission_query = "SELECT * FROM commission_rules ORDER BY effective_date DESC, id DESC LIMIT 1";
$stmt = $functions->conn->prepare($commission_query);
$stmt->execute();
$commission_rule = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['base_target' => 3, 'commission_per_extra' => 50.00];

// Get user's lead targets
$targets_query = "SELECT * FROM lead_targets WHERE user_id = :user_id ORDER BY effective_date DESC LIMIT 1";
$stmt = $functions->conn->prepare($targets_query);
$stmt->execute([':user_id' => $user['id']]);
$lead_targets = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['daily_target' => 3, 'monthly_target' => 60];

// Handle date filters
$filter_month = $_GET['month'] ?? date('Y-m');
$filter_year = $_GET['year'] ?? date('Y');
$filter_status = $_GET['status'] ?? '';

// Calculate date range for queries
// Support two possible month formats: 'MM' (e.g. '11') or 'YYYY-MM' (e.g. '2025-11')
if (strpos($filter_month, '-') !== false) {
    // filter_month already contains year and month
    $start_date = $filter_month . '-01';
} else {
    $start_date = $filter_year . '-' . $filter_month . '-01';
}
$end_date = date('Y-m-t', strtotime($start_date));

// If the selected month is in the future, default to current month (helps when user accidentally selects next month)
$firstOfSelected = strtotime($start_date);
$firstOfThisMonth = strtotime(date('Y-m-01'));
if ($firstOfSelected > $firstOfThisMonth) {
    $start_date = date('Y-m-01');
    $end_date = date('Y-m-t');
    // also reset the filter vars so the UI reflects the change
    $filter_month = date('Y-m');
    $filter_year = date('Y');
}

// Build where conditions for commission queries
$where_conditions = ["ce.user_id = :user_id"];
$params = [':user_id' => $user['id']];

if ($filter_status) {
    $where_conditions[] = "ce.status = :status";
    $params[':status'] = $filter_status;
}

$where_sql = 'WHERE ' . implode(' AND ', $where_conditions);

// Get commission earnings with filters
$commission_query = "SELECT 
    ce.*,
    i.client_name,
    i.type as interaction_type,
    i.created_at as interaction_date,
    u.name as approved_by_name
FROM commission_earnings ce
LEFT JOIN interactions i ON ce.interaction_id = i.id
LEFT JOIN users u ON ce.approved_by = u.id
$where_sql
AND DATE(ce.commission_date) BETWEEN :start_date AND :end_date
ORDER BY ce.commission_date DESC, ce.created_at DESC";

$params[':start_date'] = $start_date;
$params[':end_date'] = $end_date;

$stmt = $functions->conn->prepare($commission_query);
$stmt->execute($params);
$commission_earnings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// (debugging removed) counts/sum were used temporarily to diagnose date range issues

// Calculate commission statistics
$total_commission = 0;
$approved_commission = 0;
$pending_commission = 0;
$commission_by_status = ['approved' => 0, 'pending' => 0, 'rejected' => 0];

foreach ($commission_earnings as $earning) {
    $amount = isset($earning['commission_amount']) ? (float)$earning['commission_amount'] : 0.0;
    $status = $earning['status'] ?? 'pending';

    $total_commission += $amount;
    if (!isset($commission_by_status[$status])) {
        $commission_by_status[$status] = 0;
    }
    $commission_by_status[$status] += $amount;

    if ($status == 'approved') {
        $approved_commission += $amount;
    } elseif ($status == 'pending') {
        $pending_commission += $amount;
    }
}

// Get monthly performance for commission calculation
$monthly_query = "SELECT 
    DATE(created_at) as date,
    COUNT(*) as total_leads,
    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_leads
FROM interactions 
WHERE user_id = :user_id 
AND DATE(created_at) BETWEEN :start_date AND :end_date
GROUP BY DATE(created_at)
ORDER BY date DESC";

$stmt = $functions->conn->prepare($monthly_query);
$stmt->execute([
    ':user_id' => $user['id'],
    ':start_date' => $start_date,
    ':end_date' => $end_date
]);
$daily_performance = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate potential commissions for each day
$potential_commissions = [];
foreach ($daily_performance as $day) {
    $extra_leads = max(0, $day['approved_leads'] - $lead_targets['daily_target']);
    $potential_commissions[$day['date']] = [
        'total_leads' => $day['total_leads'],
        'approved_leads' => $day['approved_leads'],
        'extra_leads' => $extra_leads,
        'potential_commission' => $extra_leads * $commission_rule['commission_per_extra']
    ];
}

// Get years and months for filters
$years_query = "SELECT DISTINCT YEAR(commission_date) as year 
               FROM commission_earnings 
               WHERE user_id = :user_id 
               ORDER BY year DESC";
$stmt = $functions->conn->prepare($years_query);
$stmt->execute([':user_id' => $user['id']]);
$available_years = $stmt->fetchAll(PDO::FETCH_COLUMN);

if (empty($available_years)) {
    $available_years = [date('Y')];
}
?>

<?php include 'includes/header.php'; ?>

<style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
    
    * {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    }
    
    body {
        background: #fafbfc;
        color: #1a2332;
    }
    
    .page-container {
        max-width: 1400px;
        margin: 0 auto;
        padding: 3rem 2rem;
    }
    
    .page-header {
        margin-bottom: 3rem;
        animation: fadeInDown 0.6s ease-out;
    }
    
    .page-title {
        font-size: 2.5rem;
        font-weight: 300;
        letter-spacing: -0.02em;
        color: #0f172a;
        margin-bottom: 0.5rem;
    }
    
    .page-subtitle {
        font-size: 1rem;
        font-weight: 400;
        color: #64748b;
        letter-spacing: 0.01em;
    }
    
    .header-meta {
        margin-top: 1rem;
        display: flex;
        gap: 2rem;
        font-size: 0.875rem;
        color: #64748b;
    }
    
    .header-meta-item {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    
    .header-meta-label {
        font-weight: 500;
    }
    
    .header-meta-value {
        color: #1e40af;
        font-weight: 600;
    }
    
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 1.5rem;
        margin-bottom: 3rem;
        animation: fadeInUp 0.6s ease-out 0.1s both;
    }
    
    .stat-card {
        background: white;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 2rem;
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
    }
    
    .stat-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: linear-gradient(90deg, currentColor, transparent);
        opacity: 0;
        transition: opacity 0.3s;
    }
    
    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        border-color: #cbd5e1;
    }
    
    .stat-card:hover::before {
        opacity: 1;
    }
    
    .stat-card-blue { color: #1e40af; }
    .stat-card-green { color: #059669; }
    .stat-card-yellow { color: #d97706; }
    .stat-card-purple { color: #7c3aed; }
    
    .stat-card-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
    }
    
    .stat-label {
        font-size: 0.875rem;
        font-weight: 500;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        margin-bottom: 0.75rem;
    }
    
    .stat-value {
        font-size: 2.5rem;
        font-weight: 300;
        color: #0f172a;
        letter-spacing: -0.02em;
        margin-bottom: 0.5rem;
    }
    
    .stat-description {
        font-size: 0.8125rem;
        color: #94a3b8;
    }
    
    .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        background: #f8fafc;
        color: currentColor;
        opacity: 0.6;
    }
    
    .section-card {
        background: white;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        margin-bottom: 2rem;
        animation: fadeInUp 0.6s ease-out 0.2s both;
    }
    
    .section-header {
        padding: 1.5rem 2rem;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    
    .section-title {
        font-size: 1.125rem;
        font-weight: 600;
        color: #0f172a;
    }
    
    .section-body {
        padding: 2rem;
    }
    
    .btn {
        padding: 0.75rem 1.5rem;
        border-radius: 8px;
        font-weight: 500;
        font-size: 0.9375rem;
        letter-spacing: 0.01em;
        transition: all 0.2s ease;
        border: none;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
    }
    
    .btn-primary {
        background: #1e40af;
        color: white;
    }
    
    .btn-primary:hover {
        background: #1e3a8a;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(30, 64, 175, 0.2);
    }
    
    .btn-secondary {
        background: white;
        color: #1e40af;
        border: 1px solid #e2e8f0;
    }
    
    .btn-secondary:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
    }
    
    .filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1.5rem;
    }
    
    .form-group label {
        display: block;
        font-size: 0.875rem;
        font-weight: 500;
        color: #475569;
        margin-bottom: 0.5rem;
        letter-spacing: 0.01em;
    }
    
    .form-control {
        width: 100%;
        padding: 0.75rem 1rem;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        font-size: 0.9375rem;
        color: #1a2332;
        transition: all 0.2s;
        background: white;
    }
    
    .form-control:focus {
        outline: none;
        border-color: #1e40af;
        box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.08);
    }
    
    .grid-layout {
        display: grid;
        gap: 2rem;
        margin-bottom: 2rem;
    }
    
    .grid-2 {
        grid-template-columns: 400px 1fr;
    }
    
    .info-card {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
    }
    
    .info-card-title {
        font-size: 0.875rem;
        font-weight: 600;
        color: #0f172a;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    
    .info-row {
        display: flex;
        justify-content: space-between;
        padding: 0.75rem 0;
        border-bottom: 1px solid #e2e8f0;
        font-size: 0.875rem;
    }
    
    .info-row:last-child {
        border-bottom: none;
    }
    
    .info-label {
        color: #64748b;
    }
    
    .info-value {
        font-weight: 600;
        color: #0f172a;
    }
    
    .table-container {
        overflow-x: auto;
    }
    
    table {
        width: 100%;
        border-collapse: collapse;
    }
    
    thead {
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }
    
    th {
        padding: 1rem;
        text-align: left;
        font-size: 0.75rem;
        font-weight: 600;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }
    
    tbody tr {
        border-bottom: 1px solid #f1f5f9;
        transition: background 0.15s;
    }
    
    tbody tr:hover {
        background: #f8fafc;
    }
    
    td {
        padding: 1rem;
        font-size: 0.9375rem;
        color: #475569;
    }
    
    .table-date-main {
        font-weight: 500;
        color: #0f172a;
        margin-bottom: 0.125rem;
    }
    
    .table-date-sub {
        font-size: 0.8125rem;
        color: #94a3b8;
    }
    
    .badge {
        display: inline-flex;
        align-items: center;
        gap: 0.375rem;
        padding: 0.375rem 0.75rem;
        border-radius: 6px;
        font-size: 0.8125rem;
        font-weight: 500;
    }
    
    .badge-visit { background: #dbeafe; color: #1e40af; }
    .badge-call { background: #d1fae5; color: #047857; }
    .badge-approved { background: #d1fae5; color: #047857; }
    .badge-pending { background: #fef3c7; color: #b45309; }
    .badge-rejected { background: #fee2e2; color: #b91c1c; }
    .badge-success { background: #d1fae5; color: #047857; }
    .badge-warning { background: #fef3c7; color: #b45309; }
    
    .amount {
        font-weight: 600;
        color: #059669;
    }
    
    .summary-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1.5rem;
        margin-top: 2rem;
        padding: 1.5rem;
        background: #f8fafc;
        border-radius: 8px;
    }
    
    .summary-item {
        text-align: center;
    }
    
    .summary-value {
        font-size: 1.5rem;
        font-weight: 600;
        margin-bottom: 0.25rem;
    }
    
    .summary-label {
        font-size: 0.875rem;
        color: #64748b;
    }
    
    .empty-state {
        text-align: center;
        padding: 4rem 2rem;
    }
    
    .empty-icon {
        width: 80px;
        height: 80px;
        background: #f8fafc;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 2rem;
    }
    
    .empty-icon i {
        font-size: 2rem;
        color: #cbd5e1;
    }
    
    .empty-title {
        font-size: 1.125rem;
        font-weight: 600;
        color: #0f172a;
        margin-bottom: 0.5rem;
    }
    
    .empty-description {
        color: #64748b;
        line-height: 1.6;
        max-width: 500px;
        margin: 0 auto 1.5rem;
    }
    
    .empty-info {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        max-width: 400px;
        margin: 0 auto;
    }
    
    .empty-info-item {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        font-size: 0.875rem;
        color: #64748b;
    }
    
    .weekend-row {
        background: #fafbfc;
    }
    
    @keyframes fadeInDown {
        from {
            opacity: 0;
            transform: translateY(-20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    
    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    
    @media (max-width: 1024px) {
        .grid-2 {
            grid-template-columns: 1fr;
        }
    }
    
    @media (max-width: 768px) {
        .page-container {
            padding: 2rem 1rem;
        }
        
        .page-title {
            font-size: 2rem;
        }
        
        .section-body {
            padding: 1.5rem;
        }
        
        .header-meta {
            flex-direction: column;
            gap: 0.5rem;
        }
    }
    
    @media print {
        .btn, .filter-grid, .section-header .btn {
            display: none !important;
        }
        
        .stat-card {
            break-inside: avoid;
        }
    }
</style>

<div class="page-container">
    <!-- Header Section -->
    <div class="page-header">
        <h1 class="page-title">Commission Tracking</h1>
        <p class="page-subtitle">Track your earnings and commission performance</p>
        <div class="header-meta">
            <div class="header-meta-item">
                <span class="header-meta-label">Base Target:</span>
                <span class="header-meta-value"><?php echo $lead_targets['daily_target']; ?> clients/day</span>
            </div>
            <div class="header-meta-item">
                <span class="header-meta-label">Commission Rate:</span>
                <span class="header-meta-value">₹<?php echo number_format($commission_rule['commission_per_extra'], 2); ?>/extra client</span>
            </div>
        </div>
    </div>

    <!-- Temporary debug panel removed: date-range/counts verified -->

    <!-- Commission Overview Cards -->
    <div class="stats-grid">
        <div class="stat-card stat-card-blue">
            <div class="stat-card-header">
                <div>
                    <div class="stat-label">Total Commission</div>
                    <div class="stat-value">₹<?php echo number_format($total_commission, 2); ?></div>
                    <div class="stat-description">All time earnings</div>
                </div>
                <div class="stat-icon">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
            </div>
        </div>

        <div class="stat-card stat-card-green">
            <div class="stat-card-header">
                <div>
                    <div class="stat-label">Approved</div>
                    <div class="stat-value">₹<?php echo number_format($approved_commission, 2); ?></div>
                    <div class="stat-description">Ready for payout</div>
                </div>
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
            </div>
        </div>

        <div class="stat-card stat-card-yellow">
            <div class="stat-card-header">
                <div>
                    <div class="stat-label">Pending</div>
                    <div class="stat-value">₹<?php echo number_format($pending_commission, 2); ?></div>
                    <div class="stat-description">Awaiting approval</div>
                </div>
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
            </div>
        </div>

        <div class="stat-card stat-card-purple">
            <div class="stat-card-header">
                <div>
                    <div class="stat-label">This Month</div>
                    <div class="stat-value">₹<?php echo number_format(array_sum(array_column($potential_commissions, 'potential_commission')), 2); ?></div>
                    <div class="stat-description">Potential earnings</div>
                </div>
                <div class="stat-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters Section -->
    <div class="section-card">
        <div class="section-header">
            <h3 class="section-title">Commission History</h3>
            <a href="reports.php" class="btn btn-primary">
                <i class="fas fa-download"></i>Export Report
            </a>
        </div>
        <div class="section-body">
            <form method="GET" class="filter-grid">
                <div class="form-group">
                    <label for="month">Month</label>
                    <select id="month" name="month" class="form-control">
                        <?php
                        $months = [
                            '01' => 'January', '02' => 'February', '03' => 'March', '04' => 'April',
                            '05' => 'May', '06' => 'June', '07' => 'July', '08' => 'August',
                            '09' => 'September', '10' => 'October', '11' => 'November', '12' => 'December'
                        ];
                        foreach ($months as $num => $name): 
                            $selected = ($filter_year . '-' . $num) == $filter_month ? 'selected' : '';
                        ?>
                        <option value="<?php echo $filter_year . '-' . $num; ?>" <?php echo $selected; ?>>
                            <?php echo $name . ' ' . $filter_year; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="year">Year</label>
                    <select id="year" name="year" class="form-control">
                        <?php for ($y = date('Y'); $y >= 2020; $y--): ?>
                        <option value="<?php echo $y; ?>" <?php echo $filter_year == $y ? 'selected' : ''; ?>>
                            <?php echo $y; ?>
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="">All Status</option>
                        <option value="approved" <?php echo $filter_status == 'approved' ? 'selected' : ''; ?>>Approved</option>
                        <option value="pending" <?php echo $filter_status == 'pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="rejected" <?php echo $filter_status == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                    </select>
                </div>

                <div class="form-group">
                    <label style="opacity: 0;">Apply</label>
                    <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center;">
                        Apply Filters
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="grid-layout grid-2">
        <!-- Commission Rules Sidebar -->
        <div>
            <div class="section-card">
                <div class="section-header">
                    <h3 class="section-title">Commission Rules</h3>
                </div>
                <div class="section-body">
                    <div class="info-card" style="background: #eff6ff; border-color: #bfdbfe;">
                        <div class="info-card-title" style="color: #1e40af;">
                            <i class="fas fa-bullseye"></i>
                            Target Requirements
                        </div>
                        <div class="info-row">
                            <span class="info-label">Daily Base Target:</span>
                            <span class="info-value" style="color: #1e40af;"><?php echo $lead_targets['daily_target']; ?> clients</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Monthly Target:</span>
                            <span class="info-value" style="color: #1e40af;"><?php echo $lead_targets['monthly_target']; ?> clients</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Commission Starts After:</span>
                            <span class="info-value" style="color: #1e40af;">Base target achieved</span>
                        </div>
                    </div>

                    <div class="info-card" style="background: #f0fdf4; border-color: #bbf7d0;">
                        <div class="info-card-title" style="color: #059669;">
                            <i class="fas fa-coins"></i>
                            Earnings Structure
                        </div>
                        <div class="info-row">
                            <span class="info-label">Commission Rate:</span>
                            <span class="info-value" style="color: #059669;">₹<?php echo number_format($commission_rule['commission_per_extra'], 2); ?>/client</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Payment Cycle:</span>
                            <span class="info-value" style="color: #059669;">Monthly</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Approval Required:</span>
                            <span class="info-value" style="color: #059669;">Yes</span>
                        </div>
                    </div>

                    <div class="info-card">
                        <div class="info-card-title">
                            Performance Summary
                        </div>
                        <div class="info-row">
                            <span class="info-label">Total Commission Days:</span>
                            <span class="info-value"><?php echo count($potential_commissions); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Extra Leads This Month:</span>
                            <span class="info-value" style="color: #059669;"><?php echo array_sum(array_column($potential_commissions, 'extra_leads')); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Approval Rate:</span>
                            <span class="info-value" style="color: #1e40af;">
                                <?php 
                                $total_entries = count($commission_earnings);
                                $approved_entries = count(array_filter($commission_earnings, function($e) { return $e['status'] == 'approved'; }));
                                echo $total_entries > 0 ? round(($approved_entries / $total_entries) * 100) : 0;
                                ?>%
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Commission Earnings Table -->
        <div>
            <div class="section-card">
                <div class="section-header" style="background: #f8fafc;">
                    <h3 class="section-title">Commission Earnings</h3>
                </div>
                <div class="section-body">
                    <?php if (count($commission_earnings) > 0): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Client</th>
                                    <th>Type</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Approved By</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($commission_earnings as $earning): 
                                    $status_colors = [
                                        'approved' => 'badge-approved',
                                        'pending' => 'badge-pending',
                                        'rejected' => 'badge-rejected'
                                    ];
                                ?>
                                <tr>
                                    <td>
                                        <div class="table-date-main"><?php echo date('M j, Y', strtotime($earning['commission_date'])); ?></div>
                                        <div class="table-date-sub"><?php echo date('D', strtotime($earning['commission_date'])); ?></div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 500; color: #0f172a;"><?php echo htmlspecialchars($earning['client_name']); ?></div>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo $earning['interaction_type'] == 'visit' ? 'badge-visit' : 'badge-call'; ?>">
                                            <?php echo ucfirst($earning['interaction_type']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="amount">₹<?php echo number_format($earning['commission_amount'], 2); ?></div>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo $status_colors[$earning['status']]; ?>">
                                            <i class="fas fa-<?php echo $earning['status'] == 'approved' ? 'check' : ($earning['status'] == 'pending' ? 'clock' : 'times'); ?>"></i>
                                            <?php echo ucfirst($earning['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo $earning['approved_by_name'] ?: '—'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Summary -->
                    <div class="summary-grid">
                        <div class="summary-item">
                            <div class="summary-value" style="color: #059669;">₹<?php echo number_format($approved_commission, 2); ?></div>
                            <div class="summary-label">Approved</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-value" style="color: #d97706;">₹<?php echo number_format($pending_commission, 2); ?></div>
                            <div class="summary-label">Pending</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-value" style="color: #0f172a;">₹<?php echo number_format($total_commission, 2); ?></div>
                            <div class="summary-label">Total</div>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-icon">
                            <i class="fas fa-coins"></i>
                        </div>
                        <h4 class="empty-title">No commission records found</h4>
                        <p class="empty-description">Commission earnings will appear here once you exceed your daily targets</p>
                        <div class="empty-info">
                            <div class="empty-info-item">
                                <i class="fas fa-info-circle" style="color: #1e40af;"></i>
                                Daily target: <?php echo $lead_targets['daily_target']; ?> clients
                            </div>
                            <div class="empty-info-item">
                                <i class="fas fa-coins" style="color: #059669;"></i>
                                Commission rate: ₹<?php echo number_format($commission_rule['commission_per_extra'], 2); ?> per extra client
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Daily Performance Table -->
    <div class="section-card">
        <div class="section-header">
            <h3 class="section-title">Daily Performance & Potential Commission</h3>
            <div style="font-size: 0.875rem; color: #64748b;">
                <?php echo date('F Y', strtotime($start_date)); ?>
            </div>
        </div>
        <div class="section-body">
            <?php if (!empty($potential_commissions)): ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Total Leads</th>
                            <th>Approved Leads</th>
                            <th>Base Target</th>
                            <th>Extra Leads</th>
                            <th>Potential Commission</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($potential_commissions as $date => $data): 
                            $is_weekend = in_array(date('N', strtotime($date)), [6, 7]);
                            $row_class = $is_weekend ? 'weekend-row' : '';
                        ?>
                        <tr class="<?php echo $row_class; ?>">
                            <td>
                                <div class="table-date-main"><?php echo date('M j, Y', strtotime($date)); ?></div>
                                <div class="table-date-sub"><?php echo date('D', strtotime($date)); ?></div>
                            </td>
                            <td><?php echo $data['total_leads']; ?></td>
                            <td>
                                <span style="font-weight: 600; color: <?php echo $data['approved_leads'] >= $lead_targets['daily_target'] ? '#059669' : '#1e40af'; ?>">
                                    <?php echo $data['approved_leads']; ?>
                                </span>
                            </td>
                            <td><?php echo $lead_targets['daily_target']; ?></td>
                            <td>
                                <span style="font-weight: 600; color: <?php echo $data['extra_leads'] > 0 ? '#059669' : '#64748b'; ?>">
                                    +<?php echo $data['extra_leads']; ?>
                                </span>
                            </td>
                            <td>
                                <span style="font-weight: 600; color: #7c3aed;">
                                    ₹<?php echo number_format($data['potential_commission'], 2); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($data['approved_leads'] >= $lead_targets['daily_target']): ?>
                                <span class="badge badge-success">
                                    <i class="fas fa-check"></i>Target Met
                                </span>
                                <?php else: ?>
                                <span class="badge badge-warning">
                                    <i class="fas fa-times"></i>Target Missed
                                </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon">
                    <i class="fas fa-chart-bar"></i>
                </div>
                <p class="empty-description">No performance data available for the selected period.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const yearSelect = document.getElementById('year');
    const monthSelect = document.getElementById('month');
    
    yearSelect.addEventListener('change', function() {
        this.form.submit();
    });

    document.getElementById('status').addEventListener('change', function() {
        this.form.submit();
    });

    const tableRows = document.querySelectorAll('tbody tr');
    tableRows.forEach(row => {
        row.addEventListener('mouseenter', function() {
            if (!this.classList.contains('weekend-row')) {
                this.style.backgroundColor = '#f8fafc';
            }
        });
        row.addEventListener('mouseleave', function() {
            if (!this.classList.contains('weekend-row')) {
                this.style.backgroundColor = '';
            }
        });
    });
});

function printCommissionReport() {
    window.print();
}

function exportToCSV() {
    alert('Export feature would generate a CSV file with commission data.');
}
</script>

<?php include 'includes/footer.php'; ?>