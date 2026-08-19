<?php
include 'config.php';
include 'auth_session.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') { die("Access Denied."); }

try {
    // Check if column exists
    $check = $pdo->query("SHOW COLUMNS FROM notices LIKE 'lang'");
    if($check->rowCount() == 0) {
        // Add column
        $sql = "ALTER TABLE notices ADD COLUMN lang VARCHAR(10) DEFAULT 'ur' AFTER notice_date";
        $pdo->exec($sql);
        echo "Successfully added 'lang' column to notices table.";
    } else {
        echo "Column 'lang' already exists.";
    }
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>
