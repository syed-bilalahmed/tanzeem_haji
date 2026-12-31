<?php
/**
 * Auto-Setup: Creates all required tables for a fresh install.
 * Called from config.php when 'users' table is not found.
 */

// 1. Users Table
$pdo->exec("CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL DEFAULT 'user',
    permissions TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 2. Collections Table
$pdo->exec("CREATE TABLE IF NOT EXISTS collections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    collection_date DATE NOT NULL,
    darbar_5000 INT DEFAULT 0, darbar_1000 INT DEFAULT 0, darbar_500 INT DEFAULT 0,
    darbar_100 INT DEFAULT 0, darbar_50 INT DEFAULT 0, darbar_20 INT DEFAULT 0, darbar_10 INT DEFAULT 0,
    darbar_total INT DEFAULT 0,
    andron_5000 INT DEFAULT 0, andron_1000 INT DEFAULT 0, andron_500 INT DEFAULT 0,
    andron_100 INT DEFAULT 0, andron_50 INT DEFAULT 0, andron_20 INT DEFAULT 0, andron_10 INT DEFAULT 0,
    andron_total INT DEFAULT 0,
    beron_5000 INT DEFAULT 0, beron_1000 INT DEFAULT 0, beron_500 INT DEFAULT 0,
    beron_100 INT DEFAULT 0, beron_50 INT DEFAULT 0, beron_20 INT DEFAULT 0, beron_10 INT DEFAULT 0,
    beron_total INT DEFAULT 0,
    naib_saddar VARCHAR(255) DEFAULT '',
    general_secretary VARCHAR(255) DEFAULT '',
    joint_secretary VARCHAR(255) DEFAULT '',
    information_secretary VARCHAR(255) DEFAULT '',
    sadr VARCHAR(255) DEFAULT '',
    finance_secretary VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_collections_collection_date (collection_date)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 3. Incomes Table
$pdo->exec("CREATE TABLE IF NOT EXISTS incomes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    income_date DATE NOT NULL,
    title VARCHAR(255) NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    dargah_fund DECIMAL(10, 2) DEFAULT 0,
    qabristan_fund DECIMAL(10, 2) DEFAULT 0,
    masjid_fund DECIMAL(10, 2) DEFAULT 0,
    urs_fund DECIMAL(10, 2) DEFAULT 0,
    category VARCHAR(255) DEFAULT '',
    is_fixed TINYINT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_incomes_income_date (income_date),
    KEY idx_incomes_category (category)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 4. Expenses Table
$pdo->exec("CREATE TABLE IF NOT EXISTS expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    expense_date DATE NOT NULL,
    title VARCHAR(255) NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    dargah_fund DECIMAL(10, 2) DEFAULT 0,
    qabristan_fund DECIMAL(10, 2) DEFAULT 0,
    masjid_fund DECIMAL(10, 2) DEFAULT 0,
    urs_fund DECIMAL(10, 2) DEFAULT 0,
    category VARCHAR(255) DEFAULT '',
    is_fixed TINYINT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_expenses_expense_date (expense_date),
    KEY idx_expenses_category (category)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 5. Notices Table
$pdo->exec("CREATE TABLE IF NOT EXISTS notices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    notice_date DATE NOT NULL,
    lang VARCHAR(10) DEFAULT 'ur',
    topic VARCHAR(255) NOT NULL,
    details TEXT,
    signatures VARCHAR(50) DEFAULT 'sadr_only',
    footer_text TEXT DEFAULT NULL,
    developer_credit VARCHAR(255) DEFAULT 'Developed by: Syed Bilal Ahmed',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 6. Salary Employees Table
$pdo->exec("CREATE TABLE IF NOT EXISTS salary_employees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    designation VARCHAR(255) DEFAULT '',
    default_amount DECIMAL(10, 2) DEFAULT 0,
    phone VARCHAR(50) DEFAULT '',
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 7. Salary Templates Table
$pdo->exec("CREATE TABLE IF NOT EXISTS salary_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    template_text TEXT,
    is_default TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 8. Salary Payments Table
$pdo->exec("CREATE TABLE IF NOT EXISTS salary_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT DEFAULT NULL,
    payment_month VARCHAR(50) NOT NULL,
    payment_year INT NOT NULL,
    amount DECIMAL(10, 2) DEFAULT 0,
    details_text TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_salary_payments_month_year (payment_year, payment_month),
    FOREIGN KEY (employee_id) REFERENCES salary_employees(id) ON DELETE SET NULL
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 9. Renters Table
$pdo->exec("CREATE TABLE IF NOT EXISTS renters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    shop_no VARCHAR(50) DEFAULT '',
    shop_name VARCHAR(255) DEFAULT '',
    shopkeeper_name VARCHAR(255) DEFAULT '',
    monthly_rent DECIMAL(10,2) DEFAULT 0,
    phone VARCHAR(50) DEFAULT '',
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 10. Rent Collections Table
$pdo->exec("CREATE TABLE IF NOT EXISTS rent_collections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    renter_id INT NOT NULL,
    receipt_date DATE NOT NULL,
    receipt_no VARCHAR(100) DEFAULT '',
    month_from VARCHAR(100) NOT NULL,
    month_to VARCHAR(100) DEFAULT '',
    monthly_rent DECIMAL(10,2) DEFAULT 0,
    arrears DECIMAL(10,2) DEFAULT 0,
    total_amount DECIMAL(10,2) DEFAULT 0,
    amount_received DECIMAL(10,2) DEFAULT 0,
    remaining_balance DECIMAL(10,2) DEFAULT 0,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_rent_collections_receipt_date (receipt_date),
    FOREIGN KEY (renter_id) REFERENCES renters(id) ON DELETE CASCADE
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 11. Funeral Records Table
$pdo->exec("CREATE TABLE IF NOT EXISTS funeral_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    year INT NOT NULL,
    name VARCHAR(255),
    death_date DATE,
    place VARCHAR(255),
    kafan_kit VARCHAR(50),
    digging DECIMAL(10,2) DEFAULT 0,
    tea DECIMAL(10,2) DEFAULT 0,
    truck DECIMAL(10,2) DEFAULT 0,
    other DECIMAL(10,2) DEFAULT 0,
    ret_digging DECIMAL(10,2) DEFAULT 0,
    ret_tea DECIMAL(10,2) DEFAULT 0,
    ret_truck DECIMAL(10,2) DEFAULT 0,
    ret_other DECIMAL(10,2) DEFAULT 0,
    is_returned TINYINT DEFAULT 0,
    remarks TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_funeral_records_year (year),
    KEY idx_funeral_records_death_date (death_date)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 12. Funeral Year Summary Table
$pdo->exec("CREATE TABLE IF NOT EXISTS funeral_year_summary (
    year INT PRIMARY KEY,
    ret_digging DECIMAL(10,2) DEFAULT 0,
    ret_tea DECIMAL(10,2) DEFAULT 0,
    ret_truck DECIMAL(10,2) DEFAULT 0,
    ret_other DECIMAL(10,2) DEFAULT 0
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 13. Settings Table
$pdo->exec("CREATE TABLE IF NOT EXISTS settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 14. Office Bearers Table
$pdo->exec("CREATE TABLE IF NOT EXISTS office_bearers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name_ur VARCHAR(255) NOT NULL,
    name_en VARCHAR(255) DEFAULT '',
    khail_ur VARCHAR(255) DEFAULT '',
    khail_en VARCHAR(255) DEFAULT '',
    role_ur VARCHAR(255) DEFAULT '',
    role_en VARCHAR(255) DEFAULT '',
    term_start VARCHAR(50) DEFAULT '',
    term_end VARCHAR(50) DEFAULT '',
    status ENUM('active', 'past') DEFAULT 'active',
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 15. Shajra (Family Tree) Nodes Table
$pdo->exec("CREATE TABLE IF NOT EXISTS shajra_nodes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    parent_id INT DEFAULT NULL,
    name_ur VARCHAR(255) NOT NULL,
    name_en VARCHAR(255) DEFAULT '',
    title_ur VARCHAR(255) DEFAULT '',
    title_en VARCHAR(255) DEFAULT '',
    khail_ur VARCHAR(255) DEFAULT '',
    khail_en VARCHAR(255) DEFAULT '',
    sort_order INT DEFAULT 0,
    is_main_node TINYINT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES shajra_nodes(id) ON DELETE SET NULL
) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// 16. Signature Members Table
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

// Populate default active signature members
$check_sig = $pdo->query("SELECT COUNT(*) FROM signature_members")->fetchColumn();
if ($check_sig == 0) {
    $default_sigs = [
        ['', '', 'صدر تنظیم', 'President', 'sadr', 'cabinet', 1],
        ['', '', 'نائب صدر', 'Vice President', 'naibsadr', 'cabinet', 2],
        ['', '', 'جنرل سیکریٹری', 'General Secretary', 'gensec', 'cabinet', 3],
        ['', '', 'جوائنٹ سیکرٹری', 'Joint Secretary', 'joint', 'cabinet', 4],
        ['', '', 'فنانس سیکرٹری', 'Finance Secretary', 'finance', 'cabinet', 5],
        ['', '', 'انفارمیشن سیکرٹری', 'Information Secretary', 'info', 'cabinet', 6],
        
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

// Create default admin user (admin / admin123)
$admin_check = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
if ($admin_check == 0) {
    $hashed = password_hash('admin123', PASSWORD_DEFAULT);
    $pdo->exec("INSERT INTO users (username, password, role, permissions) VALUES ('admin', '$hashed', 'admin', '')");
}
?>
