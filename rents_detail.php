<?php
include __DIR__ . '/config.php';
include_once __DIR__ . '/auth_session.php';

if (!has_permission('rents')) {
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view rent details.</div>");
}

$can_rents_edit = has_permission('rents_edit');
$table_colspan = $can_rents_edit ? 9 : 8;

include __DIR__ . '/header.php';

// Tab Selection (default: summary) & Sub-tab selection for Monthly view
$tab = isset($_GET['tab']) && in_array($_GET['tab'], ['summary', 'monthly', 'yearly'], true) ? $_GET['tab'] : 'summary';
$subtab = (isset($_GET['subtab']) && $_GET['subtab'] === 'unpaid') ? 'unpaid' : 'received';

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

if (isset($_GET['month_year']) && preg_match('/^\d{4}$/', $_GET['month_year'])) {
    $selected_year = $_GET['month_year'];
} elseif (isset($_GET['year']) && preg_match('/^\d{4}$/', $_GET['year'])) {
    $selected_year = $_GET['year'];
} else {
    $selected_year = date('Y');
}

// Persistent Tab Links preserving currently selected month/year filters
$tab_url_summary = 'rents_detail.php?tab=summary&year=' . urlencode((string)$selected_year);
$tab_url_monthly = 'rents_detail.php?tab=monthly&month_name=' . urlencode($selected_month_name) . '&month_year=' . urlencode((string)$selected_month_year) . '&subtab=' . urlencode($subtab);
$tab_url_yearly  = 'rents_detail.php?tab=yearly&year=' . urlencode((string)$selected_year);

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
<div class="row mb-3 align-items-center g-2 no-print">
    <div class="col-12 col-lg-5 d-flex align-items-center flex-wrap gap-2">
        <a href="dashboard.php" onclick="return tanzeemGoBack('dashboard.php', event)" class="btn btn-outline-secondary btn-sm tanzeem-back-btn"><i class="fas fa-arrow-right"></i> واپس (Back)</a>
        <div>
            <h2 class="section-title mb-0">کرایہ کی تفصیلات (Rents Detail)</h2>
            <small class="text-muted">دکانات کا کرایہ، بقایا جات اور رسیدوں کا مکمل ریکارڈ</small>
        </div>
    </div>
    <div class="col-12 col-lg-7 d-flex flex-wrap justify-content-lg-end gap-2">
        <a href="renters.php" class="btn btn-outline-dark btn-sm"><i class="fas fa-store me-1"></i> دکاندار (Shopkeepers)</a>
        <?php if($can_rents_edit): ?>
        <a href="generate_rent_receipt.php" class="btn btn-warning btn-sm"><i class="fas fa-receipt me-1"></i> سنگل رسید (Single Receipt)</a>
        <a href="generate_rent_receipts_batch.php" class="btn btn-success btn-sm"><i class="fas fa-file-invoice-dollar me-1"></i> بیچ رسیدیں (Batch Receipts)</a>
        <?php endif; ?>
        <button type="button" onclick="tanzeemRefreshRents(this)" class="btn btn-outline-primary btn-sm" title="ریکارڈ تازہ کریں (Reload Latest Data)"><i class="fas fa-sync-alt me-1"></i> تازہ کریں (Refresh)</button>
        <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary btn-sm"><i class="fas fa-print me-1"></i> پرنٹ A4 (Print)</button>
    </div>
</div>

<!-- Tabs Navigation (Preserves Active Filters Across Views) -->
<ul class="nav nav-tabs rents-main-tabs no-print mb-4" dir="rtl">
    <li class="nav-item">
        <a class="nav-link <?php echo $tab == 'summary' ? 'active fw-bold' : ''; ?>" href="<?php echo htmlspecialchars($tab_url_summary); ?>">
            <i class="fas fa-chart-pie me-1"></i> خلاصہ (Summary)
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo $tab == 'monthly' ? 'active fw-bold' : ''; ?>" href="<?php echo htmlspecialchars($tab_url_monthly); ?>">
            <i class="fas fa-calendar-alt me-1"></i> ماہانہ تفصیل (Monthly)
            <span class="badge bg-success bg-opacity-75 ms-1" style="font-size:0.72rem;"><?php echo count($monthly_records); ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo $tab == 'yearly' ? 'active fw-bold' : ''; ?>" href="<?php echo htmlspecialchars($tab_url_yearly); ?>">
            <i class="fas fa-th me-1"></i> سالانہ تفصیل (Yearly Grid)
            <span class="badge bg-primary bg-opacity-75 ms-1" style="font-size:0.72rem;"><?php echo count($all_renters); ?></span>
        </a>
    </li>
</ul>

<div class="tab-content">
    
    <?php if ($tab == 'summary'): ?>
    <!-- === SUMMARY DASHBOARD TAB === -->
    
    <!-- Easy-Access Filter & Quick Search Card -->
    <div class="card border-0 shadow-sm p-3 p-md-4 mb-4 no-print rents-filter-box" dir="rtl">
        <form method="GET" action="rents_detail.php" class="row align-items-end g-2 tanzeem-filter-row">
            <input type="hidden" name="tab" value="summary">
            <div class="col-12 col-sm-4 col-md-3">
                <label class="form-label fw-bold"><i class="fas fa-calendar-alt text-success me-1"></i> سال منتخب کریں (Year):</label>
                <select name="year" class="form-select" onchange="this.form.submit()">
                    <?php for($yr = date('Y') + 1; $yr >= 2024; $yr--): ?>
                        <option value="<?php echo $yr; ?>" <?php echo (string)$selected_year === (string)$yr ? 'selected' : ''; ?>>
                            <?php echo $yr; ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-12 col-sm-8 col-md-5">
                <label class="form-label fw-bold"><i class="fas fa-search text-primary me-1"></i> فوری تلاش (Filter Shop / Receipt):</label>
                <input type="text" id="summarySearchInput" class="form-control" placeholder="دکان نمبر، دکاندار کا نام یا رسید نمبر..." oninput="filterSummaryArrears(this.value)">
            </div>
            <div class="col-12 col-md-4 d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-success flex-fill"><i class="fas fa-filter me-1"></i> فلٹر</button>
                <a href="rents_detail.php?tab=summary" class="btn btn-outline-secondary flex-fill"><i class="fas fa-undo me-1"></i> صاف (Reset)</a>
                <button type="button" onclick="tanzeemRefreshRents(this)" class="btn btn-outline-primary flex-fill"><i class="fas fa-sync-alt me-1"></i> ریفریش</button>
            </div>
        </form>
    </div>

    <div class="print-only rents-print-header mb-3" dir="rtl">
        <div class="d-flex align-items-center justify-content-between border-bottom border-2 border-dark pb-2 mb-2">
            <img src="logo.jpeg" style="width: 58px; height: 58px; object-fit: contain;" alt="Logo">
            <div class="text-center flex-grow-1 px-2">
                <h2 class="mb-0 fw-bold" style="font-size: 20pt;">تنظیم اولاد حضرت حاجی بہادرؒ، کوہاٹ</h2>
                <div class="fw-bold" style="font-size: 12pt;">کرایہ خلاصہ و بقایا جات رپورٹ — سال <?php echo htmlspecialchars($selected_year); ?></div>
            </div>
            <div class="text-start" style="font-size: 9pt; min-width: 110px;">
                <div><strong>تاریخ:</strong> <?php echo date('d-m-Y'); ?></div>
                <div><strong>صفحہ:</strong> A4 Portrait</div>
            </div>
        </div>
    </div>
    <div class="print-only mb-3 text-center fw-bold" dir="rtl" style="font-size: 12px; border-bottom: 1px solid #ccc; padding-bottom: 8px;">
        کل دکاندار: <?php echo count($all_renters); ?> &nbsp;|&nbsp;
        ماہانہ متوقع کرایہ: Rs. <?php echo number_format($total_expected_monthly); ?> &nbsp;|&nbsp;
        رواں ماہ وصولی: Rs. <?php echo number_format($total_current_month_received); ?> &nbsp;|&nbsp;
        سال <?php echo htmlspecialchars($selected_year); ?> وصولی: Rs. <?php echo number_format($total_selected_year_received); ?> &nbsp;|&nbsp;
        کل واجب الادا: Rs. <?php echo number_format($total_outstanding_arrears); ?>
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
        <!-- Card 3: Collected Selected Year -->
        <div class="stat-card orange">
            <h3>سالانہ وصولی (<?php echo htmlspecialchars($selected_year); ?>)</h3>
            <div class="value"><?php echo number_format($total_selected_year_received); ?></div>
            <div class="small text-muted">Selected Year Total (This Month: Rs. <?php echo number_format($total_current_month_received); ?>)</div>
        </div>
        <!-- Card 4: Total Arrears -->
        <div class="stat-card red">
            <h3>کل واجب الادا رقم (Total Arrears)</h3>
            <div class="value"><?php echo number_format($total_outstanding_arrears); ?></div>
            <div class="small text-muted">Total Remaining Arrears</div>
        </div>
    </div>

    <!-- Content Split Row -->
    <div class="row g-4 text-end rents-summary-split" dir="rtl">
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
            <div class="card border-0 shadow-sm p-3 p-md-4 inner-section-card">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 border-bottom pb-2 mb-3">
                    <h5 class="mb-0 fw-bold text-danger" dir="rtl"><i class="fas fa-hand-holding-usd me-1"></i> واجب الادا بقایا جات (Outstanding Balances)</h5>
                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger-subtle" id="summaryArrearsBadge"></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped text-center align-middle mb-0" dir="rtl" id="summaryArrearsTable" style="font-size: 14px;">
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
                                    $s_search = strtolower(trim(($r['shop_no'] ?? '') . ' ' . ($r['shopkeeper_name'] ?? '') . ' ' . ($r['shop_name'] ?? '') . ' ' . ($rc['receipt_no'] ?? '')));
                            ?>
                                <tr class="summary-arrear-row" data-search="<?php echo htmlspecialchars($s_search, ENT_QUOTES, 'UTF-8'); ?>">
                                    <td class="fw-bold"><?php echo htmlspecialchars($r['shop_no']); ?></td>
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
                                <tr id="summaryEmptyStatic">
                                    <td colspan="5" class="text-success fw-bold">کوئی بقایا جات نہیں ہیں! (All clear)</td>
                                </tr>
                            <?php endif; ?>
                            <tr id="summaryNoMatchRow" style="display:none;">
                                <td colspan="5" class="text-muted fw-bold py-3">تلاش کے مطابق کوئی بقایا ریکارڈ نہیں ملا۔</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($tab == 'monthly'): ?>
    <!-- === MONTHLY DETAILS TAB === -->
    
    <!-- Easy-Access Filter & Quick Search Card -->
    <div class="card border-0 shadow-sm p-3 p-md-4 mb-4 no-print rents-filter-box" dir="rtl">
        <form method="GET" action="rents_detail.php" class="row align-items-end g-2 tanzeem-filter-row" id="monthlyFilterForm">
            <input type="hidden" name="tab" value="monthly">
            <input type="hidden" name="subtab" id="monthlySubtabInput" value="<?php echo htmlspecialchars($subtab); ?>">
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label fw-bold">مہینہ (Month):</label>
                <select name="month_name" class="form-select" onchange="this.form.submit()">
                    <?php foreach($month_map as $eng_month => $urdu_month): ?>
                        <option value="<?php echo $eng_month; ?>" <?php echo $selected_month_name === $eng_month ? 'selected' : ''; ?>>
                            <?php echo $urdu_month; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2 col-lg-2">
                <label class="form-label fw-bold">سال (Year):</label>
                <select name="month_year" class="form-select" onchange="this.form.submit()">
                    <?php for($yr = date('Y') + 1; $yr >= 2024; $yr--): ?>
                        <option value="<?php echo $yr; ?>" <?php echo (string)$selected_month_year === (string)$yr ? 'selected' : ''; ?>>
                            <?php echo $yr; ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-12 col-md-4 col-lg-4">
                <label class="form-label fw-bold"><i class="fas fa-search text-primary me-1"></i> فوری تلاش (Shop / Renter / Receipt):</label>
                <input type="text" id="monthlySearchInput" class="form-control" placeholder="دکان نمبر، دکان، دکاندار یا رسید نمبر..." oninput="filterMonthlyTables(this.value)">
            </div>
            <div class="col-12 col-md-3 col-lg-4 d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-success flex-fill"><i class="fas fa-filter me-1"></i> فلٹر</button>
                <a href="rents_detail.php?tab=monthly" class="btn btn-outline-secondary flex-fill"><i class="fas fa-undo me-1"></i> موجودہ مہینہ</a>
                <button type="button" onclick="tanzeemRefreshRents(this)" class="btn btn-outline-primary flex-fill"><i class="fas fa-sync-alt me-1"></i> ریفریش</button>
            </div>
        </form>
    </div>

    <div class="print-only rents-print-header mb-3" dir="rtl">
        <div class="d-flex align-items-center justify-content-between border-bottom border-2 border-dark pb-2 mb-2">
            <img src="logo.jpeg" style="width: 58px; height: 58px; object-fit: contain;" alt="Logo">
            <div class="text-center flex-grow-1 px-2">
                <h2 class="mb-0 fw-bold" style="font-size: 20pt;">تنظیم اولاد حضرت حاجی بہادرؒ، کوہاٹ</h2>
                <div class="fw-bold" style="font-size: 12pt;">ماہانہ کرایہ تفصیل — <?php echo htmlspecialchars($selected_month_urdu); ?></div>
            </div>
            <div class="text-start" style="font-size: 9pt; min-width: 110px;">
                <div><strong>تاریخ:</strong> <?php echo date('d-m-Y'); ?></div>
                <div><strong>صفحہ:</strong> A4 Portrait</div>
            </div>
        </div>
    </div>
    <div class="print-only mb-3 text-center fw-bold" dir="rtl" style="font-size: 12.5px; border-bottom: 1px solid #ccc; padding-bottom: 8px;">
        کل وصول شدہ رقم: <?php echo number_format($total_monthly_received); ?> روپے &nbsp;|&nbsp;
        وصول شدہ دکانیں: <?php echo $paid_renters_count; ?> / <?php echo count($all_renters); ?> &nbsp;|&nbsp;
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
    <div class="card border-0 shadow-sm p-3 p-md-4">
        <!-- Inner Pills for Received vs Unpaid -->
        <div class="d-flex justify-content-center mb-4 no-print">
            <ul class="nav nav-pills flex-wrap justify-content-center" id="monthlySubTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo $subtab === 'received' ? 'active' : ''; ?> btn-sm px-3" id="received-tab" data-bs-toggle="pill" data-bs-target="#received-view" data-subtab="received" type="button" role="tab">وصول شدہ رسیدیں (Received Receipts - <?php echo count($monthly_records); ?>)</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo $subtab === 'unpaid' ? 'active' : ''; ?> btn-sm px-3" id="unpaid-tab" data-bs-toggle="pill" data-bs-target="#unpaid-view" data-subtab="unpaid" type="button" role="tab">غیر وصول شدہ دکاندار (Unpaid Renters - <?php echo count($unpaid_renters); ?>)</button>
                </li>
            </ul>
        </div>

        <div class="tab-content" id="monthlySubTabContent">
            <!-- Received Receipts View -->
            <div class="tab-pane fade <?php echo $subtab === 'received' ? 'show active' : ''; ?>" id="received-view" role="tabpanel">
                <!-- Batch Actions -->
                <?php if($can_rents_edit): ?>
                <div class="no-print d-flex flex-wrap justify-content-start gap-2 mb-3">
                    <button type="button" class="btn btn-primary btn-sm" onclick="handleBatchPrint(this)"><i class="fas fa-print me-1"></i> منتخب کردہ A4 پرنٹ کریں (Print Selected)</button>
                    <button type="button" class="btn btn-warning btn-sm" onclick="handleBatchEdit()"><i class="fas fa-edit me-1"></i> منتخب کردہ ایڈٹ کریں (Edit Selected)</button>
                    <?php if(isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                    <button type="button" class="btn btn-danger btn-sm" onclick="handleBatchDelete()"><i class="fas fa-trash-alt me-1"></i> منتخب کردہ ڈیلیٹ کریں (Delete Selected)</button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <form id="batchActionForm" method="POST" action="batch_delete_rent_receipts.php">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm text-center align-middle mb-0" id="monthlyReceivedTable" dir="rtl">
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
                                <?php foreach ($monthly_records as $rec):
                                    $m_search = strtolower(trim(($rec['receipt_no'] ?? '') . ' ' . ($rec['shop_no'] ?? '') . ' ' . ($rec['shop_name'] ?? '') . ' ' . ($rec['shopkeeper_name'] ?? '') . ' ' . ($rec['month_from'] ?? '') . ' ' . ($rec['month_to'] ?? '')));
                                ?>
                                    <tr class="monthly-received-row" data-search="<?php echo htmlspecialchars($m_search, ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php if($can_rents_edit): ?>
                                        <td class="no-print"><input type="checkbox" name="ids[]" value="<?php echo $rec['id']; ?>" class="row-checkbox"></td>
                                        <?php endif; ?>
                                        <td class="fw-semibold"><?php echo htmlspecialchars($rec['receipt_no']); ?></td>
                                        <td><?php echo date('d-m-Y', strtotime($rec['receipt_date'])); ?></td>
                                        <td class="fw-bold"><?php echo htmlspecialchars($rec['shop_no']); ?></td>
                                        <td><?php echo htmlspecialchars($rec['shop_name']); ?></td>
                                        <td><?php echo htmlspecialchars($rec['shopkeeper_name']); ?></td>
                                        <td>
                                            <?php 
                                            echo htmlspecialchars($rec['month_from']); 
                                            if(!empty($rec['month_to'])) echo " تا " . htmlspecialchars($rec['month_to']);
                                            ?>
                                        </td>
                                        <td class="table-success fw-bold"><?php echo number_format($rec['amount_received']); ?></td>
                                        <td class="no-print">
                                            <div class="d-flex gap-1 justify-content-center flex-nowrap">
                                                <button type="button" onclick="tanzeemPrintUrl('print_rent_receipt.php?id=<?php echo $rec['id']; ?>', this, event)" class="btn btn-sm btn-primary" title="فوری A4 رسید پرنٹ (Print A4 Receipt)"><i class="fas fa-print"></i></button>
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
                                <tr class="table-dark" id="monthlyReceivedTotalRow" style="font-size:17px;">
                                    <?php if($can_rents_edit): ?>
                                    <td class="no-print"></td>
                                    <?php endif; ?>
                                    <td colspan="6" style="text-align:left;">کل وصولی (Total Received):</td>
                                    <td colspan="2" style="text-align:right;"><?php echo number_format($total_monthly_received); ?> روپے</td>
                                </tr>
                                <tr id="monthlyReceivedNoMatch" style="display:none;">
                                    <td colspan="<?php echo $table_colspan; ?>" class="text-muted fw-bold py-3">تلاش کے مطابق کوئی رسید نہیں ملی۔</td>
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
            <div class="tab-pane fade <?php echo $subtab === 'unpaid' ? 'show active' : ''; ?>" id="unpaid-view" role="tabpanel">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm text-center align-middle mb-0" id="monthlyUnpaidTable" dir="rtl">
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
                                    $renter_id = $r['id'];
                                    $latest_bal = isset($latest_receipts_by_renter[$renter_id]) ? $latest_receipts_by_renter[$renter_id]['remaining_balance'] : 0;
                                    $u_search = strtolower(trim(($r['shop_no'] ?? '') . ' ' . ($r['shop_name'] ?? '') . ' ' . ($r['shopkeeper_name'] ?? '') . ' ' . ($r['phone'] ?? '')));
                                ?>
                                    <tr class="monthly-unpaid-row" data-search="<?php echo htmlspecialchars($u_search, ENT_QUOTES, 'UTF-8'); ?>">
                                        <td><?php echo $k++; ?></td>
                                        <td class="fw-bold"><?php echo htmlspecialchars($r['shop_no']); ?></td>
                                        <td><?php echo htmlspecialchars($r['shop_name']); ?></td>
                                        <td><?php echo htmlspecialchars($r['shopkeeper_name']); ?></td>
                                        <td class="table-warning fw-bold text-danger"><?php echo number_format($r['monthly_rent']); ?></td>
                                        <td><?php echo htmlspecialchars($r['phone']); ?></td>
                                        <td class="no-print">
                                            <a href="generate_rent_receipt.php?renter_id=<?php echo $r['id']; ?>&month_from=<?php echo urlencode($selected_month); ?>&arrears=<?php echo $latest_bal; ?>" class="btn btn-sm btn-success"><i class="fas fa-plus me-1"></i> رسید بنائیں</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="monthlyUnpaidNoMatch" style="display:none;">
                                    <td colspan="7" class="text-muted fw-bold py-3">تلاش کے مطابق کوئی غیر وصول شدہ دکاندار نہیں ملا۔</td>
                                </tr>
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
            checkboxes.forEach(function (chk) {
                var row = chk.closest('tr');
                if (!row || row.style.display !== 'none') {
                    chk.checked = selectAllCheckbox.checked;
                }
            });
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
    
    <!-- Easy-Access Filter Card -->
    <div class="card border-0 shadow-sm p-3 mb-4 no-print rents-filter-box" dir="rtl">
        <form method="GET" action="rents_detail.php" class="row align-items-end g-2 tanzeem-filter-row">
            <input type="hidden" name="tab" value="yearly">
            <div class="col-6 col-md-2">
                <label class="form-label fw-bold"><i class="fas fa-calendar me-1 text-primary"></i> سال (Year):</label>
                <select name="year" class="form-select" onchange="this.form.submit()">
                    <?php for($yr = date('Y') + 1; $yr >= 2024; $yr--): ?>
                        <option value="<?php echo $yr; ?>" <?php echo (string)$selected_year === (string)$yr ? 'selected' : ''; ?>>
                            <?php echo $yr; ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label fw-bold"><i class="fas fa-filter text-success me-1"></i> ادائیگی اسٹیٹس:</label>
                <select id="yearlyStatusFilter" class="form-select" onchange="filterYearlyMatrix()">
                    <option value="all">تمام دکانات (All)</option>
                    <option value="has_unpaid">بقایا مہینے والی دکانیں (Has Unpaid)</option>
                    <option value="all_paid">مکمل ادا شدہ (All 12 Months Paid)</option>
                </select>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label fw-bold"><i class="fas fa-search text-primary me-1"></i> فوری تلاش (Shop / Owner):</label>
                <input type="text" id="yearlySearchInput" class="form-control" placeholder="دکان نمبر یا دکاندار..." oninput="filterYearlyMatrix()">
            </div>
            <div class="col-12 col-md-4 d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-success flex-fill"><i class="fas fa-filter me-1"></i> فلٹر</button>
                <a href="rents_detail.php?tab=yearly" class="btn btn-outline-secondary flex-fill"><i class="fas fa-undo me-1"></i> صاف</a>
                <button type="button" onclick="tanzeemRefreshRents(this)" class="btn btn-outline-primary flex-fill"><i class="fas fa-sync-alt me-1"></i> ریفریش</button>
                <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary flex-fill"><i class="fas fa-print me-1"></i> پرنٹ A4</button>
            </div>
        </form>
        <div class="mt-2 pt-2 border-top text-muted small d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><i class="fas fa-info-circle text-primary me-1"></i> پرنٹ سائز: <strong>Normal A4 Landscape (297mm × 210mm)</strong> — تمام 12 مہینے خودکار صفحے پر فٹ ہوں گے۔</span>
            <span class="fw-bold text-dark" id="yearlyMatchedBadge"></span>
        </div>
    </div>

    <!-- Print Header (Normal A4 Landscape) -->
    <div class="print-only yearly-print-header mb-2" dir="rtl">
        <div class="d-flex align-items-center justify-content-between border-bottom pb-2 mb-2" style="border-bottom: 2px solid #000 !important;">
            <div style="width: 75px; text-align: right;">
                <img src="logo.jpeg" style="width: 60px; height: 60px; object-fit: contain; border-radius: 6px;" alt="Logo">
            </div>
            <div class="text-center flex-grow-1">
                <h2 style="font-family: 'Outfit', 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', serif; font-size: 22pt; margin: 0; line-height: 1.2; font-weight: bold; color: #000;">
                    تنظیم اولاد حضرت حاجی بہادرؒ، کوہاٹ
                </h2>
                <div style="font-size: 12pt; font-weight: bold; margin-top: 2px; color: #111;">
                    سالانہ کرایہ وصولی گرڈ رپورٹ (دکانات) — سال <?php echo htmlspecialchars($selected_year); ?>
                </div>
                <div style="font-size: 8pt; color: #555; margin-top: 2px;">
                    نارمل A4 افقی سائز (Normal A4 Landscape)
                </div>
            </div>
            <div style="width: 190px; text-align: left; font-size: 8.5pt; line-height: 1.4; color: #222;">
                <div><strong>تاریخ پرنٹ:</strong> <?php echo date('d-m-Y'); ?></div>
                <div><strong>وقت:</strong> <?php echo date('h:i A'); ?></div>
                <div><strong>کل فعال دکانات:</strong> <?php echo count($all_renters); ?></div>
            </div>
        </div>
    </div>

    <!-- Matrix Table Card Container -->
    <div class="card border-0 shadow-sm p-3 p-md-4 yearly-table-card">
        <div class="table-responsive">
            <table class="table table-bordered table-sm text-center align-middle matrix-table" id="yearlyMatrixTable" dir="rtl">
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

                        $paid_months_cnt = 0;
                        $month_cells_html = '';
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
                                $paid_months_cnt++;
                                $month_cells_html .= '<td class="matrix-cell-paid col-month">';
                                $month_cells_html .= '<a href="print_rent_receipt.php?id=' . $found_receipt['id'] . '" class="d-block py-1" style="text-decoration:none;" title="رسید نمبر: ' . htmlspecialchars($found_receipt['receipt_no']) . '"><i class="fas fa-check-circle me-1"></i> ' . number_format($r['monthly_rent']) . '</a>';
                                $month_cells_html .= '</td>';
                            } else {
                                $month_cells_html .= '<td class="matrix-cell-unpaid col-month py-1">—</td>';
                            }
                        }
                        $y_search = strtolower(trim(($r['shop_no'] ?? '') . ' ' . ($r['shopkeeper_name'] ?? '') . ' ' . ($r['shop_name'] ?? '')));
                    ?>
                        <tr class="yearly-shop-row" data-search="<?php echo htmlspecialchars($y_search, ENT_QUOTES, 'UTF-8'); ?>" data-unpaid="<?php echo 12 - $paid_months_cnt; ?>">
                            <td class="fw-bold col-shop-no"><?php echo htmlspecialchars($r['shop_no']); ?></td>
                            <td class="col-renter text-start">
                                <small class="d-block fw-bold"><?php echo htmlspecialchars($r['shopkeeper_name']); ?></small>
                                <small class="text-muted"><?php echo htmlspecialchars($r['shop_name']); ?></small>
                            </td>
                            <td class="col-rent fw-semibold"><?php echo number_format($r['monthly_rent']); ?></td>
                            <?php echo $month_cells_html; ?>
                            <td class="table-primary fw-bold text-primary col-total"><?php echo number_format($total_received_in_year); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="yearlyNoMatchRow" style="display:none;">
                        <td colspan="16" class="text-muted fw-bold py-3">منتخب فلٹر کے مطابق کوئی دکان نہیں ملی۔</td>
                    </tr>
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
    /* Keep global Outfit-first font stack so numbers remain large & legible alongside Urdu Nastaliq */
    body {
        font-family: 'Outfit', 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', 'Segoe UI', sans-serif;
    }
    
    /* Clean numeric font for prices, tables, forms, and stat figures */
    .value, .stat-card .value, .table td, .table th, .form-control, .form-select, .btn {
        font-family: 'Outfit', 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', 'Segoe UI', sans-serif;
    }

    /* Page Title styling */
    .section-title {
        color: #1e293b;
        font-size: 1.75rem;
        font-weight: 700;
    }

    /* Action Buttons hover effects */
    .btn {
        border-radius: 8px;
        font-weight: 600;
        transition: all 0.2s ease-in-out;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
    }
    .btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    /* Search Filters Styling */
    .rents-filter-box {
        background-color: #f8fafc;
        border: 1px solid #cbd5e1 !important;
        border-radius: 12px !important;
    }
    .rents-filter-box label {
        color: #334155;
        font-size: 0.88rem;
        margin-bottom: 5px;
    }
    .rents-filter-box .form-select, .rents-filter-box .form-control {
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 8px 12px;
        font-size: 0.94rem;
        color: #1e293b;
        background-color: #ffffff;
    }
    .rents-filter-box .form-select:focus, .rents-filter-box .form-control:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        outline: none;
    }

    /* Navigation Tabs */
    .nav.nav-tabs.rents-main-tabs {
        border-bottom: 2px solid #cbd5e1;
        margin-bottom: 20px;
        gap: 6px;
        flex-wrap: wrap;
    }
    .nav.nav-tabs.rents-main-tabs .nav-item .nav-link {
        border: 1px solid transparent;
        color: #475569;
        font-weight: 600;
        font-size: 0.96rem;
        padding: 10px 16px;
        border-radius: 10px 10px 0 0;
        transition: all 0.2s ease-in-out;
        position: relative;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .nav.nav-tabs.rents-main-tabs .nav-item .nav-link:hover {
        color: #1d4ed8;
        background-color: #f1f5f9;
    }
    .nav.nav-tabs.rents-main-tabs .nav-item .nav-link.active {
        color: #1d4ed8 !important;
        background-color: #ffffff;
        border-color: #cbd5e1 #cbd5e1 #ffffff;
    }
    .nav.nav-tabs.rents-main-tabs .nav-item .nav-link.active::after {
        content: '';
        position: absolute;
        bottom: -2px;
        left: 0;
        width: 100%;
        height: 3px;
        background-color: #2563eb;
        border-radius: 3px;
    }

    @media screen and (max-width: 575.98px) {
        .nav.nav-tabs.rents-main-tabs {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 4px;
            border-bottom: none;
            background: #e2e8f0;
            padding: 4px;
            border-radius: 10px;
        }
        .nav.nav-tabs.rents-main-tabs .nav-item .nav-link {
            width: 100%;
            justify-content: center;
            text-align: center;
            padding: 8px 6px;
            font-size: 0.8rem;
            border-radius: 8px;
            flex-direction: column;
            gap: 2px;
        }
        .nav.nav-tabs.rents-main-tabs .nav-item .nav-link.active {
            border-color: transparent;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
        }
        .nav.nav-tabs.rents-main-tabs .nav-item .nav-link.active::after {
            display: none;
        }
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
        /* Normal A4 Landscape (297mm × 210mm) so 12-month grid prints cleanly on standard A4 */
        @page { 
            size: A4 landscape; 
            margin: 6mm 8mm; 
        }
        <?php else: ?>
        /* Normal A4 Portrait (210mm × 297mm) for Summary & Monthly reports */
        @page { 
            size: A4 portrait; 
            margin: 9mm 10mm; 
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
           YEARLY GRID MATRIX TABLE — 100% FULL FIT (NORMAL A4 LANDSCAPE)
           ============================================================== */
        .matrix-table {
            width: 100% !important;
            min-width: 100% !important;
            max-width: 100% !important;
            table-layout: fixed !important;
            border-collapse: collapse !important;
            border: 1.5px solid #000 !important;
            margin: 0 !important;
            font-size: 7.5pt !important;
            page-break-inside: auto;
        }

        .matrix-table tr {
            page-break-inside: avoid;
            page-break-after: auto;
        }

        .matrix-table th, 
        .matrix-table td {
            border: 0.8px solid #333 !important;
            padding: 2.5px 1.5px !important;
            vertical-align: middle !important;
            text-align: center !important;
            word-break: break-word !important;
            overflow: hidden !important;
            line-height: 1.15 !important;
            font-size: 7.5pt !important;
        }

        .matrix-table thead th {
            background-color: #e2e8f0 !important;
            color: #000000 !important;
            font-weight: 700 !important;
            font-size: 7.5pt !important;
            border-bottom: 1.5px solid #000000 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* 16 Columns Exact Proportions for A4 Landscape (Sum = 100.0%) */
        .matrix-table .col-shop-no { width: 5.5% !important; }
        .matrix-table .col-renter   { width: 16.5% !important; }
        .matrix-table .col-rent     { width: 6.5% !important; white-space: nowrap; }
        .matrix-table .col-month    { width: 5.3% !important; white-space: nowrap; }
        .matrix-table .col-total    { width: 7.9% !important; white-space: nowrap; }

        .matrix-table td.col-renter {
            text-align: right !important;
            padding-right: 4px !important;
            padding-left: 3px !important;
        }
        .matrix-table td.col-renter small {
            font-size: 7pt !important;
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
            font-size: 7.4pt !important;
            display: inline-block !important;
            padding: 0 !important;
        }

        .matrix-cell-unpaid {
            background-color: #ffffff !important;
            color: #94a3b8 !important;
            font-size: 7.5pt !important;
        }

        .matrix-table .grand-total-row td {
            background-color: #e2e8f0 !important;
            color: #000000 !important;
            font-weight: 800 !important;
            font-size: 8.2pt !important;
            border-top: 2px solid #000000 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        .yearly-print-signatures {
            page-break-inside: avoid;
        }

        /* Stack summary sections cleanly full-width on normal A4 Portrait */
        .rents-summary-split {
            display: block !important;
        }
        .rents-summary-split > div {
            width: 100% !important;
            max-width: 100% !important;
            flex: 0 0 100% !important;
            margin-bottom: 12px !important;
        }
    }
</style>

<script>
function tanzeemRefreshRents(btn) {
    if (btn) {
        var icon = btn.querySelector('i');
        if (icon) icon.classList.add('fa-spin');
        btn.disabled = true;
    }
    var url = new URL(window.location.href);
    var activeSub = document.querySelector('#monthlySubTabs .nav-link.active');
    if (activeSub && activeSub.dataset.subtab) {
        url.searchParams.set('subtab', activeSub.dataset.subtab);
    }
    window.location.href = url.toString();
}

function filterSummaryArrears(q) {
    var query = (q || '').trim().toLowerCase();
    var rows = document.querySelectorAll('#summaryArrearsTable tbody tr.summary-arrear-row');
    if (!rows.length) return;
    var visible = 0;
    rows.forEach(function (row) {
        var hay = (row.dataset.search || row.textContent || '').toLowerCase();
        var show = !query || hay.indexOf(query) !== -1;
        row.style.display = show ? '' : 'none';
        if (show) visible++;
    });
    var emptyRow = document.getElementById('summaryNoMatchRow');
    if (emptyRow) emptyRow.style.display = visible === 0 ? '' : 'none';
    var badge = document.getElementById('summaryArrearsBadge');
    if (badge) badge.textContent = visible + ' / ' + rows.length;
}

function filterMonthlyTables(q) {
    var query = (q || '').trim().toLowerCase();
    var recRows = document.querySelectorAll('#monthlyReceivedTable tbody tr.monthly-received-row');
    var recVisible = 0;
    recRows.forEach(function (row) {
        var hay = (row.dataset.search || row.textContent || '').toLowerCase();
        var show = !query || hay.indexOf(query) !== -1;
        row.style.display = show ? '' : 'none';
        if (show) recVisible++;
    });
    var recEmpty = document.getElementById('monthlyReceivedNoMatch');
    if (recEmpty) recEmpty.style.display = (recRows.length > 0 && recVisible === 0) ? '' : 'none';

    var unpRows = document.querySelectorAll('#monthlyUnpaidTable tbody tr.monthly-unpaid-row');
    var unpVisible = 0;
    unpRows.forEach(function (row) {
        var hay = (row.dataset.search || row.textContent || '').toLowerCase();
        var show = !query || hay.indexOf(query) !== -1;
        row.style.display = show ? '' : 'none';
        if (show) unpVisible++;
    });
    var unpEmpty = document.getElementById('monthlyUnpaidNoMatch');
    if (unpEmpty) unpEmpty.style.display = (unpRows.length > 0 && unpVisible === 0) ? '' : 'none';
}

function filterYearlyMatrix() {
    var qEl = document.getElementById('yearlySearchInput');
    var stEl = document.getElementById('yearlyStatusFilter');
    var query = qEl ? qEl.value.trim().toLowerCase() : '';
    var status = stEl ? stEl.value : 'all';
    var rows = document.querySelectorAll('#yearlyMatrixTable tbody tr.yearly-shop-row');
    if (!rows.length) return;

    var visible = 0;
    rows.forEach(function (row) {
        var hay = (row.dataset.search || row.textContent || '').toLowerCase();
        var unpaid = parseInt(row.dataset.unpaid || '0', 10);
        var matchText = !query || hay.indexOf(query) !== -1;
        var matchStatus = (status === 'all') ||
            (status === 'has_unpaid' && unpaid > 0) ||
            (status === 'all_paid' && unpaid === 0);
        var show = matchText && matchStatus;
        row.style.display = show ? '' : 'none';
        if (show) visible++;
    });

    var emptyRow = document.getElementById('yearlyNoMatchRow');
    if (emptyRow) emptyRow.style.display = visible === 0 ? '' : 'none';
    var badge = document.getElementById('yearlyMatchedBadge');
    if (badge) badge.textContent = 'نمائش: ' + visible + ' / ' + rows.length + ' دکانات';
}

document.addEventListener('DOMContentLoaded', function () {
    // Keep active subtab synced in URL & hidden form input so Refresh / Reload stays on the same tab & subtab
    document.querySelectorAll('#monthlySubTabs button[data-subtab]').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () {
            var st = btn.dataset.subtab || 'received';
            var inp = document.getElementById('monthlySubtabInput');
            if (inp) inp.value = st;
            try {
                var u = new URL(window.location.href);
                u.searchParams.set('subtab', st);
                window.history.replaceState(null, '', u.toString());
            } catch (e) {}
            window.dispatchEvent(new Event('resize'));
        });
    });

    filterSummaryArrears('');
    filterYearlyMatrix();
});
</script>

<?php include 'footer.php'; ?>
