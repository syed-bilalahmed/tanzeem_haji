<?php
include __DIR__ . '/config.php';
include_once __DIR__ . '/auth_session.php';

if (!has_permission('rents')) {
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view rent details.</div>");
}

$can_rents_edit = has_permission('rents_edit');
$table_colspan = $can_rents_edit ? 9 : 8;

include __DIR__ . '/header.php';

// Tab Selection (default: summary)
$tab = isset($_GET['tab']) ? $_GET['tab'] : 'summary';

// Month Mapping for Urdu support
$month_map = [
    'January' => 'جنوری',
    'February' => 'فروری',
    'March' => 'مارچ',
    'April' => 'اپریل',
    'May' => 'مئی',
    'June' => 'جون',
    'July' => 'جولائی',
    'August' => 'اگست',
    'September' => 'ستمبر',
    'October' => 'اکتوبر',
    'November' => 'نومبر',
    'December' => 'دسمبر'
];

// Determine selected month and year
$current_month_str = date('F Y');
if (
    isset($_GET['month_name'], $_GET['month_year']) &&
    isset($month_map[$_GET['month_name']]) &&
    preg_match('/^\d{4}$/', $_GET['month_year'])
) {
    $selected_month_name = $_GET['month_name'];
    $selected_month_year = $_GET['month_year'];
    $selected_month = $selected_month_name . ' ' . $selected_month_year;
} else {
    $selected_month = isset($_GET['month']) ? $_GET['month'] : $current_month_str;
    if (preg_match('/^([A-Za-z]+)\s+(\d{4})$/', $selected_month, $m) && isset($month_map[$m[1]])) {
        $selected_month_name = $m[1];
        $selected_month_year = $m[2];
    } else {
        $selected_month_name = date('F');
        $selected_month_year = date('Y');
        $selected_month = $selected_month_name . ' ' . $selected_month_year;
    }
}

$selected_month_urdu = $month_map[$selected_month_name] . ' ' . $selected_month_year;
$selected_month_number = (int) date('n', strtotime($selected_month_name . ' 1'));

if (isset($_GET['month_year'])) {
    $selected_year = $_GET['month_year'];
} elseif (isset($_GET['year'])) {
    $selected_year = $_GET['year'];
} else {
    $selected_year = date('Y');
}

// Fetch active renters
$renters_stmt = $pdo->query("SELECT * FROM renters WHERE status='active' ORDER BY id ASC");
$all_renters = $renters_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch all collections in memory with renter details joined
$all_collections_stmt = $pdo->query("
    SELECT rc.*, r.shop_no, r.shop_name, r.shopkeeper_name, r.monthly_rent as renter_monthly_rent
    FROM rent_collections rc
    JOIN renters r ON rc.renter_id = r.id
    ORDER BY rc.id DESC
");
$all_collections = $all_collections_stmt->fetchAll(PDO::FETCH_ASSOC);

// Helper functions for month parsing and checking coverage
if (!function_exists('parse_month_year')) {
    function parse_month_year($str, $fallback_year = null) {
        $str = trim((string)$str);
        if ($str === '') return null;
        $str = preg_replace('/[\/_-]+/u', ' ', $str);
        $str = preg_replace('/\s+/u', ' ', trim($str));
        $parts = preg_split('/\s+/u', $str);
        if (!$parts || count($parts) > 2) return null;
        
        $month_token = mb_strtolower($parts[0], 'UTF-8');
        if (count($parts) === 2 && preg_match('/^\d{4}$/', $parts[1])) {
            $year = (int)$parts[1];
        } else {
            $year = ($fallback_year !== null) ? (int)$fallback_year : (int)date('Y');
        }
        
        $month_map_local = [
            'january' => 1, 'jan' => 1, 'jany' => 1, 'جنوری' => 1,
            'february' => 2, 'feb' => 2, 'feburary' => 2, 'febuary' => 2, 'فروری' => 2,
            'march' => 3, 'mar' => 3, 'مارچ' => 3,
            'april' => 4, 'apr' => 4, 'اپریل' => 4,
            'may' => 5, 'مئی' => 5,
            'june' => 6, 'jun' => 6, 'جون' => 6,
            'july' => 7, 'jul' => 7, 'جولائی' => 7,
            'august' => 8, 'aug' => 8, 'اگست' => 8,
            'september' => 9, 'sep' => 9, 'sept' => 9, 'ستمبر' => 9,
            'october' => 10, 'oct' => 10, 'اکتوبر' => 10,
            'november' => 11, 'nov' => 11, 'نومبر' => 11,
            'december' => 12, 'dec' => 12, 'decmber' => 12, 'دسمبر' => 12
        ];
        
        if (isset($month_map_local[$month_token])) {
            return ['month' => $month_map_local[$month_token], 'year' => $year];
        }
        return null;
    }
}

if (!function_exists('is_month_covered')) {
    function is_month_covered($from_str, $to_str, $target_m, $target_y, $fallback_year = null) {
        $from = parse_month_year($from_str, $fallback_year);
        if (!$from) return false;
        $to = !empty($to_str) ? parse_month_year($to_str, $fallback_year) : $from;
        if (!$to) return false;
        
        $from_val = $from['year'] * 12 + $from['month'];
        $to_val = $to['year'] * 12 + $to['month'];
        $target_val = $target_y * 12 + $target_m;
        
        if ($from_val <= $to_val) {
            return $target_val >= $from_val && $target_val <= $to_val;
        } else {
            return $target_val >= $to_val && $target_val <= $from_val;
        }
    }
}

// Group collections by renter for quick in-memory lookup
$collections_by_renter = [];
foreach ($all_collections as $col) {
    $collections_by_renter[$col['renter_id']][] = $col;
}

// Filter Monthly Collections in-memory using is_month_covered
$monthly_records = [];
$total_monthly_received = 0;
foreach ($all_collections as $rc) {
    $r_date = strtotime($rc['receipt_date']);
    $r_year = $r_date ? date('Y', $r_date) : null;
    if (is_month_covered($rc['month_from'], $rc['month_to'], $selected_month_number, (int)$selected_month_year, $r_year)) {
        $monthly_records[] = $rc;
        $total_monthly_received += $rc['amount_received'];
    }
}

// Calculate Dashboard Stats
$total_expected_monthly = 0;
foreach ($all_renters as $r) {
    $total_expected_monthly += $r['monthly_rent'];
}

$total_current_month_received = 0;
foreach ($all_collections as $rc) {
    $r_date = strtotime($rc['receipt_date']);
    if ($r_date && date('m', $r_date) === date('m') && date('Y', $r_date) === date('Y')) {
        $total_current_month_received += $rc['amount_received'];
    }
}

$total_selected_year_received = 0;
foreach ($all_collections as $rc) {
    $r_date = strtotime($rc['receipt_date']);
    if ($r_date && date('Y', $r_date) === (string)$selected_year) {
        $total_selected_year_received += $rc['amount_received'];
    }
}

// Calculate outstanding arrears (remaining balance of latest receipt for each renter)
$total_outstanding_arrears = 0;
$latest_receipts_by_renter = [];
foreach ($all_collections as $rc) {
    $renter_id = $rc['renter_id'];
    if (!isset($latest_receipts_by_renter[$renter_id]) || strtotime($rc['receipt_date']) > strtotime($latest_receipts_by_renter[$renter_id]['receipt_date'])) {
        $latest_receipts_by_renter[$renter_id] = $rc;
    }
}
foreach ($latest_receipts_by_renter as $renter_id => $rc) {
    $total_outstanding_arrears += $rc['remaining_balance'];
}

// Calculate monthly breakdown of the selected year
$monthly_breakdown = [];
for ($m = 1; $m <= 12; $m++) {
    $monthly_breakdown[$m] = ['count' => 0, 'received' => 0];
}
foreach ($all_collections as $rc) {
    $r_date = strtotime($rc['receipt_date']);
    if ($r_date && date('Y', $r_date) === (string)$selected_year) {
        $m = (int)date('n', $r_date);
        $monthly_breakdown[$m]['count']++;
        $monthly_breakdown[$m]['received'] += $rc['amount_received'];
    }
}

// Calculate Unpaid renters list for selected month
$unpaid_renters = [];
$paid_renters_count = 0;
foreach ($all_renters as $renter) {
    $has_paid = false;
    $renter_id = $renter['id'];
    if (isset($collections_by_renter[$renter_id])) {
        foreach ($collections_by_renter[$renter_id] as $rc) {
            $r_date = strtotime($rc['receipt_date']);
            $r_year = $r_date ? date('Y', $r_date) : null;
            if (is_month_covered($rc['month_from'], $rc['month_to'], $selected_month_number, (int)$selected_month_year, $r_year)) {
                $has_paid = true;
                break;
            }
        }
    }
    if ($has_paid) {
        $paid_renters_count++;
    } else {
        $unpaid_renters[] = $renter;
    }
}
?>

<!-- Premium Grid-Aligned Header Row -->
<div class="row mb-4 align-items-center g-2 no-print">
    <div class="col-12 col-md-5 d-flex align-items-center flex-wrap gap-2">
        <a href="dashboard.php" onclick="return tanzeemGoBack('dashboard.php', event)" class="btn btn-outline-secondary btn-sm tanzeem-back-btn"><i class="fas fa-arrow-right"></i> واپس (Back)</a>
        <h2 class="section-title mb-0">کرایہ کی تفصیلات (Rents Detail)</h2>
    </div>
    <div class="col-12 col-md-7 d-flex flex-wrap justify-content-md-end gap-2">
        <?php if($can_rents_edit): ?>
        <a href="generate_rent_receipt.php" class="btn btn-warning"><i class="fas fa-receipt me-1"></i> سنگل رسید (Single Receipt)</a>
        <a href="generate_rent_receipts_batch.php" class="btn btn-success"><i class="fas fa-file-invoice-dollar me-1"></i> بیچ رسیدیں (Batch Receipts)</a>
        <?php endif; ?>
        <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary"><i class="fas fa-print me-1"></i> پرنٹ (Print)</button>
    </div>
</div>

<!-- Tabs Navigation (Bootstrap Grid-Aligned) -->
<ul class="nav nav-tabs no-print mb-4">
    <li class="nav-item">
        <a class="nav-link <?php echo $tab == 'summary' ? 'active fw-bold' : ''; ?>" href="rents_detail.php?tab=summary"><i class="fas fa-chart-pie me-1"></i> خلاصہ (Summary)</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo $tab == 'monthly' ? 'active fw-bold' : ''; ?>" href="rents_detail.php?tab=monthly"><i class="fas fa-calendar-alt me-1"></i> ماہانہ تفصیل (Monthly)</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo $tab == 'yearly' ? 'active fw-bold' : ''; ?>" href="rents_detail.php?tab=yearly"><i class="fas fa-th me-1"></i> سالانہ تفصیل (Yearly Grid)</a>
    </li>
</ul>

<div class="tab-content">
    
    <?php if ($tab == 'summary'): ?>
    <!-- === SUMMARY DASHBOARD TAB === -->
    
    <!-- Filter Card -->
    <div class="card border-0 shadow-sm p-4 mb-4 no-print rents-filter-box">
        <form method="GET" class="row align-items-end g-2">
            <input type="hidden" name="tab" value="summary">
            <div class="col-md-4">
                <label class="form-label fw-bold">سال منتخب کریں (Select Year):</label>
                <select name="year" class="form-select">
                    <?php for($yr = date('Y') + 1; $yr >= 2024; $yr--): ?>
                        <option value="<?php echo $yr; ?>" <?php echo (string)$selected_year === (string)$yr ? 'selected' : ''; ?>>
                            <?php echo $yr; ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-success w-100"><i class="fas fa-search me-1"></i> تلاش (Search)</button>
            </div>
        </form>
    </div>

    <h4 class="text-center print-only-heading">کرایہ خلاصہ - سال <?php echo htmlspecialchars($selected_year); ?></h4>
    <div class="print-only mb-4 text-center fw-bold" dir="rtl" style="font-size: 14px; border-bottom: 1px solid #ccc; padding-bottom: 10px;">
        کل دکاندار: <?php echo count($all_renters); ?> &nbsp;&nbsp;|&nbsp;&nbsp;
        ماہانہ متوقع کرایہ: Rs. <?php echo number_format($total_expected_monthly); ?> &nbsp;&nbsp;|&nbsp;&nbsp;
        رواں ماہ کی وصولی: Rs. <?php echo number_format($total_current_month_received); ?> &nbsp;&nbsp;|&nbsp;&nbsp;
        کل واجب الادا رقم: Rs. <?php echo number_format($total_outstanding_arrears); ?>
    </div>

    <!-- Summary Stats Grid (Matches dashboard.php look) -->
    <div class="stats-grid mb-4 no-print text-end" dir="rtl">
        <!-- Card 1: Active Shops -->
        <div class="stat-card blue">
            <h3>کل دکاندار (Active Shops)</h3>
            <div class="value"><?php echo count($all_renters); ?></div>
            <div class="small text-muted">Active Shopkeepers</div>
        </div>
        <!-- Card 2: Expected Monthly Rent -->
        <div class="stat-card green">
            <h3>ماہانہ متوقع کرایہ (Expected Rent)</h3>
            <div class="value"><?php echo number_format($total_expected_monthly); ?></div>
            <div class="small text-muted">Expected Monthly Rent</div>
        </div>
        <!-- Card 3: Collected Month -->
        <div class="stat-card orange">
            <h3>وصولی رواں مہینہ (Collected Month)</h3>
            <div class="value"><?php echo number_format($total_current_month_received); ?></div>
            <div class="small text-muted">Collected in Current Month</div>
        </div>
        <!-- Card 4: Total Arrears -->
        <div class="stat-card red">
            <h3>کل واجب الادا رقم (Total Arrears)</h3>
            <div class="value"><?php echo number_format($total_outstanding_arrears); ?></div>
            <div class="small text-muted">Total Remaining Arrears</div>
        </div>
    </div>

    <!-- Content Split Row -->
    <div class="row g-4 text-end" dir="rtl">
        <!-- Monthly breakdown in selected year -->
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm p-3 p-md-4 inner-section-card">
                <h5 class="inner-section-title text-end" dir="rtl"><i class="fas fa-chart-bar me-1"></i> سالانہ ماہانہ وصولی (Monthly Collections in <?php echo htmlspecialchars($selected_year); ?>)</h5>
                <div class="table-responsive">
                <table class="table table-bordered table-striped text-center align-middle mb-0" dir="rtl">
                    <thead class="table-dark">
                        <tr>
                            <th>مہینہ</th>
                            <th>رسیدیں (Receipts)</th>
                            <th>کل رقم (Total Received)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $month_names_urdu = [
                            1 => 'جنوری', 2 => 'فروری', 3 => 'مارچ', 4 => 'اپریل',
                            5 => 'مئی', 6 => 'جون', 7 => 'جولائی', 8 => 'اگست',
                            9 => 'ستمبر', 10 => 'اکتوبر', 11 => 'نومبر', 12 => 'دسمبر'
                        ];
                        $grand_total_summary = 0;
                        for ($m = 1; $m <= 12; $m++): 
                            $grand_total_summary += $monthly_breakdown[$m]['received'];
                        ?>
                            <tr>
                                <td class="fw-bold"><?php echo $month_names_urdu[$m]; ?></td>
                                <td><?php echo $monthly_breakdown[$m]['count']; ?></td>
                                <td class="table-success fw-bold"><?php echo number_format($monthly_breakdown[$m]['received']); ?> روپے</td>
                            </tr>
                        <?php endfor; ?>
                        <tr class="table-dark fw-bold">
                            <td>مجموعی وصولی:</td>
                            <td colspan="2" class="text-start"><?php echo number_format($grand_total_summary); ?> روپے</td>
                        </tr>
                    </tbody>
                </table>
                </div>
            </div>
        </div>

        <!-- Outstanding arrears table -->
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm p-4 inner-section-card">
                <h5 class="inner-section-title text-end text-danger" dir="rtl"><i class="fas fa-hand-holding-usd me-1"></i> واجب الادا بقایا جات (Outstanding Balances)</h5>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped text-center align-middle" dir="rtl" style="font-size: 14px;">
                        <thead class="table-dark">
                            <tr>
                                <th>دکان نمبر</th>
                                <th>دکاندار</th>
                                <th>آخری رسید</th>
                                <th>بقایا رقم (Balance)</th>
                                <th class="no-print">ایکشن</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $has_arrears = false;
                            foreach ($all_renters as $r):
                                $renter_id = $r['id'];
                                if (isset($latest_receipts_by_renter[$renter_id]) && $latest_receipts_by_renter[$renter_id]['remaining_balance'] > 0):
                                    $rc = $latest_receipts_by_renter[$renter_id];
                                    $has_arrears = true;
                            ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($r['shop_no']); ?></td>
                                    <td><?php echo htmlspecialchars($r['shopkeeper_name']); ?></td>
                                    <td>
                                        <small class="d-block text-muted">رسید نمبر: <?php echo htmlspecialchars($rc['receipt_no']); ?></small>
                                        <small class="text-muted"><?php echo date('d-m-Y', strtotime($rc['receipt_date'])); ?></small>
                                    </td>
                                    <td class="table-danger fw-bold text-danger"><?php echo number_format($rc['remaining_balance']); ?></td>
                                    <td class="no-print">
                                        <a href="generate_rent_receipt.php?renter_id=<?php echo $r['id']; ?>&arrears=<?php echo $rc['remaining_balance']; ?>" class="btn btn-sm btn-outline-danger py-1 px-3" style="border-radius: 20px; font-size: 0.8rem; font-weight: 600;" title="بقایا وصول کریں"><i class="fas fa-receipt me-1"></i> وصول کریں</a>
                                    </td>
                                </tr>
                            <?php 
                                endif;
                            endforeach; 
                            if (!$has_arrears):
                            ?>
                                <tr>
                                    <td colspan="5" class="text-success fw-bold">کوئی بقایا جات نہیں ہیں! (All clear)</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($tab == 'monthly'): ?>
    <!-- === MONTHLY DETAILS TAB === -->
    
    <!-- Filter Card -->
    <div class="card border-0 shadow-sm p-4 mb-4 no-print rents-filter-box">
        <form method="GET" class="row align-items-end g-2">
            <input type="hidden" name="tab" value="monthly">
            <div class="col-md-4">
                <label class="form-label fw-bold">مہینہ منتخب کریں:</label>
                <select name="month_name" class="form-select">
                    <?php foreach($month_map as $eng_month => $urdu_month): ?>
                        <option value="<?php echo $eng_month; ?>" <?php echo $selected_month_name === $eng_month ? 'selected' : ''; ?>>
                            <?php echo $urdu_month; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">سال منتخب کریں:</label>
                <select name="month_year" class="form-select">
                    <?php for($yr = date('Y') + 1; $yr >= 2024; $yr--): ?>
                        <option value="<?php echo $yr; ?>" <?php echo (string)$selected_month_year === (string)$yr ? 'selected' : ''; ?>>
                            <?php echo $yr; ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-success w-100"><i class="fas fa-search me-1"></i> تلاش (Search)</button>
            </div>
        </form>
    </div>

    <h4 class="text-center print-only-heading">ماہانہ کرایہ تفصیل - <?php echo htmlspecialchars($selected_month_urdu); ?></h4>
    <div class="print-only mb-4 text-center fw-bold" dir="rtl" style="font-size: 14px; border-bottom: 1px solid #ccc; padding-bottom: 10px;">
        کل وصول شدہ رقم: <?php echo number_format($total_monthly_received); ?> روپے &nbsp;&nbsp;|&nbsp;&nbsp;
        وصول شدہ دکانیں: <?php echo $paid_renters_count; ?> / <?php echo count($all_renters); ?> &nbsp;&nbsp;|&nbsp;&nbsp;
        غیر وصول شدہ دکانیں: <?php echo count($unpaid_renters); ?>
    </div>
    
    <?php if(isset($_GET['msg']) && $_GET['msg'] == 'deleted'): ?>
        <div class="alert alert-success mt-2">رسید کامیابی سے ڈیلیٹ ہو گئی۔ (Receipt deleted successfully)</div>
    <?php elseif(isset($_GET['msg']) && $_GET['msg'] == 'batch_deleted'): ?>
        <div class="alert alert-success mt-2">منتخب کردہ رسیدیں کامیابی سے ڈیلیٹ ہو گئیں۔ (Selected receipts deleted successfully)</div>
    <?php endif; ?>

    <!-- Monthly stats row (Matches dashboard.php look) -->
    <div class="stats-grid mb-4 no-print text-end" dir="rtl">
        <div class="stat-card blue">
            <h3>کل وصول شدہ رقم</h3>
            <div class="value"><?php echo number_format($total_monthly_received); ?> روپے</div>
            <div class="small text-muted">Total Received</div>
        </div>
        <div class="stat-card green">
            <h3>وصول شدہ دکانیں</h3>
            <div class="value"><?php echo $paid_renters_count; ?> / <?php echo count($all_renters); ?></div>
            <div class="small text-muted">Paid Shopkeepers</div>
        </div>
        <div class="stat-card red">
            <h3>غیر وصول شدہ دکانیں</h3>
            <div class="value"><?php echo count($unpaid_renters); ?></div>
            <div class="small text-muted">Unpaid Shopkeepers</div>
        </div>
    </div>

    <!-- Main Content Table Card -->
    <div class="card border-0 shadow-sm p-4">
        <!-- Inner Pills for Received vs Unpaid -->
        <ul class="nav nav-pills no-print mb-4 justify-content-center" id="monthlySubTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active btn-sm mx-1 px-3" id="received-tab" data-bs-toggle="pill" data-bs-target="#received-view" type="button" role="tab">وصول شدہ رسیدیں (Received Receipts - <?php echo count($monthly_records); ?>)</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link btn-sm mx-1 px-3" id="unpaid-tab" data-bs-toggle="pill" data-bs-target="#unpaid-view" type="button" role="tab">غیر وصول شدہ دکاندار (Unpaid Renters - <?php echo count($unpaid_renters); ?>)</button>
            </li>
        </ul>

        <div class="tab-content" id="monthlySubTabContent">
            <!-- Received Receipts View -->
            <div class="tab-pane fade show active" id="received-view" role="tabpanel">
                <!-- Batch Actions -->
                <?php if($can_rents_edit): ?>
                <div class="no-print d-flex justify-content-start gap-2 mb-3">
                    <button type="button" class="btn btn-primary btn-sm" onclick="handleBatchPrint()"><i class="fas fa-print me-1"></i> منتخب کردہ پرنٹ کریں (Print Selected)</button>
                    <button type="button" class="btn btn-warning btn-sm" onclick="handleBatchEdit()"><i class="fas fa-edit me-1"></i> منتخب کردہ ایڈٹ کریں (Edit Selected)</button>
                    <?php if(isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                    <button type="button" class="btn btn-danger btn-sm" onclick="handleBatchDelete()"><i class="fas fa-trash-alt me-1"></i> منتخب کردہ ڈیلیٹ کریں (Delete Selected)</button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <form id="batchActionForm" method="POST" action="batch_delete_rent_receipts.php">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm text-center align-middle" dir="rtl">
                        <thead class="table-dark">
                            <tr>
                                <?php if($can_rents_edit): ?>
                                <th class="no-print"><input type="checkbox" id="selectAll"></th>
                                <?php endif; ?>
                                <th>رسید نمبر</th>
                                <th>تاریخ (Date)</th>
                                <th>دکان نمبر</th>
                                <th>دکان کا نام</th>
                                <th>دکاندار</th>
                                <th>مہینہ (Month)</th>
                                <th>وصول شدہ (Received)</th>
                                <th class="no-print">ایکشن (Actions)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($monthly_records) > 0): ?>
                                <?php foreach ($monthly_records as $rec): ?>
                                    <tr>
                                        <?php if($can_rents_edit): ?>
                                        <td class="no-print"><input type="checkbox" name="ids[]" value="<?php echo $rec['id']; ?>" class="row-checkbox"></td>
                                        <?php endif; ?>
                                        <td><?php echo htmlspecialchars($rec['receipt_no']); ?></td>
                                        <td><?php echo date('d-m-Y', strtotime($rec['receipt_date'])); ?></td>
                                        <td><?php echo htmlspecialchars($rec['shop_no']); ?></td>
                                        <td><?php echo htmlspecialchars($rec['shop_name']); ?></td>
                                        <td><?php echo htmlspecialchars($rec['shopkeeper_name']); ?></td>
                                        <td>
                                            <?php 
                                            echo htmlspecialchars($rec['month_from']); 
                                            if(!empty($rec['month_to'])) echo " تا " . htmlspecialchars($rec['month_to']);
                                            ?>
                                        </td>
                                        <td class="table-success font-weight-bold"><?php echo number_format($rec['amount_received']); ?></td>
                                        <td class="no-print">
                                            <div class="d-flex gap-1 justify-content-center">
                                                <button type="button" onclick="tanzeemPrintUrl('print_rent_receipt.php?id=<?php echo $rec['id']; ?>', this, event)" class="btn btn-sm btn-primary" title="فوری پرنٹ (Print)"><i class="fas fa-print"></i></button>
                                                <a href="print_rent_receipt.php?id=<?php echo $rec['id']; ?>" class="btn btn-sm btn-info" title="دیکھیں (Preview)"><i class="fas fa-eye"></i></a>
                                                <?php if($can_rents_edit): ?>
                                                <a href="edit_rent_receipt.php?id=<?php echo $rec['id']; ?>" class="btn btn-sm btn-warning" title="Edit"><i class="fas fa-edit"></i></a>
                                                <?php endif; ?>
                                                <?php if(isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                                                <a href="delete_rent_receipt.php?id=<?php echo $rec['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('کیا آپ واقعی یہ رسید ڈیلیٹ کرنا چاہتے ہیں؟');" title="Delete"><i class="fas fa-trash"></i></a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="table-dark" style="font-size:18px;">
                                    <?php if($can_rents_edit): ?>
                                    <td class="no-print"></td>
                                    <?php endif; ?>
                                    <td colspan="6" style="text-align:left;">کل وصولی (Total Received):</td>
                                    <td colspan="2" style="text-align:right;"><?php echo number_format($total_monthly_received); ?> روپے</td>
                                </tr>
                            <?php else: ?>
                                <tr>
                                    <td colspan="<?php echo $table_colspan; ?>">کوئی ریکارڈ موجود نہیں - <?php echo htmlspecialchars($selected_month_urdu); ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                </form>
            </div>

            <!-- Unpaid View -->
            <div class="tab-pane fade" id="unpaid-view" role="tabpanel">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm text-center align-middle" dir="rtl">
                        <thead class="table-dark">
                            <tr>
                                <th>شمار</th>
                                <th>دکان نمبر</th>
                                <th>دکان کا نام</th>
                                <th>دکاندار</th>
                                <th>ماہانہ کرایہ (Rent)</th>
                                <th>فون نمبر</th>
                                <th class="no-print">ایکشن</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($unpaid_renters) > 0): ?>
                                <?php $k = 1; foreach ($unpaid_renters as $r): 
                                    // Fetch latest remaining balance to prefill as arrears
                                    $renter_id = $r['id'];
                                    $latest_bal = isset($latest_receipts_by_renter[$renter_id]) ? $latest_receipts_by_renter[$renter_id]['remaining_balance'] : 0;
                                ?>
                                    <tr>
                                        <td><?php echo $k++; ?></td>
                                        <td><?php echo htmlspecialchars($r['shop_no']); ?></td>
                                        <td><?php echo htmlspecialchars($r['shop_name']); ?></td>
                                        <td><?php echo htmlspecialchars($r['shopkeeper_name']); ?></td>
                                        <td class="table-warning font-weight-bold text-danger"><?php echo number_format($r['monthly_rent']); ?></td>
                                        <td><?php echo htmlspecialchars($r['phone']); ?></td>
                                        <td class="no-print">
                                            <a href="generate_rent_receipt.php?renter_id=<?php echo $r['id']; ?>&month_from=<?php echo urlencode($selected_month); ?>&arrears=<?php echo $latest_bal; ?>" class="btn btn-sm btn-success"><i class="fas fa-plus me-1"></i> رسید بنائیں</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-success fw-bold">ماشاء اللہ! تمام دکانداروں نے اس مہینے کا کرایہ ادا کر دیا ہے۔ (All Paid!)</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
    const selectAllCheckbox = document.getElementById('selectAll');
    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function() {
            let checkboxes = document.querySelectorAll('.row-checkbox');
            checkboxes.forEach(chk => chk.checked = this.checked);
        });
    }

    function getSelectedIds() {
        let selected = [];
        document.querySelectorAll('.row-checkbox:checked').forEach(chk => selected.push(chk.value));
        return selected;
    }

    function handleBatchPrint(btn) {
        let ids = getSelectedIds();
        if (ids.length === 0) {
            alert("براہ کرم کم از کم ایک رسید منتخب کریں۔ (Select at least one receipt)");
            return;
        }
        tanzeemPrintUrl('print_rent_receipts_batch.php?ids=' + ids.join(','), btn || document.querySelector('[onclick*="handleBatchPrint"]'));
    }

    function handleBatchEdit() {
        let ids = getSelectedIds();
        if (ids.length === 0) {
            alert("براہ کرم ایڈٹ کرنے کے لئے کم از کم ایک رسید منتخب کریں۔");
            return;
        }
        window.location.href = 'edit_rent_receipts_batch.php?ids=' + ids.join(',');
    }

    function handleBatchDelete() {
        let ids = getSelectedIds();
        if (ids.length === 0) {
            alert("براہ کرم ڈیلیٹ کرنے کے لئے کم از کم ایک رسید منتخب کریں۔");
            return;
        }
        if (confirm('کیا آپ واقعی منتخب کردہ ' + ids.length + ' رسیدیں ڈیلیٹ کرنا چاہتے ہیں؟')) {
            document.getElementById('batchActionForm').submit();
        }
    }
    </script>

    <?php elseif ($tab == 'yearly'): ?>
    <!-- === YEARLY DETAILS TAB === -->
    
    <!-- Filter Card -->
    <div class="card border-0 shadow-sm p-3 mb-4 no-print rents-filter-box">
        <form method="GET" class="row align-items-end g-3">
            <input type="hidden" name="tab" value="yearly">
            <div class="col-md-3 col-sm-6">
                <label class="form-label fw-bold"><i class="fas fa-calendar me-1 text-primary"></i> سال منتخب کریں (Select Year):</label>
                <input type="number" name="year" class="form-control" value="<?php echo htmlspecialchars($selected_year); ?>" min="2020" max="2035">
            </div>
            <div class="col-md-2 col-sm-6">
                <button type="submit" class="btn btn-success w-100"><i class="fas fa-search me-1"></i> تلاش (Search)</button>
            </div>
            <div class="col-md-3 col-sm-6">
                <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary w-100"><i class="fas fa-print me-1"></i> پرنٹ (Legal 8.5" × 13" افقی)</button>
            </div>
            <div class="col-md-4 col-sm-6">
                <div class="p-2 rounded bg-light border text-muted small d-flex align-items-center">
                    <i class="fas fa-info-circle text-primary me-2 fa-lg"></i>
                    <span>یہ رپورٹ پرنٹ میں خودکار طور پر <strong>Legal (8.5" × 13") Landscape</strong> پر 100% فل سائز فٹ ہوگی۔</span>
                </div>
            </div>
        </form>
    </div>

    <!-- Print Header (Legal 8.5" x 13" Landscape) -->
    <div class="print-only yearly-print-header mb-2" dir="rtl">
        <div class="d-flex align-items-center justify-content-between border-bottom pb-2 mb-2" style="border-bottom: 2px solid #000 !important;">
            <div style="width: 80px; text-align: right;">
                <img src="logo.jpeg" style="width: 65px; height: 65px; object-fit: contain; border-radius: 6px;" alt="Logo">
            </div>
            <div class="text-center flex-grow-1">
                <h2 style="font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', serif; font-size: 24pt; margin: 0; line-height: 1.2; font-weight: bold; color: #000;">
                    تنظیم اولاد حضرت حاجی بہادرؒ، کوہاٹ
                </h2>
                <div style="font-size: 13pt; font-weight: bold; margin-top: 2px; color: #111;">
                    سالانہ کرایہ وصولی گرڈ رپورٹ (دکانات) — سال <?php echo htmlspecialchars($selected_year); ?>
                </div>
                <div style="font-size: 8.5pt; color: #555; margin-top: 2px;">
                    سائز: Legal (8.5" × 13") افقی (Landscape) — 100% Full Width Matrix Ledger
                </div>
            </div>
            <div style="width: 200px; text-align: left; font-size: 8.5pt; line-height: 1.4; color: #222;">
                <div><strong>تاریخ پرنٹ:</strong> <?php echo date('d-m-Y'); ?></div>
                <div><strong>وقت:</strong> <?php echo date('h:i A'); ?></div>
                <div><strong>کل فعال دکانات:</strong> <?php echo count($all_renters); ?></div>
            </div>
        </div>
    </div>

    <!-- Matrix Table Card Container -->
    <div class="card border-0 shadow-sm p-4 yearly-table-card">
        <div class="table-responsive">
            <table class="table table-bordered table-sm text-center align-middle matrix-table" dir="rtl">
                <colgroup>
                    <col class="col-shop-no">
                    <col class="col-renter">
                    <col class="col-rent">
                    <col class="col-month">
                    <col class="col-month">
                    <col class="col-month">
                    <col class="col-month">
                    <col class="col-month">
                    <col class="col-month">
                    <col class="col-month">
                    <col class="col-month">
                    <col class="col-month">
                    <col class="col-month">
                    <col class="col-month">
                    <col class="col-month">
                    <col class="col-total">
                </colgroup>
                <thead class="table-dark">
                    <tr>
                        <th class="col-shop-no">دکان نمبر</th>
                        <th class="col-renter">دکاندار و دکان</th>
                        <th class="col-rent">ماہانہ کرایہ</th>
                        <th class="col-month">جنوری</th>
                        <th class="col-month">فروری</th>
                        <th class="col-month">مارچ</th>
                        <th class="col-month">اپریل</th>
                        <th class="col-month">مئی</th>
                        <th class="col-month">جون</th>
                        <th class="col-month">جولائی</th>
                        <th class="col-month">اگست</th>
                        <th class="col-month">ستمبر</th>
                        <th class="col-month">اکتوبر</th>
                        <th class="col-month">نومبر</th>
                        <th class="col-month">دسمبر</th>
                        <th class="col-total">وصول شدہ (<?php echo htmlspecialchars($selected_year); ?>)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $grand_total_rent_received_year = 0;
                    foreach ($all_renters as $r): 
                        // Fetch total received for the renter in this selected year
                        $total_received_in_year = 0;
                        if (isset($collections_by_renter[$r['id']])) {
                            foreach ($collections_by_renter[$r['id']] as $rc) {
                                $r_date = strtotime($rc['receipt_date']);
                                if ($r_date && date('Y', $r_date) === (string)$selected_year) {
                                    $total_received_in_year += $rc['amount_received'];
                                }
                            }
                        }
                        $grand_total_rent_received_year += $total_received_in_year;
                    ?>
                        <tr>
                            <td class="fw-bold col-shop-no"><?php echo htmlspecialchars($r['shop_no']); ?></td>
                            <td class="col-renter text-start">
                                <small class="d-block fw-bold"><?php echo htmlspecialchars($r['shopkeeper_name']); ?></small>
                                <small class="text-muted"><?php echo htmlspecialchars($r['shop_name']); ?></small>
                            </td>
                            <td class="col-rent fw-semibold"><?php echo number_format($r['monthly_rent']); ?></td>
                            <?php 
                            for ($m = 1; $m <= 12; $m++) {
                                $found_receipt = null;
                                if (isset($collections_by_renter[$r['id']])) {
                                    foreach ($collections_by_renter[$r['id']] as $rc) {
                                        $r_date = strtotime($rc['receipt_date']);
                                        $r_year = $r_date ? date('Y', $r_date) : null;
                                        if (is_month_covered($rc['month_from'], $rc['month_to'], $m, (int)$selected_year, $r_year)) {
                                            $found_receipt = $rc;
                                            break;
                                        }
                                    }
                                }
                                if ($found_receipt) {
                                    echo '<td class="matrix-cell-paid col-month">';
                                    echo '<a href="print_rent_receipt.php?id=' . $found_receipt['id'] . '" class="d-block py-1" style="text-decoration:none;" title="رسید نمبر: ' . htmlspecialchars($found_receipt['receipt_no']) . '"><i class="fas fa-check-circle me-1"></i> ' . number_format($r['monthly_rent']) . '</a>';
                                    echo '</td>';
                                } else {
                                    echo '<td class="matrix-cell-unpaid col-month py-1">—</td>';
                                }
                            }
                            ?>
                            <td class="table-primary fw-bold text-primary col-total"><?php echo number_format($total_received_in_year); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="table-dark fw-bold grand-total-row" style="font-size:15px;">
                        <td colspan="15" class="text-start">مجموعی سالانہ وصولی (Grand Total Received):</td>
                        <td class="col-total"><?php echo number_format($grand_total_rent_received_year); ?> روپے</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Print Footer Signatures (Print Only) -->
    <div class="print-only yearly-print-signatures mt-3" dir="rtl">
        <div style="display: flex; justify-content: space-between; align-items: flex-end; padding: 25px 20px 5px; font-size: 10pt; font-weight: bold; color: #000;">
            <div style="text-align: center; width: 28%;">
                <div style="border-top: 1.5px solid #000; padding-top: 5px;">دستخط نگراں / فنانس سیکرٹری</div>
            </div>
            <div style="text-align: center; width: 28%;">
                <div style="border-top: 1.5px solid #000; padding-top: 5px;">دستخط جنرل سیکرٹری</div>
            </div>
            <div style="text-align: center; width: 28%;">
                <div style="border-top: 1.5px solid #000; padding-top: 5px;">دستخط صدر تنظیم</div>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<style>
    @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap');

    /* Applied Fonts: Jameel Noori Nastaleeq is loaded globally via header.php. 
       We allow it to render Urdu text naturally and use Outfit specifically for clean numbers and UI elements. */
    body {
        font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', 'Segoe UI', sans-serif;
    }
    
    /* Use clean numeric font for prices, tables, forms, and stat figures */
    .value, .stat-card .value, .table td, .table th, .form-control, .form-select, .btn {
        font-family: 'Outfit', 'Segoe UI', sans-serif;
    }

    /* Page Title styling */
    .section-title {
        color: #1e293b;
        font-size: 2rem;
        font-weight: 700;
    }

    /* Action Buttons hover effects */
    .btn {
        border-radius: 8px;
        font-weight: 600;
        transition: all 0.2s ease-in-out;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
    }

    /* Search Filters Styling */
    .rents-filter-box {
        background-color: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
    }
    .rents-filter-box label {
        color: #475569;
        font-size: 0.9rem;
        margin-bottom: 6px;
    }
    .rents-filter-box .form-select, .rents-filter-box .form-control {
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 10px 14px;
        font-size: 0.95rem;
        color: #1e293b;
        transition: border-color 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
    }
    .rents-filter-box .form-select:focus, .rents-filter-box .form-control:focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
        outline: none;
    }

    /* Navigation Tabs */
    .nav.nav-tabs {
        border-bottom: 2px solid #e2e8f0;
        margin-bottom: 25px;
        gap: 10px;
    }
    .nav.nav-tabs .nav-item .nav-link {
        border: none;
        color: #64748b;
        font-weight: 600;
        font-size: 1rem;
        padding: 12px 20px;
        border-radius: 8px 8px 0 0;
        transition: all 0.2s ease-in-out;
        position: relative;
    }
    .nav.nav-tabs .nav-item .nav-link:hover {
        color: #3b82f6;
        background-color: #f8fafc;
    }
    .nav.nav-tabs .nav-item .nav-link.active {
        color: #2563eb !important;
        background-color: transparent;
        border: none;
    }
    .nav.nav-tabs .nav-item .nav-link.active::after {
        content: '';
        position: absolute;
        bottom: -2px;
        left: 0;
        width: 100%;
        height: 3px;
        background-color: #2563eb;
        border-radius: 3px;
    }

    /* Sub-tab pills for Received vs Unpaid */
    .nav.nav-pills {
        background-color: #f1f5f9;
        padding: 6px;
        border-radius: 10px;
        display: inline-flex;
        gap: 5px;
    }
    .nav.nav-pills .nav-item .nav-link {
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.9rem;
        padding: 8px 16px;
        color: #64748b;
        transition: all 0.2s ease-in-out;
    }
    .nav.nav-pills .nav-item .nav-link.active {
        background-color: #ffffff;
        color: #0f172a !important;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
    }

    /* Stats Cards (Summary Tab) */
    .rents-stats-card {
        border-radius: 16px !important;
        border: none !important;
        overflow: hidden;
        position: relative;
        transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out !important;
    }
    .rents-stats-card:hover {
        transform: translateY(-4px) !important;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15) !important;
    }
    .rents-stats-card .card-body {
        padding: 24px;
    }
    .rents-stats-card h6 {
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 8px;
    }
    .rents-stats-card h3 {
        font-size: 1.8rem;
        font-weight: 700;
    }
    .rents-stats-icon {
        opacity: 0.15;
        font-size: 2.8rem;
    }

    /* Inner card layouts (Summary Breakdown / Arrears) */
    .inner-section-card {
        background-color: #ffffff;
        border: 1px solid #e2e8f0 !important;
        border-radius: 14px !important;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.02) !important;
        margin-bottom: 0 !important;
    }
    .inner-section-card:hover {
        transform: none !important;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.02) !important;
    }
    .inner-section-title {
        font-size: 1.15rem;
        font-weight: 700;
        color: #1e293b;
        border-bottom: 1px solid #f1f5f9;
        padding-bottom: 12px;
        margin-bottom: 16px;
    }

    /* Modern Tables Styling */
    .table {
        margin-bottom: 0;
        vertical-align: middle;
    }
    .table thead.table-dark th {
        background-color: #0f172a !important;
        color: #f8fafc !important;
        font-weight: 600;
        font-size: 0.9rem;
        padding: 12px 10px;
        border: none;
    }
    .table tbody tr {
        transition: background-color 0.15s ease-in-out;
    }
    .table tbody tr:hover {
        background-color: #f8fafc !important;
    }
    .table tbody td {
        padding: 10px 8px;
        color: #334155;
        font-size: 0.9rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .table-bordered th, .table-bordered td {
        border: 1px solid #e2e8f0 !important;
    }

    /* Status Badges */
    .status-badge {
        padding: 5px 12px;
        border-radius: 50px;
        font-size: 0.8rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }
    .status-badge-success {
        background-color: #d1e7dd;
        color: #0f5132;
    }
    .status-badge-danger {
        background-color: #f8d7da;
        color: #842029;
    }

    /* Matrix Table Specific Styling */
    .matrix-table {
        border-collapse: separate !important;
        border-spacing: 0 !important;
        border-radius: 12px;
        overflow: hidden;
        border: 1px solid #e2e8f0 !important;
    }
    .matrix-table th {
        border: none !important;
        border-bottom: 2px solid #cbd5e1 !important;
    }
    .matrix-table td {
        border: 1px solid #f1f5f9 !important;
        border-bottom: 1px solid #e2e8f0 !important;
        font-size: 0.85rem;
    }
    .matrix-cell-paid {
        background-color: #f0fdf4 !important;
        border: 1px solid #bbf7d0 !important;
    }
    .matrix-cell-paid a {
        color: #15803d !important;
        font-weight: 700;
        font-size: 0.85rem;
        transition: color 0.15s ease;
    }
    .matrix-cell-paid a:hover {
        color: #166534 !important;
    }
    .matrix-cell-unpaid {
        background-color: #fef2f2 !important;
        border: 1px solid #fecaca !important;
        color: #b91c1c !important;
        font-weight: 600;
    }

    .print-only-heading { display: none; margin-bottom: 20px; font-weight: bold; border-bottom: 2px solid #000; padding-bottom: 10px; }
    .print-only { display: none !important; }

    @media print {
        <?php if ($tab == 'yearly'): ?>
        /* Legal 8.5in × 13in Landscape Mode (Horizontal) */
        @page { 
            size: 13in 8.5in; 
            margin: 6mm 8mm 6mm 8mm; 
        }
        <?php elseif ($tab == 'summary'): ?>
        @page { 
            size: A4 landscape; 
            margin: 10mm 15mm 10mm 10mm; 
        }
        <?php else: ?>
        @page { 
            size: A4 portrait; 
            margin: 10mm 15mm 10mm 10mm; 
        }
        <?php endif; ?>

        html, body { 
            background: #ffffff !important; 
            margin: 0 !important; 
            padding: 0 !important; 
            width: 100% !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* Reset all layout wrappers to span 100% full horizontal width */
        .main-wrapper, 
        .content-wrapper, 
        .container, 
        .container-fluid, 
        .tab-content,
        .yearly-table-card {
            width: 100% !important;
            max-width: 100% !important;
            min-width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            border: none !important;
            box-shadow: none !important;
            background: transparent !important;
        }

        .card { 
            border: none !important; 
            box-shadow: none !important; 
            margin: 0 !important; 
            padding: 0 !important; 
            background: transparent !important;
        }

        .table-responsive {
            overflow: visible !important;
            display: block !important;
            width: 100% !important;
            max-width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        .no-print, nav, .sidebar, .mobile-toggle, #btn-back-to-top { 
            display: none !important; 
        }

        .print-only-heading { display: block; }
        .print-only { display: block !important; }

        .table { 
            width: 100% !important; 
            border-collapse: collapse !important; 
            font-size: 11px; 
        }
        .table th, .table td { 
            border: 1px solid #000 !important; 
            padding: 4px 6px; 
        }
        .table-dark th { 
            background-color: #f2f2f2 !important; 
            color: #000 !important; 
            -webkit-print-color-adjust: exact !important; 
            print-color-adjust: exact !important; 
        }

        /* ==============================================================
           YEARLY GRID MATRIX TABLE — 100% FULL FIT HORIZONTAL (LEGAL 13" x 8.5")
           ============================================================== */
        .matrix-table {
            width: 100% !important;
            min-width: 100% !important;
            max-width: 100% !important;
            table-layout: fixed !important;
            border-collapse: collapse !important;
            border: 1.5px solid #000 !important;
            margin: 0 !important;
            font-size: 8.5pt !important;
            page-break-inside: auto;
        }

        .matrix-table tr {
            page-break-inside: avoid;
            page-break-after: auto;
        }

        .matrix-table th, 
        .matrix-table td {
            border: 0.8px solid #333 !important;
            padding: 3px 2px !important;
            vertical-align: middle !important;
            text-align: center !important;
            word-break: break-word !important;
            overflow: hidden !important;
            line-height: 1.15 !important;
            font-size: 8.5pt !important;
        }

        .matrix-table thead th {
            background-color: #e2e8f0 !important;
            color: #000000 !important;
            font-weight: 700 !important;
            font-size: 8.5pt !important;
            border-bottom: 1.5px solid #000000 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* 16 Columns Exact Proportions (Sum = 100.0%) */
        .matrix-table .col-shop-no { width: 5.5% !important; }
        .matrix-table .col-renter   { width: 16.5% !important; }
        .matrix-table .col-rent     { width: 7.0% !important; }
        .matrix-table .col-month    { width: 5.25% !important; }
        .matrix-table .col-total    { width: 8.0% !important; }

        .matrix-table td.col-renter {
            text-align: right !important;
            padding-right: 5px !important;
            padding-left: 3px !important;
        }
        .matrix-table td.col-renter small {
            font-size: 8pt !important;
            line-height: 1.1 !important;
        }

        .matrix-cell-paid {
            background-color: #f0fdf4 !important;
            color: #14532d !important;
            font-weight: 700 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        .matrix-cell-paid i {
            display: none !important;
        }

        .matrix-cell-paid a {
            color: #14532d !important;
            text-decoration: none !important;
            font-weight: 700 !important;
            font-size: 8.5pt !important;
            display: inline-block !important;
            padding: 0 !important;
        }

        .matrix-cell-unpaid {
            background-color: #ffffff !important;
            color: #94a3b8 !important;
            font-size: 8.5pt !important;
        }

        .matrix-table .grand-total-row td {
            background-color: #e2e8f0 !important;
            color: #000000 !important;
            font-weight: 800 !important;
            font-size: 9pt !important;
            border-top: 2px solid #000000 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        .yearly-print-signatures {
            page-break-inside: avoid;
        }

        /* Keep columns side-by-side on summary print */
        .row { display: flex !important; flex-wrap: wrap !important; }
        .col-md-6 { width: 50% !important; flex: 0 0 50% !important; max-width: 50% !important; }
    }
</style>

<?php include 'footer.php'; ?>
