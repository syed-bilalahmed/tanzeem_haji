<?php
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect to login if user session does not exist
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Inactivity Session Timeout (2 hours = 7200 seconds)
$max_idle_time = 7200;
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $max_idle_time)) {
    session_unset();
    session_destroy();
    header("Location: login.php?msg=session_expired");
    exit();
}
$_SESSION['last_activity'] = time();

// Dynamically refresh user role and permissions from database
global $pdo;
if (isset($pdo)) {
    try {
        $stmt = $pdo->prepare("SELECT username, role, permissions FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($u) {
            $_SESSION['username'] = $u['username'];
            $_SESSION['role'] = $u['role'] ?? 'user';
            $_SESSION['permissions'] = $u['permissions'] ?? '';
        } else {
            // User account deleted or disabled
            session_unset();
            session_destroy();
            header("Location: login.php?msg=account_disabled");
            exit();
        }
    } catch (PDOException $e) {
        // If DB query fails temporarily, rely on existing session variables
    }
}

require_once __DIR__ . '/access_helper.php';
?>
