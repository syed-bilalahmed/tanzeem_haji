<?php
include 'config.php';
include_once 'auth_session.php';
require_once __DIR__ . '/ai_scanner_helper.php';

$isAiAjax = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'ai_scan_collection');

if (!has_permission('collections_edit')) {
    if ($isAiAjax) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Access Denied. آپ کو چندہ اندراج کا اختیار نہیں ہے۔'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have edit permissions for collections.</div>");
}

if (empty($_SESSION['collection_ai_csrf'])) {
    $_SESSION['collection_ai_csrf'] = bin2hex(random_bytes(32));
}
$collectionAiCsrf = $_SESSION['collection_ai_csrf'];

if ($isAiAjax) {
    header('Content-Type: application/json; charset=utf-8');
    $submittedToken = (string)($_POST['csrf_token'] ?? '');
    if ($submittedToken === '' || !hash_equals($collectionAiCsrf, $submittedToken)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'سیکیورٹی ٹوکن غلط ہے یا سیشن ختم ہو گیا ہے۔ براہِ کرم صفحہ ری فریش کریں۔'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $resolved = tanzeem_ai_resolve_key($pdo);
    if ($resolved['key'] === '') {
        echo json_encode(['ok' => false, 'error' => 'Gemini API Key سیٹ نہیں ہے۔ براہِ کرم Admin Settings یا AI اسکین پیج پر API Key محفوظ کریں۔'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $imgCheck = tanzeem_ai_decode_image_payload((string)($_POST['image_data'] ?? ''), (string)($_POST['mime_type'] ?? 'image/jpeg'));
    if (empty($imgCheck['ok'])) {
        echo json_encode($imgCheck, JSON_UNESCAPED_UNICODE);
        exit;
    }

    $scanRes = tanzeem_ai_scan_collection($resolved['key'], $imgCheck['base64'], $imgCheck['mime_type'], [
        'target_box' => (string)($_POST['target_box'] ?? 'auto'),
        'resolution' => (string)($_POST['resolution'] ?? 'high'),
    ]);
    echo json_encode($scanRes, JSON_UNESCAPED_UNICODE);
    exit;
}

$aiKeyStatus = tanzeem_ai_key_status($pdo);
include 'header.php';

// Fetch Cabinet Members from Database
$sigs = [];
try {
    $stmt = $pdo->query("SELECT role_key, name_ur, name_en FROM signature_members WHERE member_type = 'cabinet' AND status = 'active'");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $sigs[$row['role_key']] = ($row['name_ur'] ?? '') !== '' ? $row['name_ur'] : ($row['name_en'] ?? '');
    }
} catch (PDOException $e) {
    // Ignore fallback
}

$denominations = [5000, 1000, 500, 100, 50, 20, 10];

$collection_boxes = [
    [
        'key'      => 'darbar',
        'title_ur' => 'دربار معہ',
        'title_en' => 'Darbar Shrine Box',
        'icon'     => 'fa-mosque',
        'theme'    => 'emerald',
    ],
    [
        'key'      => 'beron',
        'title_ur' => 'مسجد بیرون',
        'title_en' => 'Outer Mosque Box',
        'icon'     => 'fa-hand-holding-heart',
        'theme'    => 'amber',
    ],
    [
        'key'      => 'andron',
        'title_ur' => 'مسجد اندرون',
        'title_en' => 'Inner Mosque Box',
        'icon'     => 'fa-kaaba',
        'theme'    => 'indigo',
    ],
];

$official_fields = [
    ['name' => 'sadr',                  'key' => 'sadr',     'label' => 'صدر تنظیم (President)',                  'default' => 'Col Kamil Shah ( R )',     'highlight' => true,  'icon' => 'fa-user-tie'],
    ['name' => 'finance_secretary',     'key' => 'finance',  'label' => 'فنانس سیکرٹری (Finance Secretary)',      'default' => 'Syed Afiat Hussain Shah',  'highlight' => true,  'icon' => 'fa-coins'],
    ['name' => 'naib_saddar',           'key' => 'naibsadr', 'label' => 'نائب صدر (Vice President)',             'default' => 'Syed Amjid Ali Shah',      'highlight' => false, 'icon' => 'fa-user-check'],
    ['name' => 'general_secretary',     'key' => 'gensec',   'label' => 'جنرل سیکرٹری (General Secretary)',      'default' => 'Syed Waqar Shah',          'highlight' => false, 'icon' => 'fa-file-signature'],
    ['name' => 'joint_secretary',       'key' => 'joint',    'label' => 'جوائنٹ سیکرٹری (Joint Secretary)',      'default' => '',                         'highlight' => false, 'icon' => 'fa-user-pen'],
    ['name' => 'information_secretary', 'key' => 'info',     'label' => 'انفارمیشن سیکرٹری (Info Secretary)',     'default' => 'Waleed Sabirr',            'highlight' => false, 'icon' => 'fa-bullhorn'],
];
?>

<style>
.collection-entry-page {
    max-width: 1280px;
    margin: 0 auto 40px auto;
}

.ce-hero-card {
    background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 18px 22px;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
}

.ce-kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
}

.ce-kpi-card {
    border-radius: 14px;
    padding: 14px 16px;
    border: 1px solid #e2e8f0;
    background: #ffffff;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.ce-kpi-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(15, 23, 42, 0.08);
}

.ce-kpi-card.theme-emerald { border-right: 4px solid #059669; background: #ecfdf5; border-color: #a7f3d0; }
.ce-kpi-card.theme-indigo  { border-right: 4px solid #2563eb; background: #eff6ff; border-color: #bfdbfe; }
.ce-kpi-card.theme-amber   { border-right: 4px solid #d97706; background: #fffbeb; border-color: #fde68a; }
.ce-kpi-card.theme-grand   {
    border: none;
    background: linear-gradient(135deg, #0f172a 0%, #065f46 100%);
    color: #ffffff;
    box-shadow: 0 8px 22px rgba(6, 95, 70, 0.25);
}

.ce-kpi-label {
    font-size: 0.9rem;
    font-weight: 700;
    color: #475569;
    margin-bottom: 4px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.theme-grand .ce-kpi-label {
    color: #cbd5e1;
}

.ce-kpi-value {
    font-family: 'Outfit', 'Inter', Arial, sans-serif;
    font-size: 1.45rem;
    font-weight: 800;
    color: #0f172a;
    direction: ltr;
    text-align: left;
    line-height: 1.2;
}

.theme-grand .ce-kpi-value {
    color: #fde047;
    font-size: 1.65rem;
}

.ce-kpi-sub {
    font-size: 0.78rem;
    color: #64748b;
    margin-top: 4px;
}

.theme-grand .ce-kpi-sub {
    color: #e2e8f0;
}

/* 3-Column Location Cards Grid */
.collection-entry-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}

.ce-box-card {
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 4px 18px rgba(15, 23, 42, 0.06);
    display: flex;
    flex-direction: column;
}

.ce-box-header {
    padding: 14px 16px;
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.ce-box-card.theme-emerald .ce-box-header { background: linear-gradient(135deg, #065f46 0%, #059669 100%); }
.ce-box-card.theme-indigo  .ce-box-header { background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%); }
.ce-box-card.theme-amber   .ce-box-header { background: linear-gradient(135deg, #92400e 0%, #d97706 100%); }

.ce-box-title {
    font-size: 1.2rem;
    font-weight: 800;
    line-height: 1.25;
}

.ce-box-subtitle {
    font-size: 0.78rem;
    opacity: 0.88;
    font-family: 'Outfit', Arial, sans-serif;
}

.ce-box-badge {
    background: rgba(255, 255, 255, 0.18);
    backdrop-filter: blur(4px);
    border: 1px solid rgba(255, 255, 255, 0.3);
    border-radius: 10px;
    padding: 4px 10px;
    font-family: 'Outfit', Arial, sans-serif;
    font-weight: 700;
    font-size: 0.92rem;
    white-space: nowrap;
    direction: ltr;
}

.ce-table-head {
    display: grid;
    grid-template-columns: 78px 1fr 88px;
    gap: 8px;
    padding: 9px 12px;
    background: #f1f5f9;
    border-bottom: 1px solid #cbd5e1;
    font-size: 0.82rem;
    font-weight: 800;
    color: #334155;
    text-align: center;
}

.ce-denom-row {
    display: grid;
    grid-template-columns: 78px 1fr 88px;
    gap: 8px;
    align-items: center;
    padding: 7px 12px;
    border-bottom: 1px solid #f1f5f9;
    transition: background-color 0.12s ease;
}

.ce-denom-row:hover {
    background-color: #f8fafc;
}

.ce-denom-row.has-value {
    background-color: #f0fdf4;
}

.ce-note-pill {
    font-family: 'Outfit', Arial, sans-serif;
    font-weight: 800;
    font-size: 0.92rem;
    padding: 5px 6px;
    border-radius: 8px;
    text-align: center;
    border: 1px solid transparent;
    direction: ltr;
}

.note-5000 { background: #fdf2f8; color: #9d174d; border-color: #fbcfe8; }
.note-1000 { background: #eff6ff; color: #1e40af; border-color: #bfdbfe; }
.note-500  { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
.note-100  { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
.note-50   { background: #fff7ed; color: #9a3412; border-color: #fed7aa; }
.note-20   { background: #fefce8; color: #854d0e; border-color: #fef08a; }
.note-10   { background: #f0fdfa; color: #115e59; border-color: #99f6e4; }

.ce-stepper {
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    background: #ffffff;
    overflow: hidden;
    height: 38px;
    direction: ltr;
}

.ce-stepper:focus-within {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
}

.ce-step-btn {
    width: 32px;
    height: 100%;
    border: none;
    background: #f8fafc;
    color: #334155;
    font-weight: 800;
    font-size: 1rem;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background-color 0.12s ease, color 0.12s ease;
    padding: 0;
}

.ce-step-btn:hover {
    background: #e2e8f0;
    color: #0f172a;
}

.ce-step-btn:active {
    background: #cbd5e1;
}

.ce-stepper input.count-input {
    border: none !important;
    box-shadow: none !important;
    border-radius: 0 !important;
    height: 100%;
    min-width: 0;
    padding: 2px 4px;
    font-family: 'Outfit', Arial, sans-serif;
    font-size: 1rem;
    font-weight: 700;
    text-align: center;
    color: #0f172a;
    background: transparent;
}

.ce-stepper input.count-input::-webkit-outer-spin-button,
.ce-stepper input.count-input::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
}

.ce-line-subtotal {
    font-family: 'Outfit', Arial, sans-serif;
    font-size: 0.88rem;
    font-weight: 700;
    color: #64748b;
    text-align: left;
    direction: ltr;
    white-space: nowrap;
}

.ce-denom-row.has-value .ce-line-subtotal {
    color: #047857;
}

.ce-misc-box {
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
    padding: 12px 14px;
    margin-top: auto;
}

.ce-misc-input-wrap {
    display: flex;
    align-items: center;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    background: #ffffff;
    overflow: hidden;
    height: 40px;
    direction: ltr;
}

.ce-misc-input-wrap:focus-within {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
}

.ce-misc-prefix {
    padding: 0 12px;
    background: #e2e8f0;
    color: #1e293b;
    font-family: 'Outfit', Arial, sans-serif;
    font-weight: 800;
    font-size: 0.9rem;
    height: 100%;
    display: flex;
    align-items: center;
}

.ce-misc-input-wrap input {
    border: none !important;
    box-shadow: none !important;
    text-align: center;
    font-family: 'Outfit', Arial, sans-serif;
    font-weight: 700;
    font-size: 1.05rem;
    height: 100%;
    width: 100%;
    color: #0f172a;
}

.ce-box-footer {
    padding: 12px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-top: 1px solid #cbd5e1;
    background: #0f172a;
    color: #ffffff;
}

.ce-box-card.theme-emerald .ce-box-footer { background: #064e3b; }
.ce-box-card.theme-indigo  .ce-box-footer { background: #1e3a8a; }
.ce-box-card.theme-amber   .ce-box-footer { background: #78350f; }

.ce-box-total-input {
    width: 135px;
    background: rgba(255, 255, 255, 0.14) !important;
    border: 1px solid rgba(255, 255, 255, 0.25) !important;
    border-radius: 8px;
    color: #fde047 !important;
    font-family: 'Outfit', Arial, sans-serif;
    font-size: 1.25rem;
    font-weight: 800;
    text-align: center;
    padding: 4px 8px;
    direction: ltr;
}

/* Signatures Section */
.ce-signatures-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
}

.ce-official-field {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 12px 14px;
    height: 100%;
    transition: border-color 0.15s ease, background-color 0.15s ease;
}

.ce-official-field.is-highlight {
    background: #f0fdf4;
    border-color: #86efac;
}

.ce-official-field:focus-within {
    border-color: #2563eb;
    background: #ffffff;
}

.ce-official-field .form-control {
    border-radius: 8px;
    font-weight: 600;
}

/* Save Action Bar */
.ce-save-bar {
    background: linear-gradient(135deg, #ffffff 0%, #f1f5f9 100%);
    border: 1px solid #cbd5e1;
    border-radius: 16px;
    padding: 16px 20px;
    box-shadow: 0 6px 20px rgba(15, 23, 42, 0.08);
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
}

@media (max-width: 1100px) {
    .collection-entry-grid {
        grid-template-columns: 1fr;
    }
    .ce-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 576px) {
    .ce-hero-card {
        padding: 14px;
    }
    .ce-kpi-grid {
        gap: 8px;
    }
    .ce-kpi-card {
        padding: 10px 12px;
    }
    .ce-kpi-value {
        font-size: 1.15rem;
    }
    .theme-grand .ce-kpi-value {
        font-size: 1.3rem;
    }
    .ce-table-head,
    .ce-denom-row {
        grid-template-columns: 66px 1fr 74px;
        gap: 6px;
        padding-left: 8px;
        padding-right: 8px;
    }
    .ce-save-bar {
        flex-direction: column;
        align-items: stretch;
        text-align: center;
    }
    .ce-save-bar .btn {
        width: 100%;
    }
}

.ce-ai-card {
    background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 65%, #ecfdf5 100%);
    border: 1.5px solid #86efac;
    border-radius: 16px;
    padding: 16px 20px;
    box-shadow: 0 4px 16px rgba(5, 150, 105, 0.08);
}

.ce-ai-drop {
    border: 2px dashed #10b981;
    border-radius: 12px;
    background: #ffffff;
    padding: 14px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease;
}

.ce-ai-drop:hover,
.ce-ai-drop.drag-over {
    background: #ecfdf5;
    border-color: #047857;
}

.ce-ai-thumb-box {
    background: #0f172a;
    border-radius: 10px;
    max-height: 230px;
    overflow: auto;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #cbd5e1;
}

.ce-ai-thumb-box img {
    max-width: 100%;
    max-height: 220px;
    object-fit: contain;
    transition: transform 0.2s ease;
}

.ce-denom-row.ai-filled {
    animation: aiRowPulse 2s ease;
}

@keyframes aiRowPulse {
    0% { background-color: #fef08a; }
    100% { background-color: transparent; }
}
</style>

<div class="collection-entry-page" dir="rtl">

    <!-- Page Top Bar -->
    <div class="tanzeem-page-topbar">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="collections.php" onclick="return tanzeemGoBack('collections.php', event)" class="btn btn-outline-secondary btn-sm tanzeem-back-btn">
                <i class="fas fa-arrow-right"></i> واپس (Back)
            </a>
            <div>
                <h2 class="section-title mb-0"><i class="fas fa-donate text-success ms-2"></i>نیا چندہ اندراج (New Collection Entry)</h2>
                <small class="text-muted">دربار معہ، مسجد اندرون اور مسجد بیرون کے نوٹ گن کر محفوظ کریں</small>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="collections.php" class="btn btn-outline-dark btn-sm fw-bold">
                <i class="fas fa-list ms-1"></i> تمام ریکارڈز دیکھیں
            </a>
        </div>
    </div>

    <form action="save_collection.php" method="POST" id="collectionEntryForm" autocomplete="off">

        <!-- Date & Controls Card -->
        <div class="ce-hero-card mb-3">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="collectionDateInput" class="form-label fw-bold text-dark mb-1">
                        <i class="fas fa-calendar-alt text-primary ms-1"></i> تاریخ چندہ (Collection Date):
                    </label>
                    <input type="date" id="collectionDateInput" name="collection_date" required value="<?php echo date('Y-m-d'); ?>" class="form-control form-control-lg fw-bold" style="font-family:'Outfit',sans-serif;">
                </div>
                <div class="col-md-8 d-flex flex-wrap justify-content-md-end align-items-center gap-2">
                    <button type="button" onclick="toggleColAiPanel()" class="btn btn-success fw-bold">
                        <i class="fas fa-camera-retro ms-1"></i> تصویر سے خودکار نمبرز (AI Photo Scan)
                    </button>
                    <button type="button" onclick="toggleDenominations()" id="toggleDenomBtn" class="btn btn-outline-primary fw-bold">
                        <i class="fas fa-eye-slash ms-1"></i> تفصیلی نوٹ کاؤنٹر چھپائیں (Hide Note Counter)
                    </button>
                    <button type="button" onclick="resetAllCounts()" class="btn btn-outline-danger fw-bold">
                        <i class="fas fa-rotate-left ms-1"></i> تمام صفر کریں (Reset)
                    </button>
                </div>
            </div>
        </div>

        <!-- AI Collection Photo Auto-Fill Panel -->
        <div class="ce-ai-card mb-4" id="colAiPanel">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge bg-success px-3 py-2"><i class="fas fa-wand-magic-sparkles ms-1"></i> AI چندہ گنتی اسکینر</span>
                    <span class="small text-muted fw-semibold">پرچی / رجسٹر کی تصویر اپلوڈ کریں — AI خودکار طریقے سے دربار، مسجد بیرون اور مسجد اندرون کے نوٹ گن کر خانوں میں ڈال دے گا۔</span>
                </div>
                <span class="badge <?php echo $aiKeyStatus['configured'] ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle'; ?>">
                    <?php echo $aiKeyStatus['configured'] ? '✓ Gemini AI تیار ہے' : '✕ API Key سیٹ نہیں (Settings چیک کریں)'; ?>
                </span>
            </div>

            <div class="row g-3 align-items-center">
                <div class="col-lg-5">
                    <div class="ce-ai-drop" id="colAiDropzone" onclick="document.getElementById('colAiFileInput').click()">
                        <i class="fas fa-camera text-success fs-3 mb-1"></i>
                        <div class="fw-bold text-dark small mb-2">پرچی / گنتی صفحے کی تصویر اپلوڈ یا ڈریگ کریں (Ctrl+V بھی کام کرتا ہے)</div>
                        <div class="d-flex flex-wrap justify-content-center gap-2" onclick="event.stopPropagation()">
                            <label class="btn btn-success btn-sm fw-bold mb-0" style="cursor:pointer;">
                                <i class="fas fa-image ms-1"></i> گیلری / تصویر چنیں
                                <input type="file" id="colAiFileInput" accept="image/*" class="d-none">
                            </label>
                            <label class="btn btn-primary btn-sm fw-bold mb-0" style="cursor:pointer;">
                                <i class="fas fa-camera ms-1"></i> کیمرہ کھولیں
                                <input type="file" id="colAiCameraInput" accept="image/*" capture="environment" class="d-none">
                            </label>
                        </div>
                        <div id="colAiImgMeta" class="small text-success fw-bold mt-2" style="display:none;"></div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">صندوق (Target Box)</label>
                            <select id="colAiTargetBox" class="form-select form-select-sm fw-bold">
                                <option value="auto" selected>خودکار (تینوں یا نام سے)</option>
                                <option value="darbar">صرف دربار معہ</option>
                                <option value="beron">صرف مسجد بیرون</option>
                                <option value="andron">صرف مسجد اندرون</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">تصویر کوالٹی (Detail)</label>
                            <select id="colAiResolution" class="form-select form-select-sm fw-bold">
                                <option value="high" selected>تیز (High)</option>
                                <option value="ultra_high">باریک تحریر (Ultra High)</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-check-inline mt-1">
                                <input class="form-check-input" type="checkbox" id="colAiUpdateDate" checked>
                                <label class="form-check-label small fw-bold" for="colAiUpdateDate">پرچی والی تاریخ بھی خودکار بھریں</label>
                            </div>
                        </div>
                        <div class="col-12">
                            <button type="button" id="btnRunColAiScan" class="btn btn-dark w-100 fw-bold" onclick="runCollectionAiScan()" disabled>
                                <i class="fas fa-wand-magic-sparkles text-warning ms-1"></i> نمبرز خودکار نکالیں (Pick Numbers)
                            </button>
                        </div>
                    </div>
                </div>

                <div class="col-lg-3" id="colAiPreviewWrap" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-bold text-muted">تصویر پری ویو</span>
                        <div class="btn-group btn-group-sm" dir="ltr">
                            <button type="button" class="btn btn-outline-secondary py-0" onclick="rotateColAiImage(-90)" title="Rotate Left"><i class="fas fa-undo"></i></button>
                            <button type="button" class="btn btn-outline-secondary py-0" onclick="rotateColAiImage(90)" title="Rotate Right"><i class="fas fa-redo"></i></button>
                        </div>
                    </div>
                    <div class="ce-ai-thumb-box">
                        <img id="colAiPreviewImg" src="" alt="Collection Tally Preview">
                    </div>
                </div>
            </div>

            <div id="colAiStatusBanner" class="mt-2 small" style="display:none;"></div>
        </div>

        <!-- Live 4-Card KPI Summary Strip -->
        <div class="ce-kpi-grid mb-4">
            <div class="ce-kpi-card theme-emerald">
                <div class="ce-kpi-label">
                    <span>دربار معہ</span>
                    <i class="fas fa-mosque text-success"></i>
                </div>
                <div class="ce-kpi-value">Rs. <span id="kpi_darbar">0</span></div>
                <div class="ce-kpi-sub"><span id="kpi_notes_darbar">0</span> نوٹ + متفرق: <span id="kpi_misc_darbar">0</span></div>
            </div>

            <div class="ce-kpi-card theme-amber">
                <div class="ce-kpi-label">
                    <span>مسجد بیرون</span>
                    <i class="fas fa-hand-holding-heart text-warning"></i>
                </div>
                <div class="ce-kpi-value">Rs. <span id="kpi_beron">0</span></div>
                <div class="ce-kpi-sub"><span id="kpi_notes_beron">0</span> نوٹ + متفرق: <span id="kpi_misc_beron">0</span></div>
            </div>

            <div class="ce-kpi-card theme-indigo">
                <div class="ce-kpi-label">
                    <span>مسجد اندرون</span>
                    <i class="fas fa-kaaba text-primary"></i>
                </div>
                <div class="ce-kpi-value">Rs. <span id="kpi_andron">0</span></div>
                <div class="ce-kpi-sub"><span id="kpi_notes_andron">0</span> نوٹ + متفرق: <span id="kpi_misc_andron">0</span></div>
            </div>

            <div class="ce-kpi-card theme-grand">
                <div class="ce-kpi-label">
                    <span>مجموعی کل چندہ (Grand Total)</span>
                    <i class="fas fa-coins text-warning"></i>
                </div>
                <div class="ce-kpi-value">Rs. <span id="kpi_grand_total">0</span></div>
                <div class="ce-kpi-sub">کل نوٹ: <span id="kpi_grand_notes">0</span> | تینوں صندوق کا میزان</div>
            </div>
        </div>

        <!-- 3-Box Denomination Entry Grid -->
        <div class="collection-entry-grid mb-4">
            <?php foreach ($collection_boxes as $box):
                $loc = $box['key'];
            ?>
            <div class="ce-box-card theme-<?php echo htmlspecialchars($box['theme']); ?>">
                <div class="ce-box-header">
                    <div class="d-flex align-items-center gap-2">
                        <div class="rounded-circle bg-white bg-opacity-25 d-flex align-items-center justify-content-center" style="width:40px;height:40px;">
                            <i class="fas <?php echo htmlspecialchars($box['icon']); ?> fs-5"></i>
                        </div>
                        <div>
                            <div class="ce-box-title"><?php echo htmlspecialchars($box['title_ur']); ?></div>
                            <div class="ce-box-subtitle"><?php echo htmlspecialchars($box['title_en']); ?></div>
                        </div>
                    </div>
                    <div class="ce-box-badge" id="badge_<?php echo $loc; ?>">Rs. 0</div>
                </div>

                <!-- Denomination Counter Rows -->
                <div class="denom-rows-container">
                    <div class="ce-table-head">
                        <span>نوٹ (Note)</span>
                        <span>تعداد (Count)</span>
                        <span>رقم (Amount)</span>
                    </div>

                    <?php foreach ($denominations as $denom):
                        $inputId = "cnt_{$loc}_{$denom}";
                    ?>
                    <div class="ce-denom-row" id="row_<?php echo $loc; ?>_<?php echo $denom; ?>">
                        <div class="ce-note-pill note-<?php echo $denom; ?>"><?php echo number_format($denom); ?></div>

                        <div class="ce-stepper">
                            <button type="button" class="ce-step-btn" onclick="stepDenom('<?php echo $loc; ?>', <?php echo $denom; ?>, -1)" aria-label="کم کریں">-</button>
                            <input type="number"
                                   id="<?php echo $inputId; ?>"
                                   name="<?php echo $loc . '_' . $denom; ?>"
                                   placeholder="0"
                                   min="0"
                                   autocomplete="off"
                                   inputmode="numeric"
                                   oninput="calculateTotal('<?php echo $loc; ?>')"
                                   class="count-input form-control"
                                   data-loc="<?php echo $loc; ?>"
                                   data-val="<?php echo $denom; ?>">
                            <button type="button" class="ce-step-btn" onclick="stepDenom('<?php echo $loc; ?>', <?php echo $denom; ?>, 1)" aria-label="بڑھائیں">+</button>
                        </div>

                        <div class="ce-line-subtotal" id="sub_<?php echo $loc; ?>_<?php echo $denom; ?>">0</div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Direct / Misc Amount Input -->
                <div class="ce-misc-box">
                    <label for="misc_<?php echo $loc; ?>" class="form-label small fw-bold mb-1 d-block text-dark">
                        براہِ راست یا متفرق / سکے رقم (Direct / Misc Amount):
                    </label>
                    <div class="ce-misc-input-wrap">
                        <span class="ce-misc-prefix">Rs.</span>
                        <input type="number"
                               name="<?php echo $loc; ?>_misc"
                               id="misc_<?php echo $loc; ?>"
                               value="0"
                               min="0"
                               autocomplete="off"
                               inputmode="numeric"
                               oninput="calculateTotal('<?php echo $loc; ?>')">
                    </div>
                </div>

                <!-- Box Total Footer -->
                <div class="ce-box-footer">
                    <div>
                        <strong class="d-block">کل میزان (Total)</strong>
                        <small class="opacity-75" style="font-size:0.76rem;"><?php echo htmlspecialchars($box['title_ur']); ?></small>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="small fw-bold opacity-75">Rs.</span>
                        <input type="number"
                               name="<?php echo $loc; ?>_total"
                               id="total_<?php echo $loc; ?>"
                               value="0"
                               autocomplete="off"
                               readonly
                               class="ce-box-total-input">
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Officials / Cabinet Signatures Card -->
        <div class="ce-signatures-card mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center border-bottom pb-3 mb-3 gap-2">
                <div>
                    <h4 class="mb-0 fw-bold text-dark"><i class="fas fa-signature text-primary ms-2"></i>کابینہ و عہدیداران کے دستخط (Cabinet Officials &amp; Signatures)</h4>
                    <small class="text-muted">رسید اور رپورٹ پر پرنٹ ہونے والے عہدیداران کے نام</small>
                </div>
                <a href="admin_signature_members.php" target="_blank" class="btn btn-outline-primary btn-sm fw-bold">
                    <i class="fas fa-cog ms-1"></i> دستخط تبدیل کریں (Edit Signatures)
                </a>
            </div>

            <div class="row g-3 text-end">
                <?php foreach ($official_fields as $off):
                    $val = $sigs[$off['key']] ?? $off['default'];
                ?>
                <div class="col-md-4 col-sm-6">
                    <div class="ce-official-field <?php echo $off['highlight'] ? 'is-highlight' : ''; ?>">
                        <label class="form-label fw-bold mb-1 <?php echo $off['highlight'] ? 'text-success' : 'text-dark'; ?>">
                            <i class="fas <?php echo htmlspecialchars($off['icon']); ?> ms-1 opacity-75"></i>
                            <?php echo htmlspecialchars($off['label']); ?>:
                        </label>
                        <input type="text"
                               name="<?php echo htmlspecialchars($off['name']); ?>"
                               value="<?php echo htmlspecialchars($val); ?>"
                               class="form-control"
                               placeholder="<?php echo htmlspecialchars($off['label']); ?>">
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Bottom Save Bar -->
        <div class="ce-save-bar">
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <div class="rounded-circle bg-success bg-opacity-10 text-success d-flex align-items-center justify-content-center" style="width:46px;height:46px;">
                    <i class="fas fa-calculator fs-5"></i>
                </div>
                <div>
                    <div class="small text-muted fw-bold">محفوظ کرنے سے پہلے کل چندہ چیک کریں</div>
                    <div class="fw-bold fs-5 text-dark">
                        مجموعی میزان: <span class="text-success" style="font-family:'Outfit',sans-serif;" dir="ltr">Rs. <span id="footer_grand_total">0</span></span>
                    </div>
                    <div class="small text-muted mt-1" id="footer_breakdown" style="font-family:'Outfit',sans-serif;">
                        دربار: <strong id="ft_darbar">0</strong> | مسجد بیرون: <strong id="ft_beron">0</strong> | مسجد اندرون: <strong id="ft_andron">0</strong>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="collections.php" onclick="return tanzeemGoBack('collections.php', event)" class="btn btn-outline-secondary btn-lg px-4 fw-bold">
                    <i class="fas fa-times ms-1"></i> منسوخ کریں
                </a>
                <button type="submit" class="btn btn-success btn-lg px-5 fw-bold shadow-sm">
                    <i class="fas fa-save ms-2"></i> محفوظ کریں (Save Entry)
                </button>
            </div>
        </div>
    </form>
</div>

<script>
let isDenomsVisible = true;
const BOX_LOCATIONS = ['darbar', 'beron', 'andron'];

function toggleDenominations() {
    const containers = document.querySelectorAll('.denom-rows-container');
    const btn = document.getElementById('toggleDenomBtn');

    isDenomsVisible = !isDenomsVisible;
    containers.forEach(container => {
        container.style.display = isDenomsVisible ? 'block' : 'none';
    });

    if (isDenomsVisible) {
        btn.innerHTML = '<i class="fas fa-eye-slash ms-1"></i> تفصیلی نوٹ کاؤنٹر چھپائیں (Hide Note Counter)';
        btn.className = 'btn btn-outline-primary fw-bold';
    } else {
        btn.innerHTML = '<i class="fas fa-eye ms-1"></i> تفصیلی نوٹ کاؤنٹر دکھائیں (Show Note Counter)';
        btn.className = 'btn btn-primary fw-bold';
    }
}

function stepDenom(loc, denom, delta) {
    const inp = document.getElementById(`cnt_${loc}_${denom}`);
    if (!inp) return;
    const current = Math.max(0, parseInt(inp.value, 10) || 0);
    const next = Math.max(0, current + delta);
    inp.value = next > 0 ? next : '';
    calculateTotal(loc);
}

function resetAllCounts() {
    if (!confirm('کیا آپ واقعی تمام نوٹوں کی گنتی اور متفرق رقوم صفر کرنا چاہتے ہیں؟')) {
        return;
    }
    document.querySelectorAll('#collectionEntryForm .count-input').forEach(inp => {
        inp.value = '';
    });
    BOX_LOCATIONS.forEach(loc => {
        const miscEl = document.getElementById('misc_' + loc);
        if (miscEl) miscEl.value = 0;
    });
    calculateTotal();
}

function calculateTotal(loc) {
    const locations = loc ? [loc] : BOX_LOCATIONS;

    locations.forEach(location => {
        const inputs = document.querySelectorAll(`.count-input[data-loc="${location}"]`);
        let notesTotal = 0;
        let totalNotesCount = 0;

        inputs.forEach(input => {
            const val = parseInt(input.dataset.val, 10) || 0;
            const rawVal = input.value.trim();
            const count = rawVal !== '' ? Math.max(0, parseInt(rawVal, 10) || 0) : 0;
            const lineAmt = count * val;

            notesTotal += lineAmt;
            totalNotesCount += count;

            const rowEl = document.getElementById(`row_${location}_${val}`);
            const subEl = document.getElementById(`sub_${location}_${val}`);
            if (subEl) subEl.textContent = lineAmt.toLocaleString('en-PK');
            if (rowEl) rowEl.classList.toggle('has-value', count > 0);
        });

        const miscInput = document.getElementById('misc_' + location);
        const miscVal = Math.max(0, parseFloat(miscInput ? miscInput.value : 0) || 0);
        const grand = notesTotal + miscVal;

        const totalEl = document.getElementById('total_' + location);
        if (totalEl) totalEl.value = grand;

        const badgeEl = document.getElementById('badge_' + location);
        if (badgeEl) badgeEl.textContent = 'Rs. ' + grand.toLocaleString('en-PK');

        const kpiEl = document.getElementById('kpi_' + location);
        if (kpiEl) kpiEl.textContent = grand.toLocaleString('en-PK');

        const kpiNotesEl = document.getElementById('kpi_notes_' + location);
        if (kpiNotesEl) kpiNotesEl.textContent = totalNotesCount.toLocaleString('en-PK');

        const kpiMiscEl = document.getElementById('kpi_misc_' + location);
        if (kpiMiscEl) kpiMiscEl.textContent = miscVal.toLocaleString('en-PK');

        const ftEl = document.getElementById('ft_' + location);
        if (ftEl) ftEl.textContent = grand.toLocaleString('en-PK');
    });

    // Update Grand Total across all 3 collection boxes
    let overallTotal = 0;
    let overallNotes = 0;
    BOX_LOCATIONS.forEach(location => {
        const t = parseFloat(document.getElementById('total_' + location)?.value || 0) || 0;
        overallTotal += t;
        document.querySelectorAll(`.count-input[data-loc="${location}"]`).forEach(inp => {
            overallNotes += Math.max(0, parseInt(inp.value, 10) || 0);
        });
    });

    const grandEl = document.getElementById('kpi_grand_total');
    if (grandEl) grandEl.textContent = overallTotal.toLocaleString('en-PK');

    const grandNotesEl = document.getElementById('kpi_grand_notes');
    if (grandNotesEl) grandNotesEl.textContent = overallNotes.toLocaleString('en-PK');

    const footerGrandEl = document.getElementById('footer_grand_total');
    if (footerGrandEl) footerGrandEl.textContent = overallTotal.toLocaleString('en-PK');
}

// Fast keyboard navigation between count inputs (Enter moves cleanly down each box & into misc)
document.addEventListener('DOMContentLoaded', () => {
    const allCounts = Array.from(document.querySelectorAll('#collectionEntryForm .count-input'));
    allCounts.forEach((inp, idx) => {
        inp.addEventListener('keydown', e => {
            if (e.key === 'Enter') {
                e.preventDefault();
                const loc = inp.dataset.loc;
                const next = allCounts[idx + 1];
                if (next && next.dataset.loc === loc) {
                    next.focus();
                    next.select();
                } else {
                    const miscEl = document.getElementById('misc_' + loc);
                    if (miscEl) { miscEl.focus(); miscEl.select(); }
                }
            }
        });
        inp.addEventListener('focus', () => inp.select());
        inp.addEventListener('wheel', e => e.preventDefault(), { passive: false });
    });

    BOX_LOCATIONS.forEach((loc, bIdx) => {
        const miscEl = document.getElementById('misc_' + loc);
        if (!miscEl) return;
        miscEl.addEventListener('focus', () => miscEl.select());
        miscEl.addEventListener('wheel', e => e.preventDefault(), { passive: false });
        miscEl.addEventListener('keydown', e => {
            if (e.key === 'Enter') {
                e.preventDefault();
                const nextLoc = BOX_LOCATIONS[bIdx + 1];
                if (nextLoc) {
                    const firstNext = document.getElementById(`cnt_${nextLoc}_5000`);
                    if (firstNext) { firstNext.focus(); firstNext.select(); }
                }
            }
        });
    });

    calculateTotal();
});

// ==================== AI Photo Auto-Fill Logic ====================
const COL_AI_CSRF = <?php echo json_encode($collectionAiCsrf); ?>;
const COL_DENOMS = [5000, 1000, 500, 100, 50, 20, 10];
let colAiImgObj = null;
let colAiRotation = 0;
let colAiBase64 = '';
let colAiMime = 'image/jpeg';

function toggleColAiPanel() {
    const p = document.getElementById('colAiPanel');
    if (!p) return;
    const isHidden = (p.style.display === 'none');
    p.style.display = isHidden ? 'block' : 'none';
    if (isHidden) p.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

['colAiFileInput', 'colAiCameraInput'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
        el.addEventListener('change', (e) => {
            if (e.target.files && e.target.files[0]) {
                loadCollectionAiFile(e.target.files[0]);
            }
        });
    }
});

const colDrop = document.getElementById('colAiDropzone');
if (colDrop) {
    ['dragenter', 'dragover'].forEach(evt => {
        colDrop.addEventListener(evt, (e) => {
            e.preventDefault();
            colDrop.classList.add('drag-over');
        });
    });
    ['dragleave', 'drop'].forEach(evt => {
        colDrop.addEventListener(evt, (e) => {
            e.preventDefault();
            colDrop.classList.remove('drag-over');
        });
    });
    colDrop.addEventListener('drop', (e) => {
        const files = e.dataTransfer && e.dataTransfer.files;
        if (files && files[0]) loadCollectionAiFile(files[0]);
    });
}

document.addEventListener('paste', (e) => {
    const items = (e.clipboardData || {}).items || [];
    for (const item of items) {
        if (item.type && item.type.startsWith('image/')) {
            const file = item.getAsFile();
            if (file) {
                loadCollectionAiFile(file);
                break;
            }
        }
    }
});

function loadCollectionAiFile(file) {
    if (!file.type.startsWith('image/')) {
        alert('براہِ کرم صرف تصویر (JPG/PNG/WebP) منتخب کریں۔');
        return;
    }
    const origKB = Math.round(file.size / 1024);
    const reader = new FileReader();
    reader.onload = (evt) => {
        const img = new Image();
        img.onload = () => {
            colAiImgObj = img;
            colAiRotation = 0;
            compressCollectionAiImage(origKB);
        };
        img.src = evt.target.result;
    };
    reader.readAsDataURL(file);
}

function compressCollectionAiImage(origKB = null) {
    if (!colAiImgObj) return;
    const maxDim = 2000;
    const srcW = colAiImgObj.naturalWidth || colAiImgObj.width;
    const srcH = colAiImgObj.naturalHeight || colAiImgObj.height;
    const scale = Math.min(1, maxDim / Math.max(srcW, srcH));
    const drawW = Math.max(1, Math.round(srcW * scale));
    const drawH = Math.max(1, Math.round(srcH * scale));

    const rot = ((colAiRotation % 360) + 360) % 360;
    const canvas = document.createElement('canvas');
    if (rot === 90 || rot === 270) {
        canvas.width = drawH;
        canvas.height = drawW;
    } else {
        canvas.width = drawW;
        canvas.height = drawH;
    }

    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.translate(canvas.width / 2, canvas.height / 2);
    ctx.rotate((rot * Math.PI) / 180);
    ctx.drawImage(colAiImgObj, -drawW / 2, -drawH / 2, drawW, drawH);

    let dataUrl = canvas.toDataURL('image/jpeg', 0.86);
    if (dataUrl.length > 2600000) {
        dataUrl = canvas.toDataURL('image/jpeg', 0.72);
    }

    colAiMime = 'image/jpeg';
    colAiBase64 = dataUrl.split(',')[1];
    const compKB = Math.round((colAiBase64.length * 3) / 4 / 1024);

    document.getElementById('colAiPreviewImg').src = dataUrl;
    document.getElementById('colAiPreviewWrap').style.display = 'block';
    document.getElementById('btnRunColAiScan').disabled = false;

    const meta = document.getElementById('colAiImgMeta');
    meta.style.display = 'block';
    meta.textContent = origKB ? `تیار تصویر: ${compKB} KB (اصل: ${origKB} KB)` : `تیار تصویر: ${compKB} KB (${rot}°)`;
}

function rotateColAiImage(deg) {
    colAiRotation += deg;
    compressCollectionAiImage();
}

async function runCollectionAiScan() {
    if (!colAiBase64) {
        alert('پہلے تصویر منتخب کریں۔');
        return;
    }

    const btn = document.getElementById('btnRunColAiScan');
    const banner = document.getElementById('colAiStatusBanner');
    const targetBox = document.getElementById('colAiTargetBox').value;
    const resolution = document.getElementById('colAiResolution').value;

    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm ms-1"></span> AI نمبرز پڑھ رہا ہے...';
    banner.style.display = 'block';
    banner.className = 'alert alert-info py-2 px-3 mt-2 small mb-0';
    banner.textContent = 'تصویر سے نوٹوں کی تعداد اور رقوم نکالی جا رہی ہیں...';

    const fd = new FormData();
    fd.append('ajax', 'ai_scan_collection');
    fd.append('csrf_token', COL_AI_CSRF);
    fd.append('image_data', colAiBase64);
    fd.append('mime_type', colAiMime);
    fd.append('target_box', targetBox);
    fd.append('resolution', resolution);

    try {
        const res = await fetch('add_collection.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.ok) {
            banner.className = 'alert alert-danger py-2 px-3 mt-2 small mb-0';
            banner.textContent = data.error || 'اسکین کرنے میں خرابی پیش آئی۔';
            return;
        }

        if (data.collection_date && document.getElementById('colAiUpdateDate').checked) {
            document.getElementById('collectionDateInput').value = data.collection_date;
        }

        if (!isDenomsVisible) {
            toggleDenominations();
        }

        const boxLabels = { darbar: 'دربار معہ', beron: 'مسجد بیرون', andron: 'مسجد اندرون' };
        const updatedMsgs = [];
        const boxes = data.boxes || {};

        BOX_LOCATIONS.forEach(loc => {
            const bx = boxes[loc];
            if (!bx) return;
            const computed = parseFloat(bx.computed_total || 0) || 0;
            const shouldApply = (targetBox === loc) || (targetBox === 'auto' && computed > 0);
            if (!shouldApply) return;

            COL_DENOMS.forEach(denom => {
                const inp = document.getElementById(`cnt_${loc}_${denom}`);
                const cnt = parseInt(bx[String(denom)] || 0, 10) || 0;
                if (inp) {
                    inp.value = cnt > 0 ? cnt : '';
                    if (cnt > 0) {
                        const rowEl = document.getElementById(`row_${loc}_${denom}`);
                        if (rowEl) {
                            rowEl.classList.remove('ai-filled');
                            void rowEl.offsetWidth;
                            rowEl.classList.add('ai-filled');
                        }
                    }
                }
            });

            const miscEl = document.getElementById(`misc_${loc}`);
            if (miscEl) {
                const miscAmt = parseFloat(bx.misc || 0) || 0;
                miscEl.value = miscAmt > 0 ? miscAmt : 0;
            }

            const printed = parseFloat(bx.printed_total || 0) || 0;
            let statusPart = `${boxLabels[loc]}: Rs. ${Math.round(computed).toLocaleString('en-PK')}`;
            if (printed > 0) {
                if (Math.abs(computed - printed) < 1) {
                    statusPart += ' (✓ ٹوٹل میچ)';
                } else {
                    statusPart += ` (⚠ پرچی ٹوٹل: Rs. ${Math.round(printed).toLocaleString('en-PK')})`;
                }
            }
            updatedMsgs.push(statusPart);
        });

        calculateTotal();

        banner.className = 'alert alert-success py-2 px-3 mt-2 small mb-0';
        const summaryLine = updatedMsgs.length > 0
            ? updatedMsgs.join(' | ')
            : 'تصویر میں کوئی واضح چندہ رقم نہیں ملی — برائے مہربانی تصویر گھما کر یا صاف تصویر کے ساتھ دوبارہ کوشش کریں۔';
        banner.innerHTML = `<strong>✓ نمبرز خانوں میں بھر دیے گئے (${escapeColHtml(data.model || '')}):</strong> ${escapeColHtml(summaryLine)}`
            + (data.notes ? `<div class="mt-1 text-muted">${escapeColHtml(data.notes)}</div>` : '');
    } catch (e) {
        banner.className = 'alert alert-danger py-2 px-3 mt-2 small mb-0';
        banner.textContent = 'نیٹ ورک یا سرور خرابی: ' + e.message;
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-wand-magic-sparkles text-warning ms-1"></i> نمبرز خودکار نکالیں (Pick Numbers)';
    }
}

function escapeColHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
</script>

<?php include 'footer.php'; ?>
