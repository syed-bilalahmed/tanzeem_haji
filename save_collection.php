<?php
include 'config.php';
include 'auth_session.php';
if (!has_permission('collections_edit')) { die("Access Denied."); }
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    $date = $_POST['collection_date'];
    
    // Build SQL for Insert
    $columns = ['collection_date'];
    $placeholders = ['?'];
    $values = [$date];
    
    // Denominations
    $denoms = [5000, 1000, 500, 100, 50, 20, 10];
    $locations = ['darbar', 'andron', 'beron'];
    
    foreach ($locations as $loc) {
        // Collect Manual Total
        $total_key = $loc . '_total';
        $manual_total = isset($_POST[$total_key]) && $_POST[$total_key] !== '' ? $_POST[$total_key] : 0;
        $columns[] = $total_key;
        $placeholders[] = '?';
        $values[] = $manual_total;

        foreach ($denoms as $d) {
            $key = $loc . '_' . $d;
            $val = isset($_POST[$key]) && $_POST[$key] !== '' ? $_POST[$key] : 0;
            
            $columns[] = $key;
            $placeholders[] = '?';
            $values[] = $val;
        }
    }
    
    // Officials
    $officials = ['naib_saddar', 'general_secretary', 'joint_secretary', 'information_secretary'];
    foreach ($officials as $off) {
        $columns[] = $off;
        $placeholders[] = '?';
        $values[] = $_POST[$off] ?? '';
    }
    
    $sql = "INSERT INTO collections (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
    
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($values);
        header("Location: collections.php?msg=saved");
        exit;
    } catch(PDOException $e) {
        echo "Error: " . $e->getMessage();
    }
}
?>
