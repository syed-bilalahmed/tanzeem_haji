<?php
// =====================================================================
// SECURITY GUARD: This script resets the admin password.
// Only accessible from localhost OR with an explicit ADMIN_RESET_KEY env var.
// =====================================================================
$allowed_ips  = ['127.0.0.1', '::1'];
$secret_key   = getenv('ADMIN_RESET_KEY') ?: '';
$caller_ip    = $_SERVER['REMOTE_ADDR'] ?? '';
$provided_key = $_GET['key'] ?? '';
$is_proxied   = !empty($_SERVER['HTTP_X_FORWARDED_FOR'])
    || !empty($_SERVER['HTTP_X_REAL_IP'])
    || !empty($_SERVER['HTTP_X_VERCEL_FORWARDED_FOR'])
    || !empty($_SERVER['HTTP_FORWARDED']);
$is_cloud     = (getenv('VERCEL') !== false && getenv('VERCEL') !== '')
    || (getenv('RAILWAY_ENVIRONMENT') !== false && getenv('RAILWAY_ENVIRONMENT') !== '')
    || (getenv('DB_HOST') !== false && getenv('DB_HOST') !== '');

$ip_ok  = in_array($caller_ip, $allowed_ips, true) && !$is_proxied && !$is_cloud;
$key_ok = ($secret_key !== '' && hash_equals($secret_key, (string)$provided_key));

if (!$ip_ok && !$key_ok) {
    http_response_code(403);
    die("<div style='color:red;font-family:sans-serif;padding:40px;text-align:center;'><h2>403 Forbidden</h2><p>This page is restricted. Access is only allowed from localhost.</p></div>");
}

include 'config.php';

$username = 'admin';
$password = 'admin123';
$hashed = password_hash($password, PASSWORD_DEFAULT);

try {
    $check = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $check->execute([$username]);
    $exists = $check->fetch();

    if ($exists) {
        $stmt = $pdo->prepare("UPDATE users SET password = ?, role = 'admin' WHERE username = ?");
        $stmt->execute([$hashed, $username]);
        $msg = "ایڈمن کا پاس ورڈ کامیابی کے ساتھ ری سیٹ ہو گیا ہے۔ (Admin password updated successfully!)";
    } else {
        $stmt = $pdo->prepare("INSERT INTO users (username, password, role, permissions) VALUES (?, ?, 'admin', '')");
        $stmt->execute([$username, $hashed]);
        $msg = "نیا ایڈمن اکاؤنٹ کامیابی سے بن گیا ہے۔ (Admin account created successfully!)";
    }
} catch (Exception $e) {
    die("<div style='color:red; font-family:sans-serif; padding:20px;'>ایرر: " . $e->getMessage() . "</div>");
}
?>
<!DOCTYPE html>
<html lang="ur" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>ایڈمن پاس ورڈ ری سیٹ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Jameel+Noori+Nastaleeq&display=swap" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center" style="min-height: 100vh;">
    <div class="card shadow p-4 text-center" style="max-width: 450px; border-radius: 12px;">
        <div class="text-success mb-3" style="font-size: 50px;">✓</div>
        <h3 class="fw-bold mb-3" style="font-family: 'Jameel Noori Nastaleeq', serif;"><?php echo $msg; ?></h3>
        <div class="alert alert-info text-start" dir="ltr">
            <strong>Username:</strong> <code>admin</code><br>
            <strong>Password:</strong> <code>admin123</code>
        </div>
        <a href="login.php" class="btn btn-primary btn-lg w-100 fw-bold">اب لاگ ان کریں (Go to Login)</a>
    </div>
</body>
</html>
