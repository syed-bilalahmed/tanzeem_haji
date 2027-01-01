<?php
// PHP 7.x Polyfills for string functions introduced in PHP 8.0
if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle) {
        return (string)$needle !== '' && strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with($haystack, $needle) {
        return (string)$needle === '' || substr($haystack, -strlen($needle)) === (string)$needle;
    }
}
if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle) {
        return (string)$needle === '' || strpos($haystack, $needle) !== false;
    }
}

if (!class_exists('TanzeemDbSessionHandler')) {
    class TanzeemDbSessionHandler implements SessionHandlerInterface {
        private $pdo;
        private $ensureFlag;
        public function __construct(PDO $pdo, string $ensureFlag = '') {
            $this->pdo = $pdo;
            $this->ensureFlag = $ensureFlag;
        }
        private function ensureTable(): void {
            try {
                $this->pdo->exec("CREATE TABLE IF NOT EXISTS tanzeem_sessions (
                    id VARCHAR(128) NOT NULL PRIMARY KEY,
                    data MEDIUMTEXT NOT NULL,
                    last_accessed INT UNSIGNED NOT NULL,
                    KEY idx_tanzeem_sessions_last_accessed (last_accessed)
                ) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
                if ($this->ensureFlag !== '') {
                    @file_put_contents($this->ensureFlag, (string)time());
                }
            } catch (PDOException $e) {}
        }
        public function open(string $path, string $name): bool {
            if ($this->ensureFlag === '' || !is_file($this->ensureFlag)) {
                $this->ensureTable();
            }
            return true;
        }
        public function close(): bool {
            return true;
        }
        public function read(string $id): string|false {
            try {
                $stmt = $this->pdo->prepare("SELECT data FROM tanzeem_sessions WHERE id = ? LIMIT 1");
                $stmt->execute([$id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return $row ? (string)$row['data'] : '';
            } catch (PDOException $e) {
                $this->ensureTable();
                return '';
            }
        }
        public function write(string $id, string $data): bool {
            try {
                $stmt = $this->pdo->prepare("INSERT INTO tanzeem_sessions (id, data, last_accessed) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE data = VALUES(data), last_accessed = VALUES(last_accessed)");
                return $stmt->execute([$id, $data, time()]);
            } catch (PDOException $e) {
                $this->ensureTable();
                try {
                    $stmt = $this->pdo->prepare("INSERT INTO tanzeem_sessions (id, data, last_accessed) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE data = VALUES(data), last_accessed = VALUES(last_accessed)");
                    return $stmt->execute([$id, $data, time()]);
                } catch (PDOException $e2) {
                    return false;
                }
            }
        }
        public function destroy(string $id): bool {
            try {
                $stmt = $this->pdo->prepare("DELETE FROM tanzeem_sessions WHERE id = ?");
                return $stmt->execute([$id]);
            } catch (PDOException $e) {
                return false;
            }
        }
        public function gc(int $max_lifetime): int|false {
            try {
                $stmt = $this->pdo->prepare("DELETE FROM tanzeem_sessions WHERE last_accessed < ?");
                $stmt->execute([time() - $max_lifetime]);
                return $stmt->rowCount();
            } catch (PDOException $e) {
                return 0;
            }
        }
    }
}

$host = getenv('DB_HOST') ?: (getenv('MYSQLHOST') ?: 'localhost');
$port = getenv('DB_PORT') ?: (getenv('MYSQLPORT') ?: '3306');
$dbname = getenv('DB_NAME') ?: (getenv('MYSQLDATABASE') ?: 'tanzeem_db');
$username = getenv('DB_USER') ?: (getenv('MYSQLUSER') ?: 'root');
$password = getenv('DB_PASS') !== false ? getenv('DB_PASS') : (getenv('MYSQLPASSWORD') !== false ? getenv('MYSQLPASSWORD') : '');
$use_ssl = in_array(strtolower((string)(getenv('DB_SSL') ?: '')), ['1', 'true', 'required', 'yes'], true);
$ssl_ca = getenv('DB_SSL_CA') ?: '';

$db_url = getenv('DB_URL') ?: (getenv('MYSQL_URL') ?: '');
if ($db_url !== '') {
    $parsed = parse_url($db_url);
    if ($parsed !== false && !empty($parsed['host'])) {
        $host = $parsed['host'];
        $port = !empty($parsed['port']) ? (string)$parsed['port'] : $port;
        $dbname = !empty($parsed['path']) ? ltrim($parsed['path'], '/') : $dbname;
        $username = isset($parsed['user']) ? urldecode($parsed['user']) : $username;
        $password = isset($parsed['pass']) ? urldecode($parsed['pass']) : $password;
        if (!empty($parsed['query']) && stripos($parsed['query'], 'ssl') !== false) {
            $use_ssl = true;
        }
    }
}

$is_cloud_env = (getenv('VERCEL') !== false || getenv('VERCEL_ENV') !== false || getenv('RAILWAY_ENVIRONMENT') !== false || getenv('DB_SESSION_STORAGE') === '1');
$is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

if ($is_cloud_env && ($host === 'localhost' || $host === '127.0.0.1') && getenv('DB_HOST') === false && getenv('MYSQLHOST') === false && $db_url === '') {
    http_response_code(503);
    die("<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>Tanzeem Setup Needed</title></head><body style='font-family:Arial,sans-serif;background:#f8fafc;padding:40px;text-align:center;'><div style='max-width:560px;margin:0 auto;background:#fff;border:1px solid #cbd5e1;border-radius:14px;padding:28px;box-shadow:0 4px 18px rgba(0,0,0,0.06);'><h2 style='color:#0f172a;margin-top:0;'>Cloud MySQL Not Configured Yet</h2><p style='color:#475569;line-height:1.6;'>The Tanzeem web container is running, but database environment variables are missing. Add <code>DB_HOST</code>, <code>DB_PORT</code>, <code>DB_NAME</code>, <code>DB_USER</code>, <code>DB_PASS</code> (and <code>DB_SSL=1</code> if using TLS like TiDB Cloud) in your hosting Environment Variables.</p></div></body></html>");
}

try {
    $pdo_options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ];
    if ($use_ssl || $ssl_ca !== '') {
        if ($ssl_ca !== '' && file_exists($ssl_ca)) {
            $pdo_options[PDO::MYSQL_ATTR_SSL_CA] = $ssl_ca;
        } elseif (file_exists('/etc/ssl/certs/ca-certificates.crt')) {
            $pdo_options[PDO::MYSQL_ATTR_SSL_CA] = '/etc/ssl/certs/ca-certificates.crt';
        }
        $pdo_options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }

    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $username, $password, $pdo_options);
    try {
        // Combine utf8mb4 + sql_mode normalization into a single round-trip per connection
        $pdo->exec("SET NAMES utf8mb4, SESSION sql_mode = (SELECT REPLACE(REPLACE(@@sql_mode, 'NO_ZERO_DATE', ''), 'NO_ZERO_IN_DATE', ''))");
    } catch (PDOException $e_mode) {
        try {
            $pdo->exec("SET NAMES utf8mb4");
        } catch (PDOException $e_names) {}
    }

    $boot_key = md5(__FILE__ . '|' . $host . '|' . $dbname . '|' . (string)@filemtime(__FILE__));
    $sess_cache_file = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'tanzeem_sess_' . $boot_key . '.ok';
    $schema_cache_file = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'tanzeem_boot_' . $boot_key . '.ok';

    if (session_status() === PHP_SESSION_NONE) {
        if (getenv('VERCEL') !== false || getenv('VERCEL_ENV') !== false || getenv('DB_SESSION_STORAGE') === '1') {
            session_set_save_handler(new TanzeemDbSessionHandler($pdo, $sess_cache_file), true);
        }
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            session_set_cookie_params([
                'lifetime' => $params['lifetime'],
                'path' => $params['path'] ?? '/',
                'domain' => $params['domain'] ?? '',
                'secure' => $is_https,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }
        session_start();
    }

    include_once __DIR__ . '/finance_helper.php';

    // Run one-time auto-setup & DDL schema checks once per container/server boot to avoid ~15 DDL round-trips on every hit
    if (!is_file($schema_cache_file)) {
    // Auto-Setup Check (For Plug & Play)
    // We check if 'users' table exists. If not, we assume it's a fresh install.
    try {
        $check = $pdo->query("SELECT 1 FROM users LIMIT 1");
        // Migration: Ensure role column in users table supports all roles (not restricted to ENUM('admin','user'))
        try {
            $pdo->exec("ALTER TABLE users MODIFY COLUMN role VARCHAR(50) NOT NULL DEFAULT 'user'");
            $pdo->exec("ALTER TABLE users MODIFY COLUMN permissions TEXT DEFAULT NULL");
        } catch (PDOException $e_col) {
            // Ignore if already modified or restricted
        }

        // ---- Schema Version Guard: run index migrations only ONCE ----
        // We use a lightweight approach: check if a known index exists before adding it.
        // This runs a fast INFORMATION_SCHEMA query (cached by MySQL) instead of DDL on every hit.
        static $indexes_checked = false;
        if (!$indexes_checked) {
            $indexes_checked = true;
            try {
                // Index: funeral_records(year) — critical for per-year lookups
                $idx_check = $pdo->query(
                    "SELECT COUNT(*) FROM information_schema.STATISTICS "
                    . "WHERE table_schema = DATABASE() AND table_name = 'funeral_records' AND index_name = 'idx_funeral_year'"
                )->fetchColumn();
                if (!$idx_check) {
                    $pdo->exec("ALTER TABLE funeral_records ADD INDEX idx_funeral_year (year)");
                }

                // Index: funeral_records(death_date) — for ORDER BY and date filters
                $idx_check2 = $pdo->query(
                    "SELECT COUNT(*) FROM information_schema.STATISTICS "
                    . "WHERE table_schema = DATABASE() AND table_name = 'funeral_records' AND index_name = 'idx_funeral_death_date'"
                )->fetchColumn();
                if (!$idx_check2) {
                    $pdo->exec("ALTER TABLE funeral_records ADD INDEX idx_funeral_death_date (death_date)");
                }

                // Index: users(username) — login query uses LOWER(username)
                $idx_check3 = $pdo->query(
                    "SELECT COUNT(*) FROM information_schema.STATISTICS "
                    . "WHERE table_schema = DATABASE() AND table_name = 'users' AND index_name = 'idx_users_username'"
                )->fetchColumn();
                if (!$idx_check3) {
                    $pdo->exec("ALTER TABLE users ADD INDEX idx_users_username (username)");
                }

                // Index: incomes(category, income_date) composite — for category + month queries
                $idx_check4 = $pdo->query(
                    "SELECT COUNT(*) FROM information_schema.STATISTICS "
                    . "WHERE table_schema = DATABASE() AND table_name = 'incomes' AND index_name = 'idx_incomes_cat_date'"
                )->fetchColumn();
                if (!$idx_check4) {
                    $pdo->exec("ALTER TABLE incomes ADD INDEX idx_incomes_cat_date (category, income_date)");
                }
            } catch (PDOException $e_idx) {
                // Ignore index creation errors (table may not exist yet)
            }
        }
    } catch (PDOException $e) {
        // Table doesn't exist, run setup scripts
        include 'setup_tables.php'; // Creates tables + admin user
        include 'setup_settings.php'; // Creates settings + default content
    }

    // Migration: Create signature_members table if not exists
    $pdo->exec("CREATE TABLE IF NOT EXISTS signature_members (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name_ur VARCHAR(255) NOT NULL,
        name_en VARCHAR(255) DEFAULT '',
        role_ur VARCHAR(255) DEFAULT '',
        role_en VARCHAR(255) DEFAULT '',
        role_key VARCHAR(50) DEFAULT '',
        member_type ENUM('cabinet', 'qoum') NOT NULL,
        status ENUM('active', 'inactive') DEFAULT 'active',
        sort_order INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

    // Migration: Ensure collections table has all cabinet official signature columns
    try {
        $pdo->exec("ALTER TABLE collections ADD COLUMN sadr VARCHAR(255) DEFAULT ''");
    } catch (PDOException $e_col) {}
    try {
        $pdo->exec("ALTER TABLE collections ADD COLUMN finance_secretary VARCHAR(255) DEFAULT ''");
    } catch (PDOException $e_col) {}
    try {
        $pdo->exec("ALTER TABLE notices ADD COLUMN footer_text TEXT DEFAULT NULL");
    } catch (PDOException $e_col) {}
    try {
        $pdo->exec("ALTER TABLE notices ADD COLUMN developer_credit VARCHAR(255) DEFAULT 'Developed by: Syed Bilal Ahmed'");
    } catch (PDOException $e_col) {}

    // Populate default active signature members if table is completely empty
    $check_sig = $pdo->query("SELECT COUNT(*) FROM signature_members")->fetchColumn();
    if ($check_sig == 0) {
        $default_sigs = [
            // Cabinet Roles (seeded with empty names for default fallback)
            ['', '', 'صدر تنظیم', 'President', 'sadr', 'cabinet', 1],
            ['', '', 'نائب صدر', 'Vice President', 'naibsadr', 'cabinet', 2],
            ['', '', 'جنرل سیکریٹری', 'General Secretary', 'gensec', 'cabinet', 3],
            ['', '', 'جوائنٹ سیکرٹری', 'Joint Secretary', 'joint', 'cabinet', 4],
            ['', '', 'فنانس سیکرٹری', 'Finance Secretary', 'finance', 'cabinet', 5],
            ['', '', 'انفارمیشن سیکرٹری', 'Information Secretary', 'info', 'cabinet', 6],
            
            // Qoum Members (seeded with actual previous static values)
            ['سید فواد حسین شاہ', 'Syed Fawad Hussain Shah', 'ممبر', 'Member', 'qoum_member', 'qoum', 1],
            ['سید حارث شاہ', 'Syed Haris Shah', 'ممبر', 'Member', 'qoum_member', 'qoum', 2],
            ['محمد کامل شاہ', 'Muhammad Kamil Shah', 'ممبر', 'Member', 'qoum_member', 'qoum', 3],
            ['سید عافیت حسین شاہ', 'Syed Afiat Hussain Shah', 'ممبر', 'Member', 'qoum_member', 'qoum', 4]
        ];
        
        $stmt_ins = $pdo->prepare("INSERT INTO signature_members (name_ur, name_en, role_ur, role_en, role_key, member_type, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($default_sigs as $ds) {
            $stmt_ins->execute($ds);
        }
    }

    // Cleanup any empty future months (Carry Over only, no other incomes/expenses) to prevent database clutter
    try {
        $sys_month = intval(date('m'));
        $sys_year = intval(date('Y'));
        $sys_time_val = $sys_year * 12 + $sys_month;
        
        $stmt_clean = $pdo->query("SELECT DISTINCT MONTH(income_date) as m, YEAR(income_date) as y FROM incomes WHERE category = 'Carry Over'");
        $rows_clean = $stmt_clean->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows_clean as $row) {
            $clean_m = intval($row['m']);
            $clean_y = intval($row['y']);
            $clean_time = $clean_y * 12 + $clean_m;
            // Only clean up months that are strictly after the current system month/year (July 2026)
            if ($clean_time <= $sys_time_val) {
                continue;
            }
            
            // Check if there are other incomes/expenses
            $chk_inc = $pdo->prepare("SELECT COUNT(*) FROM incomes WHERE MONTH(income_date) = ? AND YEAR(income_date) = ? AND category != 'Carry Over'");
            $chk_inc->execute([$clean_m, $clean_y]);
            $inc_count = $chk_inc->fetchColumn();

            $chk_exp = $pdo->prepare("SELECT COUNT(*) FROM expenses WHERE MONTH(expense_date) = ? AND YEAR(expense_date) = ?");
            $chk_exp->execute([$clean_m, $clean_y]);
            $exp_count = $chk_exp->fetchColumn();

            if ($inc_count == 0 && $exp_count == 0) {
                $del = $pdo->prepare("DELETE FROM incomes WHERE MONTH(income_date) = ? AND YEAR(income_date) = ? AND category = 'Carry Over'");
                $del->execute([$clean_m, $clean_y]);
            }
        }
    } catch (PDOException $ex) {
        // Ignore if database/tables are not fully setup
    }
    @file_put_contents($schema_cache_file, (string)time());
    } // end one-time container schema guard

} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
?>
