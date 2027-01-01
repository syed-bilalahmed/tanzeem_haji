<?php
include 'config.php';
include_once 'auth_session.php';
require_once __DIR__ . '/ai_scanner_helper.php';

$isAjax = ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['ajax'] ?? '') === '1' || ($_GET['ajax'] ?? '') === '1'));

if (!has_permission('ledger_edit')) {
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Access Denied. آپ کو کھاتہ میں اندراج یا ترمیم کا اختیار نہیں ہے۔'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    include 'header.php';
    echo "<div class='card p-4 text-center text-danger fw-bold' dir='rtl'>رسائی ممانعت (Access Denied): آپ کے پاس کھاتہ میں اندراج (Ledger Edit) کی اجازت نہیں ہے۔<div class='mt-3'><a href='dashboard.php' class='btn btn-secondary btn-sm'>ڈیش بورڈ</a></div></div>";
    include 'footer.php';
    exit;
}

if (empty($_SESSION['ai_scan_csrf'])) {
    $_SESSION['ai_scan_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['ai_scan_csrf'];

$verifyCsrf = function (string $submitted) use ($csrfToken): bool {
    return $submitted !== '' && hash_equals($csrfToken, $submitted);
};

// Handle AJAX actions BEFORE any HTML output
if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    $action = (string)($_POST['action'] ?? '');
    $submittedToken = (string)($_POST['csrf_token'] ?? '');

    if (!$verifyCsrf($submittedToken)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'سیکیورٹی ٹوکن غلط ہے یا سیشن ختم ہو گیا ہے۔ براہِ کرم صفحہ ری فریش کریں۔'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'save_key') {
        if (!is_admin()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'صرف ایڈمن (Admin) API Key محفوظ کر سکتا ہے۔'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $newKey = trim((string)($_POST['gemini_api_key'] ?? ''));
        try {
            tanzeem_ai_save_db_key($pdo, $newKey);
            $status = tanzeem_ai_key_status($pdo);
            echo json_encode(['ok' => true, 'key_status' => $status], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'API Key محفوظ کرنے میں خرابی: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($action === 'scan') {
        $resolved = tanzeem_ai_resolve_key($pdo);
        if ($resolved['key'] === '') {
            echo json_encode([
                'ok' => false,
                'needs_key' => true,
                'error' => 'Gemini API Key ابھی سیٹ نہیں ہے۔ براہِ کرم اوپر مفت Gemini API Key درج کریں یا Vercel Environment Variables میں GEMINI_API_KEY شامل کریں۔',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $rawBase64 = trim((string)($_POST['image_data'] ?? ''));
        $mimeType = trim((string)($_POST['mime_type'] ?? 'image/jpeg'));
        if (preg_match('#^data:(image/[a-zA-Z0-9+.-]+);base64,(.*)$#s', $rawBase64, $m)) {
            $mimeType = strtolower($m[1]);
            $rawBase64 = $m[2];
        }
        $rawBase64 = preg_replace('/\s+/', '', $rawBase64);

        $binary = base64_decode($rawBase64, true);
        if ($binary === false || strlen($binary) < 64) {
            echo json_encode(['ok' => false, 'error' => 'تصویر درست نہیں پڑھی جا سکی۔ دوبارہ تصویر منتخب کریں۔'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (strlen($binary) > 4 * 1024 * 1024) {
            echo json_encode(['ok' => false, 'error' => 'تصویر کا سائز 4 MB سے زیادہ ہے۔ براہِ کرم دوبارہ منتخب کریں تاکہ خودکار کمپریشن ہو سکے۔'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $ledgerType = (($_POST['ledger_type'] ?? 'income') === 'expense') ? 'expense' : 'income';
        $month = max(1, min(12, (int)($_POST['month'] ?? date('m'))));
        $year = max(2020, min(2050, (int)($_POST['year'] ?? date('Y'))));
        $resolution = (($_POST['resolution'] ?? 'high') === 'ultra_high') ? 'ultra_high' : 'high';

        $scanResult = tanzeem_ai_scan_register($resolved['key'], $rawBase64, $mimeType, [
            'type' => $ledgerType,
            'month' => $month,
            'year' => $year,
            'resolution' => $resolution,
        ]);

        if (empty($scanResult['ok'])) {
            echo json_encode($scanResult, JSON_UNESCAPED_UNICODE);
            exit;
        }

        $effMonth = !empty($scanResult['detected_month']) ? (int)$scanResult['detected_month'] : $month;
        $effYear = !empty($scanResult['detected_year']) ? (int)$scanResult['detected_year'] : $year;
        $scanResult['effective_month'] = str_pad((string)$effMonth, 2, '0', STR_PAD_LEFT);
        $scanResult['effective_year'] = $effYear;
        $scanResult['entries'] = tanzeem_ai_check_existing_rows($pdo, $ledgerType, $effMonth, $effYear, $scanResult['entries']);

        echo json_encode($scanResult, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'check_duplicates') {
        $ledgerType = (($_POST['ledger_type'] ?? 'income') === 'expense') ? 'expense' : 'income';
        $month = max(1, min(12, (int)($_POST['month'] ?? date('m'))));
        $year = max(2020, min(2050, (int)($_POST['year'] ?? date('Y'))));
        $entries = json_decode((string)($_POST['entries_json'] ?? '[]'), true);
        if (!is_array($entries)) {
            $entries = [];
        }
        $annotated = tanzeem_ai_check_existing_rows($pdo, $ledgerType, $month, $year, $entries);
        echo json_encode(['ok' => true, 'entries' => $annotated], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'نامعلوم ایکشن۔'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Handle POST save_entries form submission
$saveSuccess = null;
$saveError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_entries') {
    if (!$verifyCsrf((string)($_POST['csrf_token'] ?? ''))) {
        $saveError = 'سیکیورٹی ٹوکن غلط ہے یا سیشن ختم ہو گیا۔ دوبارہ کوشش کریں۔';
    } else {
        $ledgerType = (($_POST['ledger_type'] ?? 'income') === 'expense') ? 'expense' : 'income';
        $fallbackMonth = max(1, min(12, (int)($_POST['target_month'] ?? date('m'))));
        $fallbackYear = max(2020, min(2050, (int)($_POST['target_year'] ?? date('Y'))));
        $payloadRows = json_decode((string)($_POST['entries_json'] ?? '[]'), true);

        if (!is_array($payloadRows) || empty($payloadRows)) {
            $saveError = 'محفوظ کرنے کے لیے کوئی درست قطار (Row) منتخب نہیں کی گئی۔';
        } else {
            $table = ($ledgerType === 'expense') ? 'expenses' : 'incomes';
            $dateCol = ($ledgerType === 'expense') ? 'expense_date' : 'income_date';
            $fixedSources = tanzeem_ai_fixed_sources($ledgerType);

            $insertedCount = 0;
            $updatedCount = 0;
            $touchedPeriods = [];

            try {
                $pdo->beginTransaction();

                $insertStmt = $pdo->prepare("INSERT INTO {$table}
                    ({$dateCol}, title, amount, dargah_fund, qabristan_fund, masjid_fund, urs_fund, is_fixed, category)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $checkStmt = $pdo->prepare("SELECT id, category, title FROM {$table} WHERE id = ? LIMIT 1");
                $updateStmt = $pdo->prepare("UPDATE {$table}
                    SET {$dateCol} = ?, title = ?, amount = ?, dargah_fund = ?, qabristan_fund = ?, masjid_fund = ?, urs_fund = ?, is_fixed = ?, category = ?
                    WHERE id = ?");

                foreach ($payloadRows as $r) {
                    if (!is_array($r) || empty($r['include'])) {
                        continue;
                    }
                    $title = trim((string)($r['title'] ?? ''));
                    if ($title === '') {
                        continue;
                    }

                    $date = tanzeem_ai_normalize_date((string)($r['date'] ?? ''), $fallbackMonth, $fallbackYear);
                    $cash = tanzeem_ai_clean_number($r['cash'] ?? 0);
                    $dargah = tanzeem_ai_clean_number($r['dargah'] ?? 0);
                    $qabristan = tanzeem_ai_clean_number($r['qabristan'] ?? 0);
                    $masjid = tanzeem_ai_clean_number($r['masjid'] ?? 0);
                    $urs = tanzeem_ai_clean_number($r['urs'] ?? 0);

                    $fundSum = round($dargah + $qabristan + $masjid + $urs, 2);
                    if ($cash <= 0 && $fundSum > 0) {
                        $cash = $fundSum;
                    }
                    if ($cash <= 0 && $fundSum <= 0) {
                        continue;
                    }

                    $isFixed = in_array($title, $fixedSources, true) ? 1 : 0;
                    $category = ($ledgerType === 'expense' && $isFixed) ? 'Fixed' : 'Monthly Sheet';

                    $matchedId = (int)($r['matched_id'] ?? 0);
                    $saveMode = (string)($r['save_mode'] ?? 'insert');

                    $didUpdate = false;
                    if ($saveMode === 'update' && $matchedId > 0) {
                        $checkStmt->execute([$matchedId]);
                        $existingRow = $checkStmt->fetch(PDO::FETCH_ASSOC);
                        if ($existingRow && !in_array($existingRow['category'] ?? '', ['Carry Over', 'Manual Summary', 'Manual Fresh Summary'], true)) {
                            $updateStmt->execute([$date, $title, $cash, $dargah, $qabristan, $masjid, $urs, $isFixed, $category, $matchedId]);
                            $updatedCount++;
                            $didUpdate = true;
                        }
                    }

                    if (!$didUpdate) {
                        $insertStmt->execute([$date, $title, $cash, $dargah, $qabristan, $masjid, $urs, $isFixed, $category]);
                        $insertedCount++;
                    }

                    $dtParts = explode('-', $date);
                    if (count($dtParts) === 3) {
                        $touchedPeriods[$dtParts[0] . '-' . $dtParts[1]] = [(int)$dtParts[0], (int)$dtParts[1]];
                    }
                }

                if ($insertedCount === 0 && $updatedCount === 0) {
                    $pdo->rollBack();
                    $saveError = 'کوئی بھی رقم 0 سے زیادہ نہیں تھی یا کوئی قطار منتخب نہیں تھی۔';
                } else {
                    $pdo->commit();
                    $yearsTouched = [];
                    $lastMonth = $fallbackMonth;
                    $lastYear = $fallbackYear;
                    foreach ($touchedPeriods as $pair) {
                        $yearsTouched[$pair[0]] = true;
                        $lastYear = $pair[0];
                        $lastMonth = $pair[1];
                    }
                    ksort($yearsTouched);
                    foreach (array_keys($yearsTouched) as $y) {
                        tanzeem_cascade_carry_over($pdo, 12, max((int)$y, (int)date('Y')), true, false);
                    }

                    $saveSuccess = [
                        'type' => $ledgerType,
                        'inserted' => $insertedCount,
                        'updated' => $updatedCount,
                        'month' => str_pad((string)$lastMonth, 2, '0', STR_PAD_LEFT),
                        'year' => $lastYear,
                    ];
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $saveError = 'ڈیٹا محفوظ کرنے میں خرابی: ' . $e->getMessage();
            }
        }
    }
}

$defaultType = (($_GET['type'] ?? $_POST['ledger_type'] ?? 'income') === 'expense') ? 'expense' : 'income';
$defaultMonth = isset($_GET['month']) ? str_pad((string)max(1, min(12, (int)$_GET['month'])), 2, '0', STR_PAD_LEFT) : date('m');
$defaultYear = isset($_GET['year']) ? max(2020, min(2050, (int)$_GET['year'])) : (int)date('Y');
$keyStatus = tanzeem_ai_key_status($pdo);
$fixedIncomeList = tanzeem_ai_fixed_sources('income');
$fixedExpenseList = tanzeem_ai_fixed_sources('expense');

include 'header.php';
?>

<style>
    .ai-scan-hero {
        background: linear-gradient(135deg, #004d40 0%, #00695c 55%, #0f766e 100%);
        color: #fff;
        border-radius: 14px;
        padding: 20px 24px;
        border-bottom: 4px solid #ffd700;
    }
    .ai-dropzone {
        border: 2px dashed #0f766e;
        border-radius: 14px;
        background: #f4fbf9;
        padding: 26px 18px;
        text-align: center;
        cursor: pointer;
        transition: all 0.2s ease;
    }
    .ai-dropzone:hover, .ai-dropzone.drag-over {
        background: #e6f6f2;
        border-color: #004d40;
        transform: translateY(-1px);
    }
    .ai-preview-frame {
        background: #0f172a;
        border-radius: 12px;
        overflow: auto;
        max-height: 580px;
        min-height: 280px;
        display: flex;
        align-items: center;
        justify-content: center;
        position: relative;
        border: 1px solid #cbd5e1;
    }
    .ai-preview-frame img {
        max-width: 100%;
        transition: transform 0.2s ease;
        transform-origin: center center;
        cursor: grab;
    }
    .ai-review-table th {
        background: #004d40 !important;
        color: #fff !important;
        font-size: 13px;
        white-space: nowrap;
        text-align: center;
    }
    .ai-review-table td {
        vertical-align: middle;
        padding: 5px 4px;
    }
    .ai-cell-input {
        width: 100%;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        padding: 5px 6px;
        font-size: 13px;
        font-weight: 600;
        text-align: center;
        background: #fff;
    }
    .ai-cell-input:focus {
        outline: none;
        border-color: #0f766e;
        box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.15);
    }
    .ai-sticky-viewer {
        position: sticky;
        top: 14px;
    }
    @media (max-width: 991px) {
        .ai-sticky-viewer { position: static; }
    }
</style>

<div class="container-fluid px-1 px-md-3" dir="rtl">
    <!-- Top Header Card -->
    <div class="ai-scan-hero shadow-sm mb-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h3 class="mb-1 text-white fw-bold" style="font-family: 'Jameel Noori Nastaleeq', serif;">
                <i class="fas fa-camera-retro text-warning me-2"></i> AI رجسٹر اسکینر (AI Register Scanner)
            </h3>
            <div class="small text-white-50">
                دستی رجسٹر (Manual Register) کے صفحے کی تصویر اپلوڈ کریں — AI خودکار طریقے سے تاریخ، تفصیل اور تمام فنڈز پڑھ کر آمدن / کھاتہ میں شامل کرے گا۔
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="income.php" class="btn btn-outline-light btn-sm"><i class="fas fa-list me-1"></i> آمدن صفحہ (Income)</a>
            <a href="monthly_sheet.php?month=<?php echo $defaultMonth; ?>&year=<?php echo $defaultYear; ?>" class="btn btn-warning btn-sm text-dark fw-bold"><i class="fas fa-table me-1"></i> ماہانہ کھاتہ (Monthly Sheet)</a>
            <a href="dashboard.php" class="btn btn-light btn-sm"><i class="fas fa-arrow-right me-1"></i> ڈیش بورڈ</a>
        </div>
    </div>

    <!-- Save Result Banner -->
    <?php if ($saveSuccess): ?>
        <div class="alert alert-success shadow-sm border-success d-flex flex-wrap justify-content-between align-items-center gap-3" role="alert">
            <div>
                <h5 class="alert-heading fw-bold mb-1"><i class="fas fa-check-circle me-1"></i> اندراجات کامیابی کے ساتھ محفوظ ہو گئے!</h5>
                <div>
                    نئے اندراجات: <strong><?php echo (int)$saveSuccess['inserted']; ?></strong>
                    <?php if ((int)$saveSuccess['updated'] > 0): ?>
                        | اپڈیٹ شدہ قطاریں: <strong><?php echo (int)$saveSuccess['updated']; ?></strong>
                    <?php endif; ?>
                    | مہینہ: <strong><?php echo date('F', mktime(0, 0, 0, (int)$saveSuccess['month'], 10)) . ' ' . (int)$saveSuccess['year']; ?></strong>
                    (بقایا جات خودکار اپڈیٹ ہو چکے ہیں)
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="monthly_sheet.php?month=<?php echo urlencode($saveSuccess['month']); ?>&year=<?php echo (int)$saveSuccess['year']; ?>" class="btn btn-success btn-sm fw-bold">
                    <i class="fas fa-eye me-1"></i> ماہانہ کھاتہ دیکھیں
                </a>
                <a href="<?php echo $saveSuccess['type'] === 'expense' ? 'expenses.php' : 'income.php'; ?>" class="btn btn-outline-success btn-sm fw-bold">
                    <i class="fas fa-folder-open me-1"></i> <?php echo $saveSuccess['type'] === 'expense' ? 'اخراجات صفحہ کھولیں' : 'آمدن صفحہ کھولیں'; ?>
                </a>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($saveError !== ''): ?>
        <div class="alert alert-danger shadow-sm"><i class="fas fa-exclamation-triangle me-1"></i> <?php echo htmlspecialchars($saveError, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <!-- AI API Key Status Bar -->
    <div class="card shadow-sm border-0 mb-3 p-3" id="aiKeyCard">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <span id="aiKeyBadge" class="badge <?php echo $keyStatus['configured'] ? 'bg-success' : 'bg-danger'; ?> px-3 py-2">
                    <?php if ($keyStatus['configured']): ?>
                        <i class="fas fa-check-circle me-1"></i> Gemini AI فعال ہے (<?php echo $keyStatus['source'] === 'env' ? 'Environment Var' : 'Settings: ' . htmlspecialchars($keyStatus['masked'], ENT_QUOTES, 'UTF-8'); ?>)
                    <?php else: ?>
                        <i class="fas fa-key me-1"></i> Gemini API Key سیٹ نہیں ہے
                    <?php endif; ?>
                </span>
                <span class="small text-muted">فری گوگل Gemini API Key (بغیر کریڈٹ کارڈ) اردو ہاتھ کی تحریر بہترین پڑھتی ہے۔</span>
            </div>
            <?php if (is_admin()): ?>
                <button type="button" class="btn btn-outline-dark btn-sm" onclick="toggleKeyForm()">
                    <i class="fas fa-cog me-1"></i> <?php echo $keyStatus['configured'] ? 'API Key تبدیل کریں' : 'API Key سیٹ کریں'; ?>
                </button>
            <?php endif; ?>
        </div>

        <?php if (is_admin()): ?>
        <div id="aiKeyFormBox" class="mt-3 pt-3 border-top" style="<?php echo $keyStatus['configured'] ? 'display:none;' : ''; ?>">
            <div class="row g-2 align-items-end">
                <div class="col-md-7">
                    <label class="form-label fw-bold small">مفت Google Gemini API Key یہاں پیسٹ کریں:</label>
                    <input type="password" id="gemini_api_key_input" class="form-control" dir="ltr" placeholder="AIzaSy... (Google AI Studio سے مفت حاصل کریں)" autocomplete="off">
                    <div class="form-text">
                        کی حاصل کرنے کا طریقہ: <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">aistudio.google.com/apikey</a> کھولیں → <strong>Create API key</strong> دبائیں → کاپی کر کے یہاں محفوظ کریں۔
                        <?php if ($keyStatus['source'] === 'env'): ?>
                            <span class="text-success fw-bold">(نوٹ: اس وقت سرور کی GEMINI_API_KEY پہلے سے فعال ہے)</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-md-5 d-flex gap-2">
                    <button type="button" class="btn btn-success fw-bold" onclick="saveAdminApiKey()"><i class="fas fa-save me-1"></i> محفوظ کریں</button>
                    <?php if ($keyStatus['source'] === 'db'): ?>
                        <button type="button" class="btn btn-outline-danger" onclick="clearAdminApiKey()"><i class="fas fa-trash me-1"></i> حذف کریں</button>
                    <?php endif; ?>
                </div>
            </div>
            <div id="aiKeySaveMsg" class="small mt-2"></div>
        </div>
        <?php elseif (!$keyStatus['configured']): ?>
            <div class="alert alert-warning mt-2 mb-0 small">براہِ کرم ایڈمن (Admin) سے کہیں کہ سیٹنگز یا یہاں Gemini API Key شامل کریں۔</div>
        <?php endif; ?>
    </div>

    <!-- Step 1: Upload & Scan Settings -->
    <div class="card shadow-sm border-0 mb-3 p-3 p-md-4">
        <div class="row g-3 align-items-center">
            <div class="col-lg-5">
                <div class="ai-dropzone" id="aiDropzone" onclick="document.getElementById('registerFileInput').click()">
                    <i class="fas fa-cloud-upload-alt fa-3x text-success mb-2"></i>
                    <h5 class="fw-bold mb-1">رجسٹر کے صفحے کی تصویر اپلوڈ کریں</h5>
                    <p class="small text-muted mb-3">تصویر یہاں ڈریگ کریں، موبائل کیمرہ استعمال کریں، یا اسکرین شاٹ (Ctrl+V) پیسٹ کریں</p>
                    <div class="d-flex flex-wrap justify-content-center gap-2" onclick="event.stopPropagation()">
                        <label class="btn btn-success btn-sm fw-bold mb-0" style="cursor:pointer;">
                            <i class="fas fa-images me-1"></i> گیلری / فائل چنیں
                            <input type="file" id="registerFileInput" accept="image/*" class="d-none">
                        </label>
                        <label class="btn btn-primary btn-sm fw-bold mb-0" style="cursor:pointer;">
                            <i class="fas fa-camera me-1"></i> کیمرہ سے تصویر لیں
                            <input type="file" id="registerCameraInput" accept="image/*" capture="environment" class="d-none">
                        </label>
                    </div>
                    <div id="imageStatsBadge" class="mt-2 small text-success fw-bold" style="display:none;"></div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label fw-bold small d-block">کون سا صفحہ اسکین کر رہے ہیں؟ (Ledger Type)</label>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="scan_ledger_type" id="typeIncome" value="income" <?php echo $defaultType === 'income' ? 'checked' : ''; ?>>
                            <label class="btn btn-outline-success fw-bold" for="typeIncome"><i class="fas fa-hand-holding-usd me-1"></i> آمدن (Income Page)</label>

                            <input type="radio" class="btn-check" name="scan_ledger_type" id="typeExpense" value="expense" <?php echo $defaultType === 'expense' ? 'checked' : ''; ?>>
                            <label class="btn btn-outline-danger fw-bold" for="typeExpense"><i class="fas fa-receipt me-1"></i> اخراجات (Expenses)</label>
                        </div>
                    </div>

                    <div class="col-md-4 col-6">
                        <label class="form-label fw-bold small">مہینہ (Default Month)</label>
                        <select id="scanMonth" class="form-select">
                            <?php for ($m = 1; $m <= 12; $m++):
                                $mp = str_pad((string)$m, 2, '0', STR_PAD_LEFT);
                            ?>
                                <option value="<?php echo $mp; ?>" <?php echo $mp === $defaultMonth ? 'selected' : ''; ?>><?php echo date('F', mktime(0, 0, 0, $m, 10)); ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="col-md-4 col-6">
                        <label class="form-label fw-bold small">سال (Default Year)</label>
                        <select id="scanYear" class="form-select">
                            <?php for ($y = 2024; $y <= 2050; $y++): ?>
                                <option value="<?php echo $y; ?>" <?php echo $y === $defaultYear ? 'selected' : ''; ?>><?php echo $y; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="col-md-4 col-12">
                        <label class="form-label fw-bold small">اسکین کوالٹی (Accuracy)</label>
                        <select id="scanResolution" class="form-select">
                            <option value="high" selected>تیز اور معیاری (High Detail)</option>
                            <option value="ultra_high">باریک ہاتھ کی تحریر (Ultra High)</option>
                        </select>
                    </div>

                    <div class="col-12">
                        <button type="button" id="btnRunAiScan" class="btn btn-dark btn-lg w-100 fw-bold py-2" onclick="runAiScan()" disabled>
                            <i class="fas fa-wand-magic-sparkles text-warning me-2"></i> AI سے رجسٹر اسکین کریں (Scan Page with AI)
                        </button>
                        <div id="scanProgressAlert" class="mt-2" style="display:none;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Step 2: Side-by-Side Image Preview & Editable Extracted Rows -->
    <div id="workspaceSection" style="display:none;">
        <div class="row g-3">
            <!-- Photo Viewer Column -->
            <div class="col-lg-4">
                <div class="card shadow-sm border-0 p-3 ai-sticky-viewer">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold mb-0"><i class="fas fa-image text-primary me-1"></i> اپلوڈ شدہ صفحہ</h6>
                        <div class="btn-group btn-group-sm" dir="ltr">
                            <button type="button" class="btn btn-outline-secondary" title="Rotate Left" onclick="rotateLoadedImage(-90)"><i class="fas fa-undo"></i></button>
                            <button type="button" class="btn btn-outline-secondary" title="Rotate Right" onclick="rotateLoadedImage(90)"><i class="fas fa-redo"></i></button>
                            <button type="button" class="btn btn-outline-secondary" title="Zoom Out" onclick="adjustZoom(-0.2)"><i class="fas fa-search-minus"></i></button>
                            <button type="button" class="btn btn-outline-secondary" title="Zoom In" onclick="adjustZoom(0.2)"><i class="fas fa-search-plus"></i></button>
                            <button type="button" class="btn btn-outline-secondary" title="Reset Zoom" onclick="resetZoom()">100%</button>
                        </div>
                    </div>
                    <div class="ai-preview-frame" id="previewFrame">
                        <img id="previewImg" src="" alt="Register Preview">
                    </div>
                    <div id="aiMetaBox" class="mt-3 p-2 rounded bg-light border small" style="display:none;"></div>
                </div>
            </div>

            <!-- Extracted Entries Review & Save Column -->
            <div class="col-lg-8">
                <div class="card shadow-sm border-0 p-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                        <div>
                            <h5 class="fw-bold mb-0"><i class="fas fa-table text-success me-1"></i> اسکین شدہ اندراجات (Review Before Save)</h5>
                            <small class="text-muted">محفوظ کرنے سے پہلے کوئی بھی تاریخ، نام یا رقم آسانی سے تبدیل یا چیک کر سکتے ہیں۔</small>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-success btn-sm fw-bold" onclick="addEmptyScanRow()">
                                <i class="fas fa-plus me-1"></i> قطار شامل کریں
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="refreshDuplicateChecks()">
                                <i class="fas fa-sync me-1"></i> ڈپلیکیٹ چیک
                            </button>
                        </div>
                    </div>

                    <div id="totalComparisonBanner" class="alert alert-info py-2 px-3 small mb-3" style="display:none;"></div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-sm ai-review-table mb-2" id="scanReviewTable">
                            <thead>
                                <tr>
                                    <th width="4%">✓</th>
                                    <th width="13%">تاریخ</th>
                                    <th>تفصیل (Title)</th>
                                    <th width="11%">کیش (Cash)</th>
                                    <th width="9%">درگاہ</th>
                                    <th width="9%">قبرستان</th>
                                    <th width="9%">مسجد</th>
                                    <th width="9%">عرس</th>
                                    <th width="13%">حالت / ایکشن</th>
                                    <th width="5%">حذف</th>
                                </tr>
                            </thead>
                            <tbody id="scanReviewBody"></tbody>
                            <tfoot>
                                <tr class="table-success fw-bold text-center">
                                    <td colspan="3">منتخب اندراجات کا کل میزان (Selected Total)</td>
                                    <td id="revTotCash">0</td>
                                    <td id="revTotDargah">0</td>
                                    <td id="revTotQabristan">0</td>
                                    <td id="revTotMasjid">0</td>
                                    <td id="revTotUrs">0</td>
                                    <td colspan="2" id="revSelectedCount">0 قطاریں</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <form method="POST" id="saveEntriesForm" onsubmit="return prepareEntriesSaveSubmit();">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="save_entries">
                        <input type="hidden" name="ledger_type" id="saveLedgerType" value="<?php echo $defaultType; ?>">
                        <input type="hidden" name="target_month" id="saveTargetMonth" value="<?php echo $defaultMonth; ?>">
                        <input type="hidden" name="target_year" id="saveTargetYear" value="<?php echo $defaultYear; ?>">
                        <input type="hidden" name="entries_json" id="saveEntriesJson" value="[]">

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-3 border-top">
                            <div class="small text-muted">
                                <i class="fas fa-info-circle me-1"></i> منتخب اندراجات براہِ راست <strong>ماہانہ کھاتہ</strong> اور <strong>آمدن صفحہ</strong> میں شامل ہوں گے۔
                            </div>
                            <button type="submit" class="btn btn-success btn-lg fw-bold px-4" id="btnSaveEntries">
                                <i class="fas fa-save me-2"></i> تصدیق شدہ اندراجات محفوظ کریں
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<datalist id="tanzeemIncomeSuggestions">
    <?php foreach ($fixedIncomeList as $item): ?>
        <option value="<?php echo htmlspecialchars($item, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endforeach; ?>
    <option value="عمر خطاب درہ والا">
    <option value="چندہ جمعہ">
</datalist>
<datalist id="tanzeemExpenseSuggestions">
    <?php foreach ($fixedExpenseList as $item): ?>
        <option value="<?php echo htmlspecialchars($item, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endforeach; ?>
</datalist>

<script>
const AI_CSRF = <?php echo json_encode($csrfToken); ?>;
const IS_ADMIN_USER = <?php echo is_admin() ? 'true' : 'false'; ?>;
let preparedBase64 = '';
let preparedMime = 'image/jpeg';
let loadedCanvasImage = null;
let currentRotation = 0;
let currentZoom = 1;
let lastPrintedTotal = 0;
let scanRows = [];

function toggleKeyForm() {
    const box = document.getElementById('aiKeyFormBox');
    if (box) box.style.display = (box.style.display === 'none') ? 'block' : 'none';
}

async function saveAdminApiKey() {
    const input = document.getElementById('gemini_api_key_input');
    const keyVal = input ? input.value.trim() : '';
    if (!keyVal) {
        alert('براہِ کرم Gemini API Key درج کریں۔');
        return;
    }
    await submitKeyChange(keyVal);
    if (input) input.value = '';
}

async function clearAdminApiKey() {
    if (!confirm('کیا آپ واقعی محفوظ شدہ Gemini API Key حذف کرنا چاہتے ہیں؟')) return;
    await submitKeyChange('');
}

async function submitKeyChange(keyVal) {
    const msgEl = document.getElementById('aiKeySaveMsg');
    const badge = document.getElementById('aiKeyBadge');
    const fd = new FormData();
    fd.append('ajax', '1');
    fd.append('action', 'save_key');
    fd.append('csrf_token', AI_CSRF);
    fd.append('gemini_api_key', keyVal);

    try {
        const res = await fetch('ai_income_scan.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.ok) {
            msgEl.innerHTML = `<span class="text-danger fw-bold">${escapeHtml(data.error || 'خرابی')}</span>`;
            return;
        }
        const st = data.key_status;
        if (st.configured) {
            badge.className = 'badge bg-success px-3 py-2';
            badge.innerHTML = `<i class="fas fa-check-circle me-1"></i> Gemini AI فعال ہے (${st.source === 'env' ? 'Environment Var' : 'Settings: ' + escapeHtml(st.masked)})`;
            msgEl.innerHTML = '<span class="text-success fw-bold">API Key محفوظ ہو گئی! اب آپ تصویر اسکین کر سکتے ہیں۔</span>';
            setTimeout(() => { document.getElementById('aiKeyFormBox').style.display = 'none'; }, 1200);
        } else {
            badge.className = 'badge bg-danger px-3 py-2';
            badge.innerHTML = '<i class="fas fa-key me-1"></i> Gemini API Key سیٹ نہیں ہے';
            msgEl.innerHTML = '<span class="text-warning fw-bold">API Key حذف کر دی گئی۔</span>';
        }
    } catch (e) {
        msgEl.innerHTML = '<span class="text-danger fw-bold">نیٹ ورک خرابی۔</span>';
    }
}

// File Input, Camera Input, Drag & Drop, and Paste Handling
['registerFileInput', 'registerCameraInput'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
        el.addEventListener('change', (e) => {
            if (e.target.files && e.target.files[0]) {
                handleSelectedFile(e.target.files[0]);
            }
        });
    }
});

const dropzone = document.getElementById('aiDropzone');
if (dropzone) {
    ['dragenter', 'dragover'].forEach(evt => {
        dropzone.addEventListener(evt, (e) => {
            e.preventDefault();
            dropzone.classList.add('drag-over');
        });
    });
    ['dragleave', 'drop'].forEach(evt => {
        dropzone.addEventListener(evt, (e) => {
            e.preventDefault();
            dropzone.classList.remove('drag-over');
        });
    });
    dropzone.addEventListener('drop', (e) => {
        const files = e.dataTransfer && e.dataTransfer.files;
        if (files && files[0]) handleSelectedFile(files[0]);
    });
}

document.addEventListener('paste', (e) => {
    const items = (e.clipboardData || {}).items || [];
    for (const item of items) {
        if (item.type && item.type.startsWith('image/')) {
            const file = item.getAsFile();
            if (file) {
                handleSelectedFile(file);
                break;
            }
        }
    }
});

function handleSelectedFile(file) {
    if (!file.type.startsWith('image/')) {
        alert('براہِ کرم صرف تصویر (JPG/PNG/WebP) منتخب کریں۔');
        return;
    }

    const origKB = Math.round(file.size / 1024);
    const reader = new FileReader();
    reader.onload = function(evt) {
        const img = new Image();
        img.onload = function() {
            loadedCanvasImage = img;
            currentRotation = 0;
            currentZoom = 1;
            renderCompressedImage(origKB);
        };
        img.src = evt.target.result;
    };
    reader.readAsDataURL(file);
}

function renderCompressedImage(origKB = null) {
    if (!loadedCanvasImage) return;
    const maxDim = 2000;
    let srcW = loadedCanvasImage.naturalWidth || loadedCanvasImage.width;
    let srcH = loadedCanvasImage.naturalHeight || loadedCanvasImage.height;

    const scale = Math.min(1, maxDim / Math.max(srcW, srcH));
    const drawW = Math.max(1, Math.round(srcW * scale));
    const drawH = Math.max(1, Math.round(srcH * scale));

    const rot = ((currentRotation % 360) + 360) % 360;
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
    ctx.drawImage(loadedCanvasImage, -drawW / 2, -drawH / 2, drawW, drawH);

    // Progressive JPEG compression to safely stay well under Vercel 4.5MB payload cap
    let quality = 0.86;
    let dataUrl = canvas.toDataURL('image/jpeg', quality);
    if (dataUrl.length > 2600000) {
        quality = 0.72;
        dataUrl = canvas.toDataURL('image/jpeg', quality);
    }

    preparedMime = 'image/jpeg';
    preparedBase64 = dataUrl.split(',')[1];
    const compKB = Math.round((preparedBase64.length * 3) / 4 / 1024);

    const previewImg = document.getElementById('previewImg');
    previewImg.src = dataUrl;
    previewImg.style.transform = `scale(${currentZoom})`;

    document.getElementById('workspaceSection').style.display = 'block';
    document.getElementById('btnRunAiScan').disabled = false;

    const badge = document.getElementById('imageStatsBadge');
    badge.style.display = 'block';
    badge.innerText = origKB ? `تیار شدہ تصویر: ${compKB} KB (اصل: ${origKB} KB)` : `تیار شدہ تصویر: ${compKB} KB (Rotated ${rot}°)`;
}

function rotateLoadedImage(deg) {
    currentRotation += deg;
    renderCompressedImage();
}

function adjustZoom(delta) {
    currentZoom = Math.min(3.0, Math.max(0.5, +(currentZoom + delta).toFixed(2)));
    document.getElementById('previewImg').style.transform = `scale(${currentZoom})`;
}

function resetZoom() {
    currentZoom = 1;
    document.getElementById('previewImg').style.transform = 'scale(1)';
}

function getSelectedLedgerType() {
    return document.getElementById('typeExpense').checked ? 'expense' : 'income';
}

async function runAiScan() {
    if (!preparedBase64) {
        alert('پہلے رجسٹر کی تصویر منتخب کریں۔');
        return;
    }

    const btn = document.getElementById('btnRunAiScan');
    const prog = document.getElementById('scanProgressAlert');
    const ledgerType = getSelectedLedgerType();
    const month = document.getElementById('scanMonth').value;
    const year = document.getElementById('scanYear').value;
    const resolution = document.getElementById('scanResolution').value;

    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> AI تصویر پڑھ رہا ہے... برائے مہربانی انتظار کریں';
    prog.style.display = 'block';
    prog.className = 'alert alert-info py-2 small mt-2 mb-0';
    prog.innerText = 'تصویر محفوظ طریقے سے Gemini Vision کو بھیجی جا رہی ہے (عام طور پر 4 تا 12 سیکنڈ)...';

    const fd = new FormData();
    fd.append('ajax', '1');
    fd.append('action', 'scan');
    fd.append('csrf_token', AI_CSRF);
    fd.append('image_data', preparedBase64);
    fd.append('mime_type', preparedMime);
    fd.append('ledger_type', ledgerType);
    fd.append('month', month);
    fd.append('year', year);
    fd.append('resolution', resolution);

    try {
        const res = await fetch('ai_income_scan.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.ok) {
            prog.className = 'alert alert-danger py-2 small mt-2 mb-0';
            prog.innerText = data.error || 'اسکین کرنے میں خرابی پیش آئی۔';
            if (data.needs_key && IS_ADMIN_USER) {
                const box = document.getElementById('aiKeyFormBox');
                if (box) box.style.display = 'block';
            }
            return;
        }

        if (data.effective_month) document.getElementById('scanMonth').value = data.effective_month;
        if (data.effective_year) document.getElementById('scanYear').value = String(data.effective_year);
        if (data.page_type === 'expense' && ledgerType === 'income') {
            prog.className = 'alert alert-warning py-2 small mt-2 mb-0';
            prog.innerHTML = 'AI کے مطابق یہ صفحہ <strong>اخراجات (Expense)</strong> کا لگتا ہے — براہِ کرم محفوظ کرنے سے پہلے تسلی کر لیں۔';
        } else {
            prog.className = 'alert alert-success py-2 small mt-2 mb-0';
            prog.innerText = `کامیابی! ${data.entries.length} اندراجات نکال لیے گئے ہیں (${data.model})۔ نیچے جدول میں چیک کر کے محفوظ کریں۔`;
        }

        lastPrintedTotal = parseFloat(data.printed_total_cash || 0) || 0;
        const metaBox = document.getElementById('aiMetaBox');
        metaBox.style.display = 'block';
        metaBox.innerHTML = `
            <div><strong>ماڈل:</strong> ${escapeHtml(data.model || '')} | <strong>شناخت شدہ قسم:</strong> ${escapeHtml(data.page_type || '')}</div>
            ${data.detected_month ? `<div><strong>صفحہ سے پکڑا گیا مہینہ/سال:</strong> ${escapeHtml(data.effective_month)} / ${escapeHtml(String(data.effective_year))}</div>` : ''}
            ${lastPrintedTotal > 0 ? `<div><strong>رجسٹر پر لکھا ہوا ٹوٹل:</strong> ${lastPrintedTotal.toLocaleString()}</div>` : ''}
            ${data.notes ? `<div class="mt-1 text-muted"><strong>AI نوٹ:</strong> ${escapeHtml(data.notes)}</div>` : ''}
        `;

        scanRows = (data.entries || []).map(r => ({
            include: true,
            date: r.date || `${year}-${month}-01`,
            title: r.title || '',
            cash: parseFloat(r.cash || 0) || 0,
            dargah: parseFloat(r.dargah || 0) || 0,
            qabristan: parseFloat(r.qabristan || 0) || 0,
            masjid: parseFloat(r.masjid || 0) || 0,
            urs: parseFloat(r.urs || 0) || 0,
            confidence: r.confidence || 'medium',
            match_status: r.match_status || 'new',
            matched_id: r.matched_id || null,
            save_mode: (r.match_status === 'empty_fixed_slot') ? 'update' : 'insert',
        }));

        renderReviewTable();
        document.getElementById('scanReviewTable').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } catch (e) {
        prog.className = 'alert alert-danger py-2 small mt-2 mb-0';
        prog.innerText = 'سرور یا نیٹ ورک سے رابطہ نہیں ہو سکا: ' + e.message;
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-wand-magic-sparkles text-warning me-2"></i> AI سے رجسٹر اسکین کریں (Scan Page with AI)';
    }
}

function renderReviewTable() {
    const tbody = document.getElementById('scanReviewBody');
    const ledgerType = getSelectedLedgerType();
    const listId = ledgerType === 'expense' ? 'tanzeemExpenseSuggestions' : 'tanzeemIncomeSuggestions';
    tbody.innerHTML = '';

    if (scanRows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="10" class="text-center text-muted py-4">کوئی اندراج نہیں ملا۔ تصویر گھما کر دوبارہ اسکین کریں یا "+ قطار شامل کریں" استعمال کریں۔</td></tr>';
        updateReviewTotals();
        return;
    }

    scanRows.forEach((row, idx) => {
        const tr = document.createElement('tr');
        if (row.confidence === 'low') tr.className = 'table-warning';
        else if (row.match_status === 'possible_duplicate') tr.className = 'table-danger bg-opacity-10';

        let statusHtml = `<span class="badge bg-success-subtle text-success border border-success-subtle">نیا اندراج</span>`;
        if (row.match_status === 'empty_fixed_slot' && row.matched_id) {
            statusHtml = `
                <select class="form-select form-select-sm py-0" style="font-size:11px;" onchange="scanRows[${idx}].save_mode=this.value">
                    <option value="update" ${row.save_mode==='update'?'selected':''}>خالی خانہ اپڈیٹ</option>
                    <option value="insert" ${row.save_mode==='insert'?'selected':''}>نئی قطار ڈالیں</option>
                </select>`;
        } else if (row.match_status === 'possible_duplicate' && row.matched_id) {
            statusHtml = `
                <div class="text-danger fw-bold" style="font-size:11px;">ممکنہ ڈپلیکیٹ</div>
                <select class="form-select form-select-sm py-0 mt-1" style="font-size:11px;" onchange="scanRows[${idx}].save_mode=this.value">
                    <option value="insert" ${row.save_mode==='insert'?'selected':''}>پھر بھی شامل کریں</option>
                    <option value="update" ${row.save_mode==='update'?'selected':''}>موجودہ اپڈیٹ کریں</option>
                </select>`;
        } else if (row.confidence === 'low') {
            statusHtml = `<span class="badge bg-warning text-dark">چیک کریں (Low)</span>`;
        }

        tr.innerHTML = `
            <td class="text-center">
                <input type="checkbox" class="form-check-input" ${row.include ? 'checked' : ''} onchange="scanRows[${idx}].include=this.checked; updateReviewTotals();">
            </td>
            <td><input type="date" class="ai-cell-input" value="${escapeHtml(row.date)}" onchange="scanRows[${idx}].date=this.value"></td>
            <td><input type="text" list="${listId}" class="ai-cell-input text-end px-2" style="text-align:right;" value="${escapeHtml(row.title)}" oninput="scanRows[${idx}].title=this.value"></td>
            <td><input type="number" step="0.01" min="0" class="ai-cell-input" value="${row.cash || ''}" oninput="onCashEdited(${idx}, this.value)"></td>
            <td><input type="number" step="0.01" min="0" class="ai-cell-input" value="${row.dargah || ''}" oninput="onFundEdited(${idx}, 'dargah', this.value)"></td>
            <td><input type="number" step="0.01" min="0" class="ai-cell-input" value="${row.qabristan || ''}" oninput="onFundEdited(${idx}, 'qabristan', this.value)"></td>
            <td><input type="number" step="0.01" min="0" class="ai-cell-input" value="${row.masjid || ''}" oninput="onFundEdited(${idx}, 'masjid', this.value)"></td>
            <td><input type="number" step="0.01" min="0" class="ai-cell-input" value="${row.urs || ''}" oninput="onFundEdited(${idx}, 'urs', this.value)"></td>
            <td class="text-center">${statusHtml}</td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeScanRow(${idx})"><i class="fas fa-times"></i></button>
            </td>
        `;
        tbody.appendChild(tr);
    });

    updateReviewTotals();
}

function onCashEdited(idx, val) {
    scanRows[idx].cash = parseFloat(val) || 0;
    updateReviewTotals();
}

function onFundEdited(idx, fundKey, val) {
    const r = scanRows[idx];
    const oldSubSum = (r.dargah || 0) + (r.qabristan || 0) + (r.masjid || 0) + (r.urs || 0);
    const keepSynced = (r.cash === 0 || Math.abs(r.cash - oldSubSum) < 0.01);
    r[fundKey] = parseFloat(val) || 0;
    if (keepSynced) {
        r.cash = +((r.dargah || 0) + (r.qabristan || 0) + (r.masjid || 0) + (r.urs || 0)).toFixed(2);
        const rowTr = document.getElementById('scanReviewBody').children[idx];
        if (rowTr) {
            const cashInput = rowTr.querySelectorAll('input[type="number"]')[0];
            if (cashInput) cashInput.value = r.cash || '';
        }
    }
    updateReviewTotals();
}

function addEmptyScanRow() {
    const m = document.getElementById('scanMonth').value;
    const y = document.getElementById('scanYear').value;
    scanRows.push({
        include: true,
        date: `${y}-${m}-01`,
        title: '',
        cash: 0,
        dargah: 0,
        qabristan: 0,
        masjid: 0,
        urs: 0,
        confidence: 'high',
        match_status: 'new',
        matched_id: null,
        save_mode: 'insert',
    });
    renderReviewTable();
}

function removeScanRow(idx) {
    scanRows.splice(idx, 1);
    renderReviewTable();
}

function updateReviewTotals() {
    let tot = { cash: 0, dargah: 0, qabristan: 0, masjid: 0, urs: 0 };
    let count = 0;
    for (const r of scanRows) {
        if (!r.include) continue;
        count++;
        tot.cash += parseFloat(r.cash || 0) || 0;
        tot.dargah += parseFloat(r.dargah || 0) || 0;
        tot.qabristan += parseFloat(r.qabristan || 0) || 0;
        tot.masjid += parseFloat(r.masjid || 0) || 0;
        tot.urs += parseFloat(r.urs || 0) || 0;
    }

    document.getElementById('revTotCash').innerText = Math.round(tot.cash).toLocaleString();
    document.getElementById('revTotDargah').innerText = Math.round(tot.dargah).toLocaleString();
    document.getElementById('revTotQabristan').innerText = Math.round(tot.qabristan).toLocaleString();
    document.getElementById('revTotMasjid').innerText = Math.round(tot.masjid).toLocaleString();
    document.getElementById('revTotUrs').innerText = Math.round(tot.urs).toLocaleString();
    document.getElementById('revSelectedCount').innerText = `${count} قطاریں`;

    const cmpBanner = document.getElementById('totalComparisonBanner');
    if (lastPrintedTotal > 0 && count > 0) {
        const diff = Math.round(tot.cash - lastPrintedTotal);
        cmpBanner.style.display = 'block';
        if (Math.abs(diff) < 1) {
            cmpBanner.className = 'alert alert-success py-2 px-3 small mb-3';
            cmpBanner.innerHTML = `<i class="fas fa-check-double me-1"></i> بہترین! اسکین شدہ کل کیش (${Math.round(tot.cash).toLocaleString()}) رجسٹر کے پرنٹڈ ٹوٹل (${Math.round(lastPrintedTotal).toLocaleString()}) سے بالکل مطابقت رکھتا ہے۔`;
        } else {
            cmpBanner.className = 'alert alert-warning py-2 px-3 small mb-3';
            cmpBanner.innerHTML = `<i class="fas fa-balance-scale me-1"></i> رجسٹر ٹوٹل (${Math.round(lastPrintedTotal).toLocaleString()}) بمقابلہ اسکین ٹوٹل (${Math.round(tot.cash).toLocaleString()}) میں فرق: <strong>${diff.toLocaleString()}</strong> — برائے مہربانی کوئی رقم چیک کر لیں۔`;
        }
    } else {
        cmpBanner.style.display = 'none';
    }
}

async function refreshDuplicateChecks() {
    if (!scanRows.length) return;
    const fd = new FormData();
    fd.append('ajax', '1');
    fd.append('action', 'check_duplicates');
    fd.append('csrf_token', AI_CSRF);
    fd.append('ledger_type', getSelectedLedgerType());
    fd.append('month', document.getElementById('scanMonth').value);
    fd.append('year', document.getElementById('scanYear').value);
    fd.append('entries_json', JSON.stringify(scanRows));

    try {
        const res = await fetch('ai_income_scan.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.ok && Array.isArray(data.entries)) {
            scanRows = data.entries.map((r, i) => ({
                ...scanRows[i],
                match_status: r.match_status || 'new',
                matched_id: r.matched_id || null,
                save_mode: (r.match_status === 'empty_fixed_slot') ? 'update' : (scanRows[i].save_mode || 'insert'),
            }));
            renderReviewTable();
        }
    } catch (e) { /* Ignore silent refresh errors */ }
}

function prepareEntriesSaveSubmit() {
    const selected = scanRows.filter(r => r.include && (r.title || '').trim() !== '' && (parseFloat(r.cash || 0) > 0 || (parseFloat(r.dargah||0)+parseFloat(r.qabristan||0)+parseFloat(r.masjid||0)+parseFloat(r.urs||0)) > 0));
    if (selected.length === 0) {
        alert('محفوظ کرنے کے لیے کم از کم ایک درست اندراج (نام اور رقم کے ساتھ) منتخب کریں۔');
        return false;
    }
    document.getElementById('saveLedgerType').value = getSelectedLedgerType();
    document.getElementById('saveTargetMonth').value = document.getElementById('scanMonth').value;
    document.getElementById('saveTargetYear').value = document.getElementById('scanYear').value;
    document.getElementById('saveEntriesJson').value = JSON.stringify(selected);
    return true;
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
</script>

<?php include 'footer.php'; ?>
