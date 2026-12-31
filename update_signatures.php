<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth_session.php';
require_once __DIR__ . '/access_helper.php';

// Only admins can run system migrations
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    die("<div style='text-align:center; margin-top:50px; font-family:Arial;'>Access Denied. Admins only.</div>");
}

$logs = [];

try {
    // 1. Ensure signature_members table exists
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
    $logs[] = "✅ دستخط ممبران کا ٹیبل (signature_members) چیک اور تیار کر لیا گیا۔";

    // 2. Sync / Ensure Cabinet Roles exist
    $cabinet_roles = [
        ['role_key' => 'sadr', 'role_ur' => 'صدر تنظیم', 'role_en' => 'President', 'sort_order' => 1],
        ['role_key' => 'naibsadr', 'role_ur' => 'نائب صدر', 'role_en' => 'Vice President', 'sort_order' => 2],
        ['role_key' => 'gensec', 'role_ur' => 'جنرل سیکریٹری', 'role_en' => 'General Secretary', 'sort_order' => 3],
        ['role_key' => 'joint', 'role_ur' => 'جوائنٹ سیکرٹری', 'role_en' => 'Joint Secretary', 'sort_order' => 4],
        ['role_key' => 'finance', 'role_ur' => 'فنانس سیکرٹری', 'role_en' => 'Finance Secretary', 'sort_order' => 5],
        ['role_key' => 'info', 'role_ur' => 'انفارمیشن سیکرٹری', 'role_en' => 'Information Secretary', 'sort_order' => 6],
    ];

    foreach ($cabinet_roles as $cr) {
        $stmt = $pdo->prepare("SELECT id FROM signature_members WHERE member_type = 'cabinet' AND role_key = ?");
        $stmt->execute([$cr['role_key']]);
        if (!$stmt->fetch()) {
            $ins = $pdo->prepare("INSERT INTO signature_members (name_ur, name_en, role_ur, role_en, role_key, member_type, status, sort_order) VALUES ('', '', ?, ?, ?, 'cabinet', 'active', ?)");
            $ins->execute([$cr['role_ur'], $cr['role_en'], $cr['role_key'], $cr['sort_order']]);
            $logs[] = "➕ کابینہ کردار شامل کیا گیا: {$cr['role_ur']} ({$cr['role_en']})";
        }
    }

    // 3. Populate default Qaum members if none exist
    $check_qoum = $pdo->query("SELECT COUNT(*) FROM signature_members WHERE member_type = 'qoum'")->fetchColumn();
    if ($check_qoum == 0) {
        $default_qoum = [
            ['سید فواد حسین شاہ', 'Syed Fawad Hussain Shah', 'ممبر', 'Member', 'qoum_member', 1],
            ['سید حارث شاہ', 'Syed Haris Shah', 'ممبر', 'Member', 'qoum_member', 2],
            ['محمد کامل شاہ', 'Muhammad Kamil Shah', 'ممبر', 'Member', 'qoum_member', 3],
            ['سید عافیت حسین شاہ', 'Syed Afiat Hussain Shah', 'ممبر', 'Member', 'qoum_member', 4]
        ];
        $stmt_ins = $pdo->prepare("INSERT INTO signature_members (name_ur, name_en, role_ur, role_en, role_key, member_type, status, sort_order) VALUES (?, ?, ?, ?, ?, 'qoum', 'active', ?)");
        foreach ($default_qoum as $dq) {
            $stmt_ins->execute([$dq[0], $dq[1], $dq[2], $dq[3], $dq[4], $dq[5]]);
        }
        $logs[] = "👥 قوم کے بنیادی ممبران کی فہرست شامل کر دی گئی۔";
    }

    // 4. Update and clean up notices signature settings
    $updated_notices = $pdo->exec("UPDATE notices SET signatures = 'sadr_members' WHERE signatures IN ('sadr_gensec_members', 'sadr_finance_members', 'sadr_naibsadr_members', 'sadr_joint_members', 'sadr_info_members')");
    if ($updated_notices !== false && $updated_notices > 0) {
        $logs[] = "🔄 کل {$updated_notices} نوٹسز کی پرانی سگنیچر سیٹنگز کو 'صدر اور قوم کے ممبران' پر منتقل کر دیا گیا۔";
    } else {
        $logs[] = "✨ تمام موجودہ نوٹسز کی سیٹنگز پہلے سے درست ہیں۔";
    }

} catch (Exception $e) {
    $error_msg = $e->getMessage();
}

include 'header.php';
?>

<div class="container py-4" dir="rtl">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-success text-white py-3">
            <h4 class="mb-0"><i class="fas fa-check-circle me-2"></i> دستخط و سگنیچر سیٹنگز کا آٹومیٹک سکرپٹ (Signatures Setup Complete)</h4>
        </div>
        <div class="card-body p-4">
            <?php if (isset($error_msg)): ?>
                <div class="alert alert-danger">
                    <strong>خرابی پیش آئی:</strong> <?php echo htmlspecialchars($error_msg); ?>
                </div>
            <?php else: ?>
                <div class="alert alert-success">
                    <h5 class="alert-heading fw-bold mb-2">کامیابی! سسٹم کی تمام سگنیچر سیٹنگز اور ڈیٹا بیس کو اپ ڈیٹ کر دیا گیا ہے۔</h5>
                    <p class="mb-0">اب آپ کے نوٹسز اور کلیکشن میں دستخط بالکل شفاف، منظم اور آسان لسٹ میں دستیاب ہیں۔</p>
                </div>

                <h5 class="fw-bold mt-4 mb-3 border-bottom pb-2">سکرپٹ کی تفصیلات (Execution Summary):</h5>
                <ul class="list-group mb-4 text-start" dir="rtl">
                    <?php foreach ($logs as $log): ?>
                        <li class="list-group-item d-flex align-items-center">
                            <span class="fs-6"><?php echo $log; ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <div class="card bg-light p-3 mb-4">
                    <h6 class="fw-bold text-primary mb-2">نیا اور آسان لسٹ فارمیٹ (Active Options):</h6>
                    <ol class="mb-0 pe-3">
                        <li><strong>کوئی دستخط نہیں (No Signature)</strong></li>
                        <li><strong>صرف صدر (President Only)</strong></li>
                        <li><strong>صدر اور نائب صدر (President & VP)</strong></li>
                        <li><strong>صدر اور جنرل سیکرٹری (President & General Sec)</strong></li>
                        <li><strong>صدر اور جوائنٹ سیکرٹری (President & Joint Sec)</strong></li>
                        <li><strong>صدر اور فنانس سیکرٹری (President & Finance Sec)</strong></li>
                        <li><strong>صدر اور انفارمیشن سیکرٹری (President & Info Sec)</strong></li>
                        <li><strong>صدر اور قوم کے ممبران (President & Qaum Member Table)</strong> — <em>(صرف ایک واحد مشترکہ قوم ٹیبل آپشن)</em></li>
                        <li><strong>صرف قوم کے ممبران (Qaum Members Only)</strong></li>
                    </ol>
                </div>

                <div class="d-flex flex-wrap gap-2 justify-content-end mt-4">
                    <a href="admin_signature_members.php" class="btn btn-primary"><i class="fas fa-signature me-1"></i> دستخط ممبران مینجمنٹ</a>
                    <a href="print_collection_manual.php" class="btn btn-info text-white"><i class="fas fa-file-invoice me-1"></i> چندہ مینوئل رسید</a>
                    <a href="add_notice.php" class="btn btn-success"><i class="fas fa-bullhorn me-1"></i> نیا نوٹس لکھیں</a>
                    <a href="dashboard.php" class="btn btn-secondary"><i class="fas fa-home me-1"></i> ڈیش بورڈ</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
