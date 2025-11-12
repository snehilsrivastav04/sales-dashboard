<?php
require_once 'includes/auth.php';
require_once 'includes/functions.php';

echo "<h1>Database Test</h1>";

try {
    // Test connection
    $functions->conn->query("SELECT 1");
    echo "<p style='color: green;'>✓ Database connection successful</p>";
    
    // Test interactions table structure
    $test_query = "DESCRIBE interactions";
    $stmt = $functions->conn->query($test_query);
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo "<p>Interactions table columns: " . implode(', ', $columns) . "</p>";
    
    // Check if we have required columns
    $required_columns = ['id', 'user_id', 'notes', 'follow_up_date', 'updated_at'];
    $missing_columns = array_diff($required_columns, $columns);
    
    if (empty($missing_columns)) {
        echo "<p style='color: green;'>✓ All required columns present</p>";
    } else {
        echo "<p style='color: red;'>✗ Missing columns: " . implode(', ', $missing_columns) . "</p>";
    }
    
    // Test update functionality
    $test_update = "UPDATE interactions SET notes = 'Test', updated_at = NOW() WHERE id = 1 AND user_id = 1";
    $stmt = $functions->conn->prepare($test_update);
    $result = $stmt->execute();
    
    echo "<p>Test update executed: " . ($result ? "Success" : "Failed") . "</p>";
    echo "<p>Rows affected: " . $stmt->rowCount() . "</p>";
    
} catch (PDOException $e) {
    echo "<p style='color: red;'>✗ Database error: " . $e->getMessage() . "</p>";
    echo "<p>Error code: " . $e->getCode() . "</p>";
}
?>