<?php
include 'config.php';
include 'auth_session.php';

// Admin only
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    die("Access Denied.");
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['sql_file'])) {
    $file = $_FILES['sql_file'];

    // Validate file
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "فائل اپ لوڈ میں خرابی ہوئی۔ (File upload error.)";
    } elseif (pathinfo($file['name'], PATHINFO_EXTENSION) !== 'sql') {
        $error = "صرف .sql فائلیں قبول ہیں۔ (Only .sql files are accepted.)";
    } elseif ($file['size'] > 50 * 1024 * 1024) { // 50MB limit
        $error = "فائل سائز 50MB سے زیادہ ہے۔ (File exceeds 50MB limit.)";
    } else {
        $sql_content = file_get_contents($file['tmp_name']);

        if (empty(trim($sql_content))) {
            $error = "فائل خالی ہے۔ (File is empty.)";
        } else {
            try {
                // Disable foreign key checks during import
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

                // Split SQL into individual statements
                $statements = array_filter(
                    array_map('trim', explode(";\n", $sql_content)),
                    function ($s) { return !empty($s) && $s !== "\r"; }
                );

                $count = 0;
                foreach ($statements as $stmt) {
                    $stmt = trim($stmt);
                    if (empty($stmt) || $stmt === ';') continue;

                    // Skip comments and MySQL variable assignments
                    if (strpos($stmt, '--') === 0 || strpos($stmt, '/*') === 0) continue;

                    try {
                        $pdo->exec($stmt);
                        $count++;
                    } catch (PDOException $e) {
                        // Continue on individual statement errors (DROP TABLE if not exists, etc.)
                        // Log or skip non-critical errors
                    }
                }

                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

                $message = "ریسٹور کامیاب! $count اسٹیٹمنٹس ایکسیکیوٹ ہوئے۔ (Restore successful! $count statements executed.)";
            } catch (Exception $e) {
                $error = "ریسٹور میں خرابی: " . htmlspecialchars($e->getMessage());
            }
        }
    }
}

include 'header.php';
?>

<div class="card" style="margin:20px; max-width: 700px;">
    <h2 class="section-title"><i class="fas fa-trash-restore"></i> ریسٹور بیک اپ (Restore Backup)</h2>

    <?php if ($message): ?>
        <div class="alert alert-success"><?php echo $message; ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i>
        <strong>خبردار!</strong> ریسٹور کرنے سے موجودہ ڈیٹا اوور رائٹ ہو سکتا ہے۔ پہلے بیک اپ لے لیں۔
        <br>
        <strong>Warning!</strong> Restoring may overwrite existing data. Take a backup first.
    </div>

    <form method="POST" enctype="multipart/form-data" onsubmit="return confirm('کیا آپ واقعی ریسٹور کرنا چاہتے ہیں؟ موجودہ ڈیٹا اوور رائٹ ہو سکتا ہے۔\n\nAre you sure you want to restore? Existing data may be overwritten.');">
        <div class="mb-3">
            <label class="form-label fw-bold">.sql بیک اپ فائل منتخب کریں (Select .sql backup file):</label>
            <input type="file" name="sql_file" class="form-control" accept=".sql" required>
            <small class="text-muted">زیادہ سے زیادہ سائز: 50MB (Max size: 50MB)</small>
        </div>
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-danger"><i class="fas fa-upload"></i> ریسٹور شروع کریں (Start Restore)</button>
            <a href="backup.php" class="btn btn-success"><i class="fas fa-download"></i> پہلے بیک اپ لیں (Backup First)</a>
        </div>
    </form>
</div>

<?php include 'footer.php'; ?>
