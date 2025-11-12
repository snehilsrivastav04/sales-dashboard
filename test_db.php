<?php
require_once 'config/database.php';

try {
    $db = new PDO(
        "mysql:host={$config['db_host']};dbname={$config['db_name']}",
        $config['db_user'],
        $config['db_pass']
    );
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "Database connection successful!";
    
    // Test commission_rules table
    $stmt = $db->query("SELECT * FROM commission_rules LIMIT 1");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "\n\nCommission Rules Table Test:";
    print_r($result);
    
} catch (PDOException $e) {
    echo "Connection failed: " . $e->getMessage();
}
?>