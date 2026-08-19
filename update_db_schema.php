<?php
include 'config.php';
include 'auth_session.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') { die("Access Denied."); }

$alters = [
    "ALTER TABLE collections ADD COLUMN IF NOT EXISTS darbar_total INT DEFAULT 0",
    "ALTER TABLE collections ADD COLUMN IF NOT EXISTS andron_total INT DEFAULT 0",
    "ALTER TABLE collections ADD COLUMN IF NOT EXISTS beron_total INT DEFAULT 0"
];

foreach ($alters as $sql) {
    try {
        $pdo->exec($sql);
        echo "Executed: $sql <br>";
    } catch (PDOException $e) {
        echo "Error: " . $e->getMessage() . "<br>";
    }
}
echo "Database schema updated successfully.";
?>
