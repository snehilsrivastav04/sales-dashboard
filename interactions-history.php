<?php
require_once 'includes/auth.php';
require_once 'includes/functions.php';

// Check if user is logged in
if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$user = $auth->getCurrentUser();
$success = '';
$error = '';

// Initialize CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle interaction updates
if (isset($_POST['update_interaction'])) {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = 'Security token invalid. Please try again.';
    } else {
        $interaction_id = filter_input(INPUT_POST, 'interaction_id', FILTER_VALIDATE_INT);
        $notes = trim(filter_input(INPUT_POST, 'notes', FILTER_SANITIZE_STRING));
        $follow_up_date = trim(filter_input(INPUT_POST, 'follow_up_date', FILTER_SANITIZE_STRING));
        
        // Validate interaction ID
        if (!$interaction_id || $interaction_id <= 0) {
            $error = 'Invalid interaction ID.';
        } else {
            try {
                // Verify the interaction belongs to the user
                $verify_query = "SELECT id, notes FROM interactions WHERE id = :id AND user_id = :user_id";
                $verify_stmt = $functions->conn->prepare($verify_query);
                $verify_stmt->execute([':id' => $interaction_id, ':user_id' => $user['id']]);
                
                $interaction_exists = $verify_stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($interaction_exists) {
                    // Check if notes actually changed
                    $old_notes = $interaction_exists['notes'];
                    $notes_changed = ($old_notes !== $notes);
                    
                    // Update the interaction
                    $query = "UPDATE interactions SET notes = :notes, follow_up_date = :follow_up_date WHERE id = :id";
                    $stmt = $functions->conn->prepare($query);
                    
                    $params = [
                        ':notes' => $notes ?: '',
                        ':follow_up_date' => $follow_up_date ? $follow_up_date : null,
                        ':id' => $interaction_id
                    ];
                    
                    if ($stmt->execute($params)) {
                        // If notes changed, save to history
                        if ($notes_changed && !empty($old_notes)) {
                            $history_query = "INSERT INTO interaction_notes_history 
                                            (interaction_id, user_id, old_notes, new_notes, created_at) 
                                            VALUES (:interaction_id, :user_id, :old_notes, :new_notes, NOW())";
                            $history_stmt = $functions->conn->prepare($history_query);
                            $history_stmt->execute([
                                ':interaction_id' => $interaction_id,
                                ':user_id' => $user['id'],
                                ':old_notes' => $old_notes,
                                ':new_notes' => $notes
                            ]);
                        }
                        
                        $success = 'Interaction updated successfully!';
                        // Regenerate CSRF token after successful form submission
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    } else {
                        $error = 'Failed to update interaction. Database error.';
                    }
                } else {
                    $error = 'Invalid interaction or you do not have permission to edit this interaction.';
                }
            } catch (PDOException $e) {
                error_log("Database error in interaction update: " . $e->getMessage());
                $error = 'A database error occurred. Please try again.';
            }
        }
    }
}

// Handle filters with validation
$filter_type = isset($_GET['type']) && in_array($_GET['type'], ['visit', 'call']) ? $_GET['type'] : '';
$filter_status = isset($_GET['status']) && in_array($_GET['status'], ['pending', 'approved', 'rejected']) ? $_GET['status'] : '';
$filter_date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$filter_date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$filter_client = isset($_GET['client']) ? trim($_GET['client']) : '';
$filter_has_followup = isset($_GET['has_followup']) && in_array($_GET['has_followup'], ['yes', 'no']) ? $_GET['has_followup'] : '';

// Validate dates
if ($filter_date_from && !strtotime($filter_date_from)) {
    $filter_date_from = '';
}
if ($filter_date_to && !strtotime($filter_date_to)) {
    $filter_date_to = '';
}

// Build where conditions
$where_conditions = ["i.user_id = :user_id"];
$params = [':user_id' => $user['id']];

if ($filter_type) {
    $where_conditions[] = "i.type = :type";
    $params[':type'] = $filter_type;
}

if ($filter_status) {
    $where_conditions[] = "i.status = :status";
    $params[':status'] = $filter_status;
}

if ($filter_date_from) {
    $where_conditions[] = "DATE(i.created_at) >= :date_from";
    $params[':date_from'] = $filter_date_from;
}

if ($filter_date_to) {
    $where_conditions[] = "DATE(i.created_at) <= :date_to";
    $params[':date_to'] = $filter_date_to;
}

if ($filter_client) {
    $where_conditions[] = "i.client_name LIKE :client";
    $params[':client'] = '%' . $filter_client . '%';
}

if ($filter_has_followup === 'yes') {
    $where_conditions[] = "i.follow_up_date IS NOT NULL";
} elseif ($filter_has_followup === 'no') {
    $where_conditions[] = "i.follow_up_date IS NULL";
}

$where_sql = $where_conditions ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count for pagination
try {
    $count_query = "SELECT COUNT(*) as total FROM interactions i $where_sql";
    $stmt = $functions->conn->prepare($count_query);
    $stmt->execute($params);
    $total_interactions = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (PDOException $e) {
    error_log("Database error in count query: " . $e->getMessage());
    $total_interactions = 0;
}

// Pagination
$per_page = 20;
$total_pages = max(1, ceil($total_interactions / $per_page));
$current_page = isset($_GET['page']) ? max(1, min($total_pages, intval($_GET['page']))) : 1;
$offset = ($current_page - 1) * $per_page;

// Get interactions with pagination
$interactions = [];
try {
    $query = "SELECT i.* FROM interactions i 
              $where_sql 
              ORDER BY i.created_at DESC 
              LIMIT :limit OFFSET :offset";

    $stmt = $functions->conn->prepare($query);
    $stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }

    $stmt->execute();
    $interactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get notes history for each interaction
    foreach ($interactions as &$interaction) {
        $history_query = "SELECT * FROM interaction_notes_history 
                         WHERE interaction_id = :interaction_id 
                         ORDER BY created_at DESC";
        $history_stmt = $functions->conn->prepare($history_query);
        $history_stmt->execute([':interaction_id' => $interaction['id']]);
        $interaction['notes_history'] = $history_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    unset($interaction); // break the reference
    
} catch (PDOException $e) {
    error_log("Database error in interactions query: " . $e->getMessage());
    $error = 'Failed to load interactions. Please try again.';
}

// Get statistics for the filter period
$stats = [
    'total' => 0,
    'visits' => 0,
    'calls' => 0,
    'approved' => 0,
    'pending' => 0,
    'with_followup' => 0
];

try {
    $stats_query = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN type = 'visit' THEN 1 ELSE 0 END) as visits,
        SUM(CASE WHEN type = 'call' THEN 1 ELSE 0 END) as calls,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN follow_up_date IS NOT NULL THEN 1 ELSE 0 END) as with_followup
    FROM interactions 
    WHERE user_id = :user_id";

    $stats_params = [':user_id' => $user['id']];

    if ($filter_date_from) {
        $stats_query .= " AND DATE(created_at) >= :date_from";
        $stats_params[':date_from'] = $filter_date_from;
    }

    if ($filter_date_to) {
        $stats_query .= " AND DATE(created_at) <= :date_to";
        $stats_params[':date_to'] = $filter_date_to;
    }

    $stmt = $functions->conn->prepare($stats_query);
    $stmt->execute($stats_params);
    $stats_result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($stats_result) {
        $stats = array_merge($stats, $stats_result);
    }
} catch (PDOException $e) {
    error_log("Database error in stats query: " . $e->getMessage());
}

// Get recent clients for quick filtering
$recent_clients = [];
try {
    $clients_query = "SELECT DISTINCT client_name FROM interactions 
                      WHERE user_id = :user_id AND client_name IS NOT NULL AND client_name != ''
                      ORDER BY client_name 
                      LIMIT 50";
    $stmt = $functions->conn->prepare($clients_query);
    $stmt->execute([':user_id' => $user['id']]);
    $recent_clients = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    error_log("Database error in clients query: " . $e->getMessage());
}
?>

<?php include 'includes/header.php'; ?>

<style>
    /* Your existing CSS styles remain the same */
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
        margin-bottom: 3.5rem;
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
    
    .header-actions {
        display: flex;
        gap: 1rem;
        margin-top: 1.5rem;
    }
    
    .btn {
        padding: 0.875rem 1.75rem;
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
        text-decoration: none;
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
    
    .btn-success {
        background: #059669;
        color: white;
    }
    
    .btn-success:hover {
        background: #047857;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(5, 150, 105, 0.2);
    }
    
    .btn-sm {
        padding: 0.5rem 1rem;
        font-size: 0.875rem;
    }
    
    .alert {
        padding: 1rem 1.25rem;
        border-radius: 8px;
        margin-bottom: 2rem;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        animation: slideInDown 0.4s ease;
    }
    
    .alert-success {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        color: #15803d;
    }
    
    .alert-error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #b91c1c;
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
    }
    
    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        border-color: #cbd5e1;
    }
    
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
        color: #1e40af;
        letter-spacing: -0.02em;
    }
    
    .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        opacity: 0.15;
    }
    
    .stat-icon-blue { background: #1e40af; color: #1e40af; }
    .stat-icon-green { background: #059669; color: #059669; }
    .stat-icon-purple { background: #7c3aed; color: #7c3aed; }
    .stat-icon-orange { background: #ea580c; color: #ea580c; }
    
    .filter-section {
        background: white;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 2rem;
        margin-bottom: 3rem;
        animation: fadeInUp 0.6s ease-out 0.2s both;
    }
    
    .filter-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 2rem;
        padding-bottom: 1.5rem;
        border-bottom: 1px solid #f1f5f9;
    }
    
    .filter-title {
        font-size: 1.125rem;
        font-weight: 600;
        color: #0f172a;
    }
    
    .filter-reset {
        color: #64748b;
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
        transition: color 0.2s;
        background: none;
        border: none;
    }
    
    .filter-reset:hover {
        color: #1e40af;
    }
    
    .filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1.5rem;
        margin-bottom: 2rem;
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
    
    .filter-actions {
        display: flex;
        justify-content: flex-end;
        gap: 1rem;
        padding-top: 1.5rem;
        border-top: 1px solid #f1f5f9;
    }
    
    .active-filters {
        margin-top: 1.5rem;
        padding-top: 1.5rem;
        border-top: 1px solid #f1f5f9;
    }
    
    .active-filters-title {
        font-size: 0.875rem;
        font-weight: 500;
        color: #64748b;
        margin-bottom: 0.75rem;
    }
    
    .filter-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    
    .filter-tag {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 0.875rem;
        background: #eff6ff;
        color: #1e40af;
        border-radius: 6px;
        font-size: 0.875rem;
        font-weight: 500;
    }
    
    .filter-tag a {
        color: #1e40af;
        opacity: 0.7;
        transition: opacity 0.2s;
        text-decoration: none;
    }
    
    .filter-tag a:hover {
        opacity: 1;
    }
    
    .results-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 2rem;
        color: #64748b;
        font-size: 0.875rem;
    }
    
    .interactions-list {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }
    
    .interaction-card {
        background: white;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        overflow: hidden;
        transition: all 0.3s ease;
        animation: fadeInUp 0.5s ease-out both;
    }
    
    .interaction-card:nth-child(1) { animation-delay: 0.05s; }
    .interaction-card:nth-child(2) { animation-delay: 0.1s; }
    .interaction-card:nth-child(3) { animation-delay: 0.15s; }
    
    .interaction-card:hover {
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        border-color: #cbd5e1;
    }
    
    .interaction-header {
        padding: 1.5rem 2rem;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    
    .interaction-meta {
        display: flex;
        align-items: center;
        gap: 1rem;
    }
    
    .interaction-client {
        font-size: 1.125rem;
        font-weight: 600;
        color: #0f172a;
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
    
    .interaction-date {
        text-align: right;
    }
    
    .interaction-date-main {
        font-size: 0.9375rem;
        color: #475569;
        font-weight: 500;
    }
    
    .interaction-date-time {
        font-size: 0.8125rem;
        color: #94a3b8;
        margin-top: 0.125rem;
    }
    
    .interaction-body {
        padding: 2rem;
    }
    
    .interaction-main {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }
    
    .info-item {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        color: #475569;
        font-size: 0.9375rem;
    }
    
    .info-item i {
        color: #94a3b8;
        width: 20px;
        text-align: center;
    }
    
    .info-section {
        background: #f8fafc;
        padding: 1.5rem;
        border-radius: 8px;
        position: relative;
    }
    
    .info-section.editable {
        border: 2px dashed #d1fae5;
        background: #f0fdf4;
    }
    
    .edit-toggle {
        position: absolute;
        top: 1rem;
        right: 1rem;
        background: #1e40af;
        color: white;
        border: none;
        border-radius: 6px;
        padding: 0.5rem 1rem;
        font-size: 0.75rem;
        cursor: pointer;
        transition: all 0.2s;
        display: flex;
        align-items: center;
        gap: 0.25rem;
    }
    
    .edit-toggle:hover {
        background: #1e3a8a;
        transform: translateY(-1px);
    }
    
    .info-section-title {
        font-size: 0.875rem;
        font-weight: 600;
        color: #0f172a;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    
    .info-section-content {
        color: #475569;
        line-height: 1.7;
        font-size: 0.9375rem;
        white-space: pre-wrap;
    }
    
    .edit-form {
        display: none;
        margin-top: 1rem;
    }
    
    .edit-form textarea {
        width: 100%;
        padding: 1rem;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        font-size: 0.9375rem;
        resize: vertical;
        min-height: 120px;
        margin-bottom: 1rem;
        font-family: inherit;
    }
    
    .edit-form textarea:focus {
        outline: none;
        border-color: #1e40af;
        box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.08);
    }
    
    .form-actions {
        display: flex;
        gap: 0.5rem;
        justify-content: flex-end;
    }
    
    .date-input-group {
        display: flex;
        align-items: center;
        gap: 1rem;
        margin-top: 0.5rem;
    }
    
    .date-input-group input {
        padding: 0.5rem;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        font-size: 0.875rem;
    }
    
    .interaction-image {
        margin-top: 0.5rem;
    }
    
    .interaction-image img {
        max-width: 400px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        cursor: pointer;
        transition: all 0.2s;
    }
    
    .interaction-image img:hover {
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.12);
    }
    
    .empty-state {
        background: white;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 4rem 2rem;
        text-align: center;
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
        font-size: 1.25rem;
        font-weight: 600;
        color: #0f172a;
        margin-bottom: 0.75rem;
    }
    
    .empty-description {
        color: #64748b;
        max-width: 500px;
        margin: 0 auto 2rem;
        line-height: 1.6;
    }
    
    .empty-actions {
        display: flex;
        justify-content: center;
        gap: 1rem;
    }
    
    .pagination {
        background: white;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 1.5rem 2rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 2rem;
    }
    
    .pagination-info {
        color: #64748b;
        font-size: 0.875rem;
    }
    
    .pagination-controls {
        display: flex;
        gap: 0.5rem;
    }
    
    .page-btn {
        padding: 0.5rem 1rem;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        font-size: 0.875rem;
        font-weight: 500;
        background: white;
        color: #475569;
        cursor: pointer;
        transition: all 0.2s;
        text-decoration: none;
        display: inline-block;
    }
    
    .page-btn:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
    }
    
    .page-btn.active {
        background: #1e40af;
        border-color: #1e40af;
        color: white;
    }
    
    .modal {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.75);
        backdrop-filter: blur(4px);
        z-index: 1000;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 2rem;
    }
    
    .modal.hidden {
        display: none;
    }
    
    .modal-content {
        background: white;
        border-radius: 12px;
        max-width: 900px;
        width: 100%;
        max-height: 90vh;
        overflow: auto;
        padding: 2rem;
    }
    
    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1.5rem;
    }
    
    .modal-title {
        font-size: 1.125rem;
        font-weight: 600;
        color: #0f172a;
    }
    
    .modal-close {
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
        color: #64748b;
        cursor: pointer;
        transition: all 0.2s;
        background: none;
        border: none;
    }
    
    .modal-close:hover {
        background: #f8fafc;
        color: #1e40af;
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
    
    @keyframes slideInDown {
        from {
            opacity: 0;
            transform: translateY(-10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    
    @media (max-width: 768px) {
        .page-container {
            padding: 2rem 1rem;
        }
        
        .page-title {
            font-size: 2rem;
        }
        
        .filter-grid {
            grid-template-columns: 1fr;
        }
        
        .header-actions {
            flex-direction: column;
            width: 100%;
        }
        
        .btn {
            width: 100%;
            justify-content: center;
        }
        
        .interaction-header {
            flex-direction: column;
            align-items: flex-start;
            gap: 1rem;
        }
        
        .interaction-date {
            text-align: left;
        }
        
        .date-input-group {
            flex-direction: column;
            align-items: flex-start;
        }
    }

    /* Enhanced Notes History Styles */
.notes-history {
    margin-top: 1.5rem;
    border-top: 1px solid #e2e8f0;
    padding-top: 1.5rem;
}

.history-toggle {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    color: white;
    font-size: 0.875rem;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 1rem;
    padding: 0.75rem 1rem;
    border-radius: 8px;
    transition: all 0.3s ease;
    box-shadow: 0 2px 8px rgba(102, 126, 234, 0.2);
}

.history-toggle:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
}

.history-toggle:active {
    transform: translateY(0);
}

.history-list {
    display: none;
    background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
    border-radius: 12px;
    padding: 1.5rem;
    margin-top: 0.5rem;
    border: 1px solid #e2e8f0;
}

.history-list.expanded {
    display: block;
    animation: slideDown 0.4s ease-out;
}

.history-item {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 1.5rem;
    margin-bottom: 1rem;
    position: relative;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
    transition: all 0.3s ease;
}

.history-item:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.12);
}

.history-item:last-child {
    margin-bottom: 0;
}

.history-item-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
    padding-bottom: 1rem;
    border-bottom: 2px solid #f1f5f9;
}

.history-date {
    font-size: 0.875rem;
    color: #64748b;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.history-date i {
    color: #8b5cf6;
}

.history-version {
    font-size: 0.75rem;
    background: linear-gradient(135deg, #8b5cf6 0%, #6366f1 100%);
    color: white;
    padding: 0.375rem 0.75rem;
    border-radius: 20px;
    font-weight: 600;
    box-shadow: 0 2px 4px rgba(139, 92, 246, 0.2);
}

.history-notes {
    color: #475569;
    line-height: 1.7;
    white-space: pre-wrap;
    font-size: 0.9375rem;
}

.history-comparison {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1.5rem;
    margin-top: 1rem;
}

.history-old, .history-new {
    padding: 1.25rem;
    border-radius: 8px;
    border: 2px solid transparent;
    transition: all 0.3s ease;
}

.history-old:hover, .history-new:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

.history-old {
    background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
    border-color: #fecaca;
}

.history-new {
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    border-color: #bbf7d0;
}

.history-label {
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    margin-bottom: 0.75rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.5rem 0.75rem;
    border-radius: 6px;
    width: fit-content;
}

.history-old .history-label {
    background: rgba(220, 38, 38, 0.1);
    color: #dc2626;
    border: 1px solid rgba(220, 38, 38, 0.2);
}

.history-new .history-label {
    background: rgba(22, 163, 74, 0.1);
    color: #16a34a;
    border: 1px solid rgba(22, 163, 74, 0.2);
}

.history-content {
    background: rgba(255, 255, 255, 0.7);
    padding: 1rem;
    border-radius: 6px;
    border: 1px solid rgba(255, 255, 255, 0.5);
}

.history-empty {
    text-align: center;
    padding: 2rem;
    color: #64748b;
}

.history-empty i {
    font-size: 3rem;
    margin-bottom: 1rem;
    opacity: 0.5;
}

.history-empty p {
    margin: 0;
    font-size: 0.9375rem;
}

/* Animations */
@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
        max-height: 0;
    }
    to {
        opacity: 1;
        transform: translateY(0);
        max-height: 1000px;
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

/* Responsive Design */
@media (max-width: 768px) {
    .history-comparison {
        grid-template-columns: 1fr;
        gap: 1rem;
    }
    
    .history-item-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.5rem;
    }
    
    .history-list {
        padding: 1rem;
    }
    
    .history-item {
        padding: 1.25rem;
    }
}
</style>

<div class="page-container">
    <!-- Header Section -->
    <div class="page-header">
        <h1 class="page-title">Interactions History</h1>
        <p class="page-subtitle">View and manage all your client interactions</p>
        <div class="header-actions">
            <a href="interactions.php" class="btn btn-primary">
                <i class="fas fa-plus"></i>Add New Interaction
            </a>
            <button onclick="exportToCSV()" class="btn btn-secondary">
                <i class="fas fa-download"></i>Export
            </button>
        </div>
    </div>

    <!-- Success/Error Messages -->
    <?php if ($success): ?>
    <div class="alert alert-success">
        <i class="fas fa-check-circle"></i>
        <?php echo htmlspecialchars($success); ?>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-error">
        <i class="fas fa-exclamation-circle"></i>
        <?php echo htmlspecialchars($error); ?>
    </div>
    <?php endif; ?>

    <!-- Statistics Overview -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-card-header">
                <div>
                    <div class="stat-label">Total Interactions</div>
                    <div class="stat-value"><?php echo $stats['total']; ?></div>
                </div>
                <div class="stat-icon stat-icon-blue">
                    <i class="fas fa-handshake"></i>
                </div>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-card-header">
                <div>
                    <div class="stat-label">Visits</div>
                    <div class="stat-value"><?php echo $stats['visits']; ?></div>
                </div>
                <div class="stat-icon stat-icon-green">
                    <i class="fas fa-walking"></i>
                </div>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-card-header">
                <div>
                    <div class="stat-label">Calls</div>
                    <div class="stat-value"><?php echo $stats['calls']; ?></div>
                </div>
                <div class="stat-icon stat-icon-purple">
                    <i class="fas fa-phone-alt"></i>
                </div>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-card-header">
                <div>
                    <div class="stat-label">With Follow-up</div>
                    <div class="stat-value"><?php echo $stats['with_followup']; ?></div>
                </div>
                <div class="stat-icon stat-icon-orange">
                    <i class="fas fa-bell"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters Section -->
    <div class="filter-section">
        <div class="filter-header">
            <h3 class="filter-title">Filter Interactions</h3>
            <button type="button" onclick="resetFilters()" class="filter-reset">
                <i class="fas fa-redo"></i> Reset Filters
            </button>
        </div>
        
        <form method="GET">
            <div class="filter-grid">
                <!-- Interaction Type -->
                <div class="form-group">
                    <label for="type">Type</label>
                    <select id="type" name="type" class="form-control">
                        <option value="">All Types</option>
                        <option value="visit" <?php echo $filter_type == 'visit' ? 'selected' : ''; ?>>Visit</option>
                        <option value="call" <?php echo $filter_type == 'call' ? 'selected' : ''; ?>>Call</option>
                    </select>
                </div>
                
                <!-- Status -->
                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="">All Status</option>
                        <option value="pending" <?php echo $filter_status == 'pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="approved" <?php echo $filter_status == 'approved' ? 'selected' : ''; ?>>Approved</option>
                        <option value="rejected" <?php echo $filter_status == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                    </select>
                </div>
                
                <!-- Date From -->
                <div class="form-group">
                    <label for="date_from">From Date</label>
                    <input type="date" id="date_from" name="date_from" value="<?php echo htmlspecialchars($filter_date_from); ?>" class="form-control">
                </div>
                
                <!-- Date To -->
                <div class="form-group">
                    <label for="date_to">To Date</label>
                    <input type="date" id="date_to" name="date_to" value="<?php echo htmlspecialchars($filter_date_to); ?>" class="form-control">
                </div>
                
                <!-- Client Name -->
                <div class="form-group">
                    <label for="client">Client Name</label>
                    <input type="text" id="client" name="client" value="<?php echo htmlspecialchars($filter_client); ?>" 
                           list="client-list" class="form-control" placeholder="Search client...">
                    <datalist id="client-list">
                        <?php foreach($recent_clients as $client): ?>
                        <option value="<?php echo htmlspecialchars($client); ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                
                <!-- Has Follow-up -->
                <div class="form-group">
                    <label for="has_followup">Follow-up</label>
                    <select id="has_followup" name="has_followup" class="form-control">
                        <option value="">All</option>
                        <option value="yes" <?php echo $filter_has_followup == 'yes' ? 'selected' : ''; ?>>With Follow-up</option>
                        <option value="no" <?php echo $filter_has_followup == 'no' ? 'selected' : ''; ?>>Without Follow-up</option>
                    </select>
                </div>
            </div>
            
            <!-- Apply Filters Button -->
            <div class="filter-actions">
                <button type="button" onclick="clearSearch()" class="btn btn-secondary">
                    Clear Search
                </button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i>Apply Filters
                </button>
            </div>
        </form>
        
        <!-- Active Filters -->
        <?php 
        $active_filters = array_filter([
            'Type' => $filter_type ? ucfirst($filter_type) : null,
            'Status' => $filter_status ? ucfirst($filter_status) : null,
            'Date From' => $filter_date_from,
            'Date To' => $filter_date_to,
            'Client' => $filter_client,
            'Follow-up' => $filter_has_followup ? ($filter_has_followup == 'yes' ? 'With Follow-up' : 'Without Follow-up') : null
        ]);
        ?>
        <?php if (count($active_filters) > 0): ?>
        <div class="active-filters">
            <div class="active-filters-title">Active Filters:</div>
            <div class="filter-tags">
                <?php foreach($active_filters as $key => $value): ?>
                <span class="filter-tag">
                    <?php echo htmlspecialchars($key); ?>: <?php echo htmlspecialchars($value); ?>
                    <a href="<?php echo removeFilter($key); ?>">
                        <i class="fas fa-times"></i>
                    </a>
                </span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Results Summary -->
    <div class="results-header">
        <div>
            Showing <?php echo count($interactions); ?> of <?php echo $total_interactions; ?> interactions
            <?php if ($filter_date_from || $filter_date_to): ?>
            for the selected period
            <?php endif; ?>
        </div>
        <div>
            Page <?php echo $current_page; ?> of <?php echo $total_pages; ?>
        </div>
    </div>

    <!-- Interactions List -->
    <div class="interactions-list">
        <?php if (count($interactions) > 0): ?>
            <?php foreach($interactions as $interaction): 
                $status_colors = [
                    'approved' => 'badge-approved',
                    'pending' => 'badge-pending',
                    'rejected' => 'badge-rejected'
                ];
                
                $type_colors = [
                    'visit' => 'badge-visit',
                    'call' => 'badge-call'
                ];
            ?>
            <div class="interaction-card" id="interaction-<?php echo $interaction['id']; ?>">
                <!-- Interaction Header -->
                <div class="interaction-header">
                    <div class="interaction-meta">
                        <h3 class="interaction-client"><?php echo htmlspecialchars($interaction['client_name']); ?></h3>
                        <span class="badge <?php echo $type_colors[$interaction['type']]; ?>">
                            <i class="fas <?php echo $interaction['type'] == 'visit' ? 'fa-walking' : 'fa-phone-alt'; ?>"></i>
                            <?php echo ucfirst($interaction['type']); ?>
                        </span>
                        <span class="badge <?php echo $status_colors[$interaction['status']]; ?>">
                            <?php echo ucfirst($interaction['status']); ?>
                        </span>
                    </div>
                    <div class="interaction-date">
                        <div class="interaction-date-main"><?php echo date('M j, Y', strtotime($interaction['created_at'])); ?></div>
                        <div class="interaction-date-time"><?php echo date('g:i A', strtotime($interaction['created_at'])); ?></div>
                    </div>
                </div>
                
                <!-- Interaction Content -->
                <div class="interaction-body">
                    <div class="interaction-main">
                        <!-- Contact Information -->
                        <?php if ($interaction['contact_number']): ?>
                        <div class="info-item">
                            <i class="fas fa-phone"></i>
                            <?php echo htmlspecialchars($interaction['contact_number']); ?>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Location -->
                        <?php if ($interaction['location']): ?>
                        <div class="info-item">
                            <i class="fas fa-map-marker-alt"></i>
                            <?php echo htmlspecialchars($interaction['location']); ?>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Follow-up Date -->
                        <div class="info-item" style="color: <?php echo $interaction['follow_up_date'] && strtotime($interaction['follow_up_date']) < time() ? '#b91c1c' : '#1e40af'; ?>">
                            <i class="fas fa-bell"></i>
                            <span id="follow-up-display-<?php echo $interaction['id']; ?>">
                                <?php if ($interaction['follow_up_date']): ?>
                                    Follow-up: <?php echo date('M j, Y', strtotime($interaction['follow_up_date'])); ?>
                                    <?php if (strtotime($interaction['follow_up_date']) < time()): ?>
                                    <span class="badge badge-rejected" style="margin-left: 0.5rem;">Overdue</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    No follow-up scheduled
                                <?php endif; ?>
                            </span>
                            <button type="button" class="btn btn-sm btn-secondary" onclick="toggleFollowUpEdit(<?php echo $interaction['id']; ?>)">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        
                        <!-- Follow-up Date Edit Form -->
                        <form method="POST" class="edit-form" id="follow-up-form-<?php echo $interaction['id']; ?>" style="display: none;">
                            <input type="hidden" name="interaction_id" value="<?php echo $interaction['id']; ?>">
                            <input type="hidden" name="notes" value="<?php echo htmlspecialchars($interaction['notes']); ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            <div class="date-input-group">
                                <input type="date" name="follow_up_date" value="<?php echo $interaction['follow_up_date']; ?>" class="form-control">
                                <button type="submit" name="update_interaction" class="btn btn-success btn-sm">
                                    <i class="fas fa-check"></i> Save
                                </button>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="toggleFollowUpEdit(<?php echo $interaction['id']; ?>)">
                                    <i class="fas fa-times"></i> Cancel
                                </button>
                            </div>
                        </form>
                        
                        <!-- Notes Section -->
                        <div class="info-section" id="notes-section-<?php echo $interaction['id']; ?>">
                            <button type="button" class="edit-toggle" onclick="toggleNotesEdit(<?php echo $interaction['id']; ?>)">
                                <i class="fas fa-edit"></i> Edit Notes
                            </button>
                            <div class="info-section-title">
                                <i class="fas fa-sticky-note"></i>Discussion Notes
                            </div>
                            <div class="info-section-content" id="notes-display-<?php echo $interaction['id']; ?>">
                                <?php echo nl2br(htmlspecialchars($interaction['notes'])); ?>
                            </div>
                            
                            <!-- Notes Edit Form -->
                            <form method="POST" class="edit-form" id="notes-form-<?php echo $interaction['id']; ?>">
                                <input type="hidden" name="interaction_id" value="<?php echo $interaction['id']; ?>">
                                <input type="hidden" name="follow_up_date" value="<?php echo $interaction['follow_up_date']; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                <textarea name="notes" placeholder="Enter discussion notes..."><?php echo htmlspecialchars($interaction['notes']); ?></textarea>
                                <div class="form-actions">
                                    <button type="submit" name="update_interaction" class="btn btn-success btn-sm">
                                        <i class="fas fa-check"></i> Save Changes
                                    </button>
                                    <button type="button" class="btn btn-secondary btn-sm" onclick="toggleNotesEdit(<?php echo $interaction['id']; ?>)">
                                        <i class="fas fa-times"></i> Cancel
                                    </button>
                                </div>
                            </form>
                            
                            <!-- Notes History -->
                            <?php if (!empty($interaction['notes_history'])): ?>
                            <div class="notes-history">
                                <button type="button" class="history-toggle" onclick="toggleNotesHistory(<?php echo $interaction['id']; ?>)">
                                    <i class="fas fa-history"></i>
                                    <span>View Notes History (<?php echo count($interaction['notes_history']); ?> changes)</span>
                                    <i class="fas fa-chevron-down" id="history-arrow-<?php echo $interaction['id']; ?>"></i>
                                </button>
                                
                                <div class="history-list" id="history-list-<?php echo $interaction['id']; ?>">
                                    <?php foreach($interaction['notes_history'] as $index => $history): ?>
                                    <div class="history-item">
                                        <div class="history-item-header">
                                            <div class="history-date">
                                                <i class="fas fa-clock"></i>
                                                <?php echo date('M j, Y g:i A', strtotime($history['created_at'])); ?>
                                            </div>
                                            <div class="history-version">
                                                Version <?php echo count($interaction['notes_history']) - $index; ?>
                                            </div>
                                        </div>
                                        
                                        <div class="history-comparison">
                                            <div class="history-old">
                                                <div class="history-label">
                                                    <i class="fas fa-arrow-left"></i>
                                                    Previous Version
                                                </div>
                                                <div class="history-notes"><?php echo nl2br(htmlspecialchars($history['old_notes'])); ?></div>
                                            </div>
                                            <div class="history-new">
                                                <div class="history-label">
                                                    <i class="fas fa-arrow-right"></i>
                                                    New Version
                                                </div>
                                                <div class="history-notes"><?php echo nl2br(htmlspecialchars($history['new_notes'])); ?></div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Requirements -->
                        <?php if ($interaction['requirements']): ?>
                        <div class="info-section">
                            <div class="info-section-title">
                                <i class="fas fa-clipboard-list"></i>Requirements & Feedback
                            </div>
                            <div class="info-section-content"><?php echo nl2br(htmlspecialchars($interaction['requirements'])); ?></div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Attached Image -->
                        <?php if ($interaction['image']): ?>
                        <div>
                            <div class="info-section-title">
                                <i class="fas fa-image"></i>Attached Image
                            </div>
                            <div class="interaction-image">
                                <img src="uploads/interactions/<?php echo htmlspecialchars($interaction['image']); ?>" 
                                     alt="Interaction image" 
                                     onclick="openImageModal('<?php echo htmlspecialchars($interaction['image']); ?>')">
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <div class="pagination-info">
                    Page <?php echo $current_page; ?> of <?php echo $total_pages; ?>
                </div>
                <div class="pagination-controls">
                    <!-- Previous Button -->
                    <?php if ($current_page > 1): ?>
                    <a href="<?php echo buildPaginationLink($current_page - 1); ?>" class="page-btn">
                        <i class="fas fa-chevron-left"></i> Previous
                    </a>
                    <?php endif; ?>
                    
                    <!-- Page Numbers -->
                    <?php 
                    $start_page = max(1, $current_page - 2);
                    $end_page = min($total_pages, $current_page + 2);
                    
                    for ($page = $start_page; $page <= $end_page; $page++): 
                    ?>
                    <a href="<?php echo buildPaginationLink($page); ?>" 
                       class="page-btn <?php echo $page == $current_page ? 'active' : ''; ?>">
                        <?php echo $page; ?>
                    </a>
                    <?php endfor; ?>
                    
                    <!-- Next Button -->
                    <?php if ($current_page < $total_pages): ?>
                    <a href="<?php echo buildPaginationLink($current_page + 1); ?>" class="page-btn">
                        Next <i class="fas fa-chevron-right"></i>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            
        <?php else: ?>
            <!-- Empty State -->
            <div class="empty-state">
                <div class="empty-icon">
                    <i class="fas fa-search"></i>
                </div>
                <h3 class="empty-title">No interactions found</h3>
                <p class="empty-description">
                    <?php if (count(array_filter([$filter_type, $filter_status, $filter_date_from, $filter_date_to, $filter_client, $filter_has_followup])) > 0): ?>
                    No interactions match your current filters. Try adjusting your search criteria.
                    <?php else: ?>
                    You haven't recorded any interactions yet. Start by adding your first client interaction.
                    <?php endif; ?>
                </p>
                <div class="empty-actions">
                    <a href="interactions.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i>Add Interaction
                    </a>
                    <button onclick="resetFilters()" class="btn btn-secondary">
                        <i class="fas fa-redo"></i>Reset Filters
                    </button>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Image Modal -->
<div id="imageModal" class="modal hidden">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Interaction Image</h3>
            <div class="modal-close" onclick="closeImageModal()">
                <i class="fas fa-times"></i>
            </div>
        </div>
        <div style="text-align: center;">
            <img id="modalImage" src="" alt="Full size image" style="max-width: 100%; border-radius: 8px;">
        </div>
    </div>
</div>

<script>
function resetFilters() {
    window.location.href = 'interactions-history.php';
}

function clearSearch() {
    document.getElementById('client').value = '';
    document.querySelector('form').submit();
}

function exportToCSV() {
    const params = new URLSearchParams(window.location.search);
    alert('Export feature would generate a CSV file with the filtered interactions.');
    // window.location.href = 'export-interactions.php?' + params.toString();
}

function openImageModal(imageFilename) {
    document.getElementById('modalImage').src = 'uploads/interactions/' + imageFilename;
    document.getElementById('imageModal').classList.remove('hidden');
}

function closeImageModal() {
    document.getElementById('imageModal').classList.add('hidden');
}

function toggleNotesEdit(interactionId) {
    const display = document.getElementById(`notes-display-${interactionId}`);
    const form = document.getElementById(`notes-form-${interactionId}`);
    const section = document.getElementById(`notes-section-${interactionId}`);
    
    if (form.style.display === 'none' || !form.style.display) {
        display.style.display = 'none';
        form.style.display = 'block';
        section.classList.add('editable');
    } else {
        display.style.display = 'block';
        form.style.display = 'none';
        section.classList.remove('editable');
    }
}

function toggleFollowUpEdit(interactionId) {
    const display = document.getElementById(`follow-up-display-${interactionId}`);
    const form = document.getElementById(`follow-up-form-${interactionId}`);
    
    if (form.style.display === 'none' || !form.style.display) {
        display.style.display = 'none';
        form.style.display = 'block';
    } else {
        display.style.display = 'block';
        form.style.display = 'none';
    }
}

function toggleNotesHistory(interactionId) {
    const historyList = document.getElementById(`history-list-${interactionId}`);
    const historyArrow = document.getElementById(`history-arrow-${interactionId}`);
    
    if (historyList.classList.contains('expanded')) {
        historyList.classList.remove('expanded');
        historyArrow.classList.remove('fa-chevron-up');
        historyArrow.classList.add('fa-chevron-down');
    } else {
        historyList.classList.add('expanded');
        historyArrow.classList.remove('fa-chevron-down');
        historyArrow.classList.add('fa-chevron-up');
    }
}

document.getElementById('imageModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeImageModal();
    }
});

document.addEventListener('DOMContentLoaded', function() {
    const autoSubmitFilters = ['type', 'status', 'has_followup'];
    
    autoSubmitFilters.forEach(filterId => {
        const element = document.getElementById(filterId);
        if (element) {
            element.addEventListener('change', function() {
                this.form.submit();
            });
        }
    });
    
    // Remove the form submission blocking that was causing issues
    const forms = document.querySelectorAll('form');
    forms.forEach(form => {
        // Only add basic form validation if needed
        form.addEventListener('submit', function(e) {
            // Add any client-side validation here if needed
            console.log('Form submitted:', this);
        });
    });
});

document.addEventListener('keydown', function(e) {
    if (e.ctrlKey && e.key === 'e') {
        e.preventDefault();
        exportToCSV();
    }
    if (e.ctrlKey && e.key === 'n') {
        e.preventDefault();
        window.location.href = 'interactions.php';
    }
    if (e.key === 'Escape') {
        closeImageModal();
    }
});
</script>

<?php 
// Helper functions
function removeFilter($filterKey) {
    $params = $_GET;
    $keyMap = [
        'Type' => 'type',
        'Status' => 'status',
        'Date From' => 'date_from',
        'Date To' => 'date_to',
        'Client' => 'client',
        'Follow-up' => 'has_followup'
    ];
    
    if (isset($keyMap[$filterKey])) {
        unset($params[$keyMap[$filterKey]]);
    }
    
    return 'interactions-history.php?' . http_build_query($params);
}

function buildPaginationLink($page) {
    $params = $_GET;
    $params['page'] = $page;
    return 'interactions-history.php?' . http_build_query($params);
}
?>

<?php include 'includes/footer.php'; ?>