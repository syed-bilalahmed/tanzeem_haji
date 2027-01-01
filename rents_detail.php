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

<div class="rents-page" dir="rtl">

<!-- Page Top Action Bar (Aligned RTL just like add_collection.php) -->
<div class="tanzeem-page-topbar no-print">
    <div class="d-flex align-items-center flex-wrap gap-2">
        <a href="dashboard.php" onclick="return tanzeemGoBack('dashboard.php', event)" class="btn btn-outline-secondary btn-sm tanzeem-back-btn">
            <i class="fas fa-arrow-right"></i> واپس (Back)
        </a>
        <div class="d-flex align-items-center gap-2">
            <span class="rd-title-icon"><i class="fas fa-store"></i></span>
            <div>
                <h2 class="section-title mb-0">کرایہ ریکارڈز و وصولی (Shop Rents)</h2>
                <small class="text-muted">دکانات کا کرایہ، ماہانہ وصولی، واجب الادا بقایا اور A4 رسیدیں</small>
            </div>
        </div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="renters.php" class="btn btn-outline-dark btn-sm"><i class="fas fa-users me-1"></i> دکاندار (Shopkeepers)</a>
        <?php if($can_rents_edit): ?>
        <a href="generate_rent_receipt.php" class="btn btn-outline-success btn-sm"><i class="fas fa-plus-circle me-1"></i> سنگل رسید</a>
        <a href="generate_rent_receipts_batch.php" class="btn btn-success btn-sm"><i class="fas fa-file-invoice-dollar me-1"></i> بیچ رسیدیں</a>
        <?php endif; ?>
        <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-dark btn-sm"><i class="fas fa-print me-1"></i> پرنٹ A4</button>
    </div>
</div>

<!-- Unified Command Card: Tabs Switcher + Active Filter Strip -->
<div class="rd-command-card no-print mb-4">
    <div class="rd-tabs-bar">
        <div class="rd-tab-switcher" role="tablist">
            <a class="rd-tab-btn <?php echo $tab == 'summary' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($tab_url_summary); ?>">
                <i class="fas fa-chart-pie"></i>
                <span>خلاصہ (Summary)</span>
            </a>
            <a class="rd-tab-btn <?php echo $tab == 'monthly' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($tab_url_monthly); ?>">
                <i class="fas fa-calendar-alt"></i>
                <span>ماہانہ تفصیل (Monthly)</span>
                <span class="rd-tab-count"><?php echo count($monthly_records); ?></span>
            </a>
            <a class="rd-tab-btn <?php echo $tab == 'yearly' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($tab_url_yearly); ?>">
                <i class="fas fa-th"></i>
                <span>سالانہ گرڈ (Yearly Grid)</span>
                <span class="rd-tab-count"><?php echo count($all_renters); ?></span>
            </a>
        </div>
    </div>

    <div class="rd-filter-bar">
        <?php if ($tab == 'summary'): ?>
        <form method="GET" action="rents_detail.php" class="rd-filter-grid">
            <input type="hidden" name="tab" value="summary">
            <div class="rd-field rd-field-sm">
                <label class="form-label">سال (Year)</label>
                <select name="year" class="form-select" onchange="this.form.submit()">
                    <?php for($yr = date('Y') + 1; $yr >= 2024; $yr--): ?>
                        <option value="<?php echo $yr; ?>" <?php echo (string)$selected_year === (string)$yr ? 'selected' : ''; ?>><?php echo $yr; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="rd-field rd-field-grow">
                <label class="form-label">فوری تلاش (Search Shop / Receipt)</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                    <input type="text" id="summarySearchInput" class="form-control border-start-0" placeholder="دکان نمبر، دکاندار کا نام یا رسید نمبر لکھیں..." oninput="filterSummaryArrears(this.value)">
                </div>
            </div>
            <div class="rd-field-actions">
                <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-filter"></i> فلٹر</button>
                <button type="button" onclick="tanzeemRefreshRents(this)" class="btn btn-outline-primary btn-sm" title="تازہ کریں"><i class="fas fa-sync-alt"></i> ریفریش</button>
                <a href="rents_detail.php?tab=summary" class="btn btn-outline-secondary btn-sm" title="صاف کریں"><i class="fas fa-undo"></i> صاف</a>
            </div>
        </form>
        <?php elseif ($tab == 'monthly'): ?>
        <form method="GET" action="rents_detail.php" class="rd-filter-grid" id="monthlyFilterForm">
            <input type="hidden" name="tab" value="monthly">
            <input type="hidden" name="subtab" id="monthlySubtabInput" value="<?php echo htmlspecialchars($subtab); ?>">
            <div class="rd-field rd-field-sm">
                <label class="form-label">مہینہ (Month)</label>
                <select name="month_name" class="form-select" onchange="this.form.submit()">
                    <?php foreach($month_map as $eng_month => $urdu_month): ?>
                        <option value="<?php echo $eng_month; ?>" <?php echo $selected_month_name === $eng_month ? 'selected' : ''; ?>><?php echo $urdu_month; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="rd-field rd-field-xs">
                <label class="form-label">سال (Year)</label>
                <select name="month_year" class="form-select" onchange="this.form.submit()">
                    <?php for($yr = date('Y') + 1; $yr >= 2024; $yr--): ?>
                        <option value="<?php echo $yr; ?>" <?php echo (string)$selected_month_year === (string)$yr ? 'selected' : ''; ?>><?php echo $yr; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="rd-field rd-field-grow">
                <label class="form-label">فوری تلاش (Search Receipt / Shopkeeper)</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                    <input type="text" id="monthlySearchInput" class="form-control border-start-0" placeholder="دکان نمبر، دکان، دکاندار یا رسید نمبر تلاش کریں..." oninput="filterMonthlyTables(this.value)">
                </div>
            </div>
            <div class="rd-field-actions">
                <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-filter"></i> فلٹر</button>
                <button type="button" onclick="tanzeemRefreshRents(this)" class="btn btn-outline-primary btn-sm" title="تازہ کریں"><i class="fas fa-sync-alt"></i> ریفریش</button>
                <a href="rents_detail.php?tab=monthly" class="btn btn-outline-secondary btn-sm" title="موجودہ مہینہ"><i class="fas fa-undo"></i> موجودہ مہینہ</a>
            </div>
        </form>
        <?php else: ?>
        <form method="GET" action="rents_detail.php" class="rd-filter-grid">
            <input type="hidden" name="tab" value="yearly">
            <div class="rd-field rd-field-xs">
                <label class="form-label">سال (Year)</label>
                <select name="year" class="form-select" onchange="this.form.submit()">
                    <?php for($yr = date('Y') + 1; $yr >= 2024; $yr--): ?>
                        <option value="<?php echo $yr; ?>" <?php echo (string)$selected_year === (string)$yr ? 'selected' : ''; ?>><?php echo $yr; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="rd-field rd-field-sm">
                <label class="form-label">اسٹیٹس (Status)</label>
                <select id="yearlyStatusFilter" class="form-select" onchange="filterYearlyMatrix()">
                    <option value="all">تمام دکانات (All)</option>
                    <option value="has_unpaid">بقایا مہینے والی (Has Unpaid)</option>
                    <option value="all_paid">مکمل ادا شدہ (All Paid)</option>
                </select>
            </div>
            <div class="rd-field rd-field-grow">
                <label class="form-label">فوری تلاش (Search Shop / Owner)</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                    <input type="text" id="yearlySearchInput" class="form-control border-start-0" placeholder="دکان نمبر یا دکاندار کا نام تلاش کریں..." oninput="filterYearlyMatrix()">
                </div>
            </div>
            <div class="rd-field-actions">
                <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-filter"></i> فلٹر</button>
                <button type="button" onclick="tanzeemRefreshRents(this)" class="btn btn-outline-primary btn-sm" title="تازہ کریں"><i class="fas fa-sync-alt"></i> ریفریش</button>
                <a href="rents_detail.php?tab=yearly" class="btn btn-outline-secondary btn-sm" title="صاف کریں"><i class="fas fa-undo"></i> صاف</a>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>

<div class="tab-content">
    
    <?php if ($tab == 'summary'): ?>
    <!-- === SUMMARY DASHBOARD TAB === -->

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

    <!-- Executive KPI Cards -->
    <div class="rd-kpi-grid rd-kpi-4 mb-4 no-print">
        <div class="rd-kpi-card theme-blue">
            <div class="rd-kpi-label">
                <span>کل فعال دکانیں (Active Shops)</span>
                <i class="fas fa-store text-primary"></i>
            </div>
            <div class="rd-kpi-value"><?php echo count($all_renters); ?></div>
            <div class="rd-kpi-sub">Active Shopkeepers</div>
        </div>

        <div class="rd-kpi-card theme-emerald">
            <div class="rd-kpi-label">
                <span>ماہانہ متوقع کرایہ (Monthly Target)</span>
                <i class="fas fa-coins text-success"></i>
            </div>
            <div class="rd-kpi-value">Rs <?php echo number_format($total_expected_monthly); ?></div>
            <div class="rd-kpi-sub">Expected Monthly Rent</div>
        </div>

        <div class="rd-kpi-card theme-grand">
            <div class="rd-kpi-label">
                <span>سالانہ وصولی (<?php echo htmlspecialchars($selected_year); ?>)</span>
                <i class="fas fa-wallet text-warning"></i>
            </div>
            <div class="rd-kpi-value">Rs <?php echo number_format($total_selected_year_received); ?></div>
            <div class="rd-kpi-sub">Current Month: Rs <?php echo number_format($total_current_month_received); ?></div>
        </div>

        <div class="rd-kpi-card theme-rose">
            <div class="rd-kpi-label">
                <span>کل واجب الادا بقایا (Total Arrears)</span>
                <i class="fas fa-exclamation-triangle text-danger"></i>
            </div>
            <div class="rd-kpi-value text-danger">Rs <?php echo number_format($total_outstanding_arrears); ?></div>
            <div class="rd-kpi-sub">Remaining Arrears Balance</div>
        </div>
    </div>

    <!-- Balanced Split Panels (7/5 on XL Screens) -->
    <div class="row g-3 g-lg-4 rents-summary-split">
        <!-- Outstanding Arrears Panel (Primary Actionable List on RTL Right) -->
        <div class="col-12 col-xl-7">
            <div class="rd-panel-card h-100">
                <div class="rd-panel-header theme-rose">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fas fa-hand-holding-usd"></i>
                        <span>واجب الادا بقایا جات (Outstanding Balances)</span>
                    </div>
                    <span class="badge bg-white text-danger fw-bold px-2 py-1" id="summaryArrearsBadge"></span>
                </div>
                <div class="rd-panel-body p-0">
                    <div class="table-responsive">
                        <table class="table rd-table text-center align-middle mb-0" id="summaryArrearsTable" dir="rtl">
                            <thead>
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
                                        <td><span class="rd-shop-pill"><?php echo htmlspecialchars($r['shop_no']); ?></span></td>
                                        <td class="fw-semibold text-start"><?php echo htmlspecialchars($r['shopkeeper_name']); ?></td>
                                        <td>
                                            <span class="rd-receipt-pill">#<?php echo htmlspecialchars($rc['receipt_no']); ?></span>
                                            <small class="d-block text-muted mt-1"><?php echo date('d-m-Y', strtotime($rc['receipt_date'])); ?></small>
                                        </td>
                                        <td><span class="rd-amt-danger">Rs <?php echo number_format($rc['remaining_balance']); ?></span></td>
                                        <td class="no-print">
                                            <a href="generate_rent_receipt.php?renter_id=<?php echo $r['id']; ?>&arrears=<?php echo $rc['remaining_balance']; ?>" class="btn btn-sm btn-outline-danger rounded-pill px-3" title="بقایا وصول کریں"><i class="fas fa-receipt"></i> وصول کریں</a>
                                        </td>
                                    </tr>
                                <?php 
                                    endif;
                                endforeach; 
                                if (!$has_arrears):
                                ?>
                                    <tr id="summaryEmptyStatic">
                                        <td colspan="5" class="text-success fw-bold py-4">کوئی بقایا جات نہیں ہیں! (All clear)</td>
                                    </tr>
                                <?php endif; ?>
                                <tr id="summaryNoMatchRow" style="display:none;">
                                    <td colspan="5" class="text-muted fw-bold py-4">تلاش کے مطابق کوئی بقایا ریکارڈ نہیں ملا۔</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Monthly Breakdown Panel -->
        <div class="col-12 col-xl-5">
            <div class="rd-panel-card h-100">
                <div class="rd-panel-header theme-emerald">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fas fa-chart-bar"></i>
                        <span>ماہانہ وصولی خلاصہ — <?php echo htmlspecialchars($selected_year); ?></span>
                    </div>
                    <span class="badge bg-white text-success fw-bold px-2 py-1">12 Months</span>
                </div>
                <div class="rd-panel-body p-0">
                    <div class="table-responsive">
                        <table class="table rd-table no-min-width text-center align-middle mb-0" dir="rtl">
                            <thead>
                                <tr>
                                    <th>مہینہ</th>
                                    <th>رسیدیں</th>
                                    <th>وصول شدہ رقم</th>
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
                                    $cnt_m = (int)$monthly_breakdown[$m]['count'];
                                    $rec_m = (float)$monthly_breakdown[$m]['received'];
                                ?>
                                    <tr>
                                        <td class="fw-bold text-dark"><?php echo $month_names_urdu[$m]; ?></td>
                                        <td>
                                            <?php if ($cnt_m > 0): ?>
                                                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle"><?php echo $cnt_m; ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">0</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($rec_m > 0): ?>
                                                <span class="rd-amt-success">Rs <?php echo number_format($rec_m); ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endfor; ?>
                                <tr class="rd-grand-row">
                                    <td>مجموعی وصولی (<?php echo htmlspecialchars($selected_year); ?>):</td>
                                    <td colspan="2" class="text-start fw-bold">Rs <?php echo number_format($grand_total_summary); ?> روپے</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($tab == 'monthly'): ?>
    <!-- === MONTHLY DETAILS TAB === -->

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
        <div class="alert alert-success alert-dismissible fade show mb-3 no-print"><i class="fas fa-check-circle me-1"></i> رسید کامیابی سے ڈیلیٹ ہو گئی۔ (Receipt deleted successfully)<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php elseif(isset($_GET['msg']) && $_GET['msg'] == 'batch_deleted'): ?>
        <div class="alert alert-success alert-dismissible fade show mb-3 no-print"><i class="fas fa-check-circle me-1"></i> منتخب کردہ رسیدیں کامیابی سے ڈیلیٹ ہو گئیں۔ (Selected receipts deleted successfully)<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <!-- Monthly Executive KPI Cards -->
    <div class="rd-kpi-grid rd-kpi-3 mb-4 no-print">
        <div class="rd-kpi-card theme-grand">
            <div class="rd-kpi-label">
                <span>کل وصول شدہ رقم (<?php echo htmlspecialchars($selected_month_urdu); ?>)</span>
                <i class="fas fa-coins text-warning"></i>
            </div>
            <div class="rd-kpi-value">Rs <?php echo number_format($total_monthly_received); ?></div>
            <div class="rd-kpi-sub">Total Monthly Rent Collected</div>
        </div>

        <div class="rd-kpi-card theme-emerald">
            <div class="rd-kpi-label">
                <span>وصول شدہ دکانیں (Paid Shops)</span>
                <i class="fas fa-check-circle text-success"></i>
            </div>
            <div class="rd-kpi-value text-success"><?php echo $paid_renters_count; ?> <small class="fs-6 text-muted">/ <?php echo count($all_renters); ?></small></div>
            <div class="rd-kpi-sub">Paid Shopkeepers This Month</div>
        </div>

        <div class="rd-kpi-card theme-rose">
            <div class="rd-kpi-label">
                <span>غیر وصول شدہ دکانیں (Unpaid Shops)</span>
                <i class="fas fa-clock text-danger"></i>
            </div>
            <div class="rd-kpi-value text-danger"><?php echo count($unpaid_renters); ?></div>
            <div class="rd-kpi-sub">Pending Rent Shopkeepers</div>
        </div>
    </div>

    <!-- Main Monthly Table Panel -->
    <div class="rd-panel-card">
        <div class="rd-panel-header theme-slate flex-wrap gap-2 no-print">
            <!-- Sub-Tab Pills -->
            <ul class="nav nav-pills rd-sub-pills mb-0" id="monthlySubTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo $subtab === 'received' ? 'active' : ''; ?>" id="received-tab" data-bs-toggle="pill" data-bs-target="#received-view" data-subtab="received" type="button" role="tab">
                        <i class="fas fa-receipt me-1"></i> وصول شدہ رسیدیں (<?php echo count($monthly_records); ?>)
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo $subtab === 'unpaid' ? 'active' : ''; ?>" id="unpaid-tab" data-bs-toggle="pill" data-bs-target="#unpaid-view" data-subtab="unpaid" type="button" role="tab">
                        <i class="fas fa-user-clock me-1"></i> غیر وصول شدہ دکاندار (<?php echo count($unpaid_renters); ?>)
                    </button>
                </li>
            </ul>

            <!-- Contextual Batch Action Bar (Visible cleanly when Received Tab is active) -->
            <?php if($can_rents_edit): ?>
            <div class="d-flex flex-wrap gap-2 align-items-center" id="monthlyBatchActionsBar" style="<?php echo $subtab === 'unpaid' ? 'display:none !important;' : ''; ?>">
                <button type="button" class="btn btn-primary btn-sm" onclick="handleBatchPrint(this)"><i class="fas fa-print"></i> منتخب A4 پرنٹ</button>
                <button type="button" class="btn btn-warning btn-sm" onclick="handleBatchEdit()"><i class="fas fa-edit"></i> ایڈٹ</button>
                <?php if(isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                <button type="button" class="btn btn-danger btn-sm" onclick="handleBatchDelete()"><i class="fas fa-trash-alt"></i> ڈیلیٹ</button>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <div class="rd-panel-body p-0">
            <div class="tab-content" id="monthlySubTabContent">
                <!-- Received Receipts View -->
                <div class="tab-pane fade <?php echo $subtab === 'received' ? 'show active' : ''; ?>" id="received-view" role="tabpanel">
                    <form id="batchActionForm" method="POST" action="batch_delete_rent_receipts.php">
                    <div class="table-responsive">
                        <table class="table rd-table text-center align-middle mb-0" id="monthlyReceivedTable" dir="rtl">
                            <thead>
                                <tr>
                                    <?php if($can_rents_edit): ?>
                                    <th class="no-print" style="width:38px;"><input type="checkbox" id="selectAll" class="form-check-input"></th>
                                    <?php endif; ?>
                                    <th>رسید نمبر</th>
                                    <th>تاریخ</th>
                                    <th>دکان نمبر</th>
                                    <th>دکان کا نام</th>
                                    <th>دکاندار</th>
                                    <th>مہینہ (Month)</th>
                                    <th>وصول شدہ رقم</th>
                                    <th class="no-print">ایکشن</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($monthly_records) > 0): ?>
                                    <?php foreach ($monthly_records as $rec):
                                        $m_search = strtolower(trim(($rec['receipt_no'] ?? '') . ' ' . ($rec['shop_no'] ?? '') . ' ' . ($rec['shop_name'] ?? '') . ' ' . ($rec['shopkeeper_name'] ?? '') . ' ' . ($rec['month_from'] ?? '') . ' ' . ($rec['month_to'] ?? '')));
                                    ?>
                                        <tr class="monthly-received-row" data-search="<?php echo htmlspecialchars($m_search, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php if($can_rents_edit): ?>
                                            <td class="no-print"><input type="checkbox" name="ids[]" value="<?php echo $rec['id']; ?>" class="row-checkbox form-check-input"></td>
                                            <?php endif; ?>
                                            <td><span class="rd-receipt-pill">#<?php echo htmlspecialchars($rec['receipt_no']); ?></span></td>
                                            <td class="text-muted small"><?php echo date('d-m-Y', strtotime($rec['receipt_date'])); ?></td>
                                            <td><span class="rd-shop-pill"><?php echo htmlspecialchars($rec['shop_no']); ?></span></td>
                                            <td><?php echo htmlspecialchars($rec['shop_name']); ?></td>
                                            <td class="fw-semibold"><?php echo htmlspecialchars($rec['shopkeeper_name']); ?></td>
                                            <td>
                                                <?php 
                                                echo htmlspecialchars($rec['month_from']); 
                                                if(!empty($rec['month_to'])) echo " تا " . htmlspecialchars($rec['month_to']);
                                                ?>
                                            </td>
                                            <td><span class="rd-amt-success">Rs <?php echo number_format($rec['amount_received']); ?></span></td>
                                            <td class="no-print">
                                                <div class="d-flex gap-1 justify-content-center flex-nowrap">
                                                    <button type="button" onclick="tanzeemPrintUrl('print_rent_receipt.php?id=<?php echo $rec['id']; ?>', this, event)" class="btn btn-sm btn-primary rd-icon-btn" title="فوری A4 رسید پرنٹ"><i class="fas fa-print"></i></button>
                                                    <a href="print_rent_receipt.php?id=<?php echo $rec['id']; ?>" class="btn btn-sm btn-outline-info rd-icon-btn" title="دیکھیں (Preview)"><i class="fas fa-eye"></i></a>
                                                    <?php if($can_rents_edit): ?>
                                                    <a href="edit_rent_receipt.php?id=<?php echo $rec['id']; ?>" class="btn btn-sm btn-outline-warning rd-icon-btn" title="ترمیم (Edit)"><i class="fas fa-edit"></i></a>
                                                    <?php endif; ?>
                                                    <?php if(isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                                                    <a href="delete_rent_receipt.php?id=<?php echo $rec['id']; ?>" class="btn btn-sm btn-outline-danger rd-icon-btn" onclick="return confirm('کیا آپ واقعی یہ رسید ڈیلیٹ کرنا چاہتے ہیں؟');" title="ڈیلیٹ (Delete)"><i class="fas fa-trash"></i></a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="rd-grand-row" id="monthlyReceivedTotalRow">
                                        <?php if($can_rents_edit): ?>
                                        <td class="no-print"></td>
                                        <?php endif; ?>
                                        <td colspan="6" style="text-align:left;">کل وصولی (Total Received):</td>
                                        <td colspan="2" style="text-align:right; font-size:1.05rem;">Rs <?php echo number_format($total_monthly_received); ?> روپے</td>
                                    </tr>
                                    <tr id="monthlyReceivedNoMatch" style="display:none;">
                                        <td colspan="<?php echo $table_colspan; ?>" class="text-muted fw-bold py-4">تلاش کے مطابق کوئی رسید نہیں ملی۔</td>
                                    </tr>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="<?php echo $table_colspan; ?>" class="text-muted fw-bold py-4">کوئی ریکارڈ موجود نہیں - <?php echo htmlspecialchars($selected_month_urdu); ?></td>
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
                        <table class="table rd-table text-center align-middle mb-0" id="monthlyUnpaidTable" dir="rtl">
                            <thead>
                                <tr>
                                    <th>شمار</th>
                                    <th>دکان نمبر</th>
                                    <th>دکان کا نام</th>
                                    <th>دکاندار</th>
                                    <th>ماہانہ کرایہ</th>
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
                                            <td class="text-muted fw-bold"><?php echo $k++; ?></td>
                                            <td><span class="rd-shop-pill"><?php echo htmlspecialchars($r['shop_no']); ?></span></td>
                                            <td><?php echo htmlspecialchars($r['shop_name']); ?></td>
                                            <td class="fw-semibold"><?php echo htmlspecialchars($r['shopkeeper_name']); ?></td>
                                            <td><span class="rd-amt-danger">Rs <?php echo number_format($r['monthly_rent']); ?></span></td>
                                            <td><?php echo htmlspecialchars($r['phone']); ?></td>
                                            <td class="no-print">
                                                <a href="generate_rent_receipt.php?renter_id=<?php echo $r['id']; ?>&month_from=<?php echo urlencode($selected_month); ?>&arrears=<?php echo $latest_bal; ?>" class="btn btn-sm btn-success rounded-pill px-3"><i class="fas fa-plus"></i> رسید بنائیں</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr id="monthlyUnpaidNoMatch" style="display:none;">
                                        <td colspan="7" class="text-muted fw-bold py-4">تلاش کے مطابق کوئی غیر وصول شدہ دکاندار نہیں ملا۔</td>
                                    </tr>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-success fw-bold py-4">ماشاء اللہ! تمام دکانداروں نے اس مہینے کا کرایہ ادا کر دیا ہے۔ (All Paid!)</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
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

    <!-- Yearly Executive KPI Strip -->
    <div class="rd-kpi-grid rd-kpi-3 mb-4 no-print">
        <div class="rd-kpi-card theme-grand">
            <div class="rd-kpi-label">
                <span>کل سالانہ وصولی (<?php echo htmlspecialchars($selected_year); ?>)</span>
                <i class="fas fa-coins text-warning"></i>
            </div>
            <div class="rd-kpi-value">Rs <?php echo number_format($total_selected_year_received); ?></div>
            <div class="rd-kpi-sub">Total Collected in <?php echo htmlspecialchars($selected_year); ?></div>
        </div>

        <div class="rd-kpi-card theme-blue">
            <div class="rd-kpi-label">
                <span>فعال دکانیں (Active Shops)</span>
                <i class="fas fa-store text-primary"></i>
            </div>
            <div class="rd-kpi-value"><?php echo count($all_renters); ?></div>
            <div class="rd-kpi-sub">Active Shopkeepers in Grid</div>
        </div>

        <div class="rd-kpi-card theme-emerald">
            <div class="rd-kpi-label">
                <span>ماہانہ متوقع ٹارگٹ (Monthly Target)</span>
                <i class="fas fa-calendar-check text-success"></i>
            </div>
            <div class="rd-kpi-value">Rs <?php echo number_format($total_expected_monthly); ?></div>
            <div class="rd-kpi-sub">Normal A4 Landscape Print Ready</div>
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

    <!-- Matrix Table Panel -->
    <div class="rd-panel-card yearly-table-card">
        <div class="rd-panel-header theme-emerald flex-wrap gap-2 no-print">
            <div class="d-flex align-items-center gap-2">
                <i class="fas fa-th"></i>
                <span>سالانہ 12 ماہ وصولی گرڈ — <?php echo htmlspecialchars($selected_year); ?></span>
                <span class="badge bg-white text-dark fw-bold px-2 py-1" id="yearlyMatchedBadge"></span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 small">
                <span class="badge bg-success bg-opacity-25 text-white border border-light border-opacity-50"><i class="fas fa-check-circle"></i> ادا شدہ (کلک کر کے A4 رسید دیکھیں)</span>
                <span class="badge bg-danger bg-opacity-25 text-white border border-light border-opacity-50">— غیر ادا شدہ</span>
            </div>
        </div>
        <div class="rd-panel-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-sm text-center align-middle matrix-table mb-0" id="yearlyMatrixTable" dir="rtl">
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
            </div>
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
</div><!-- /rents-page -->

<style>
    /* Keep global Outfit-first font stack so numbers remain large & legible alongside Urdu Nastaliq */
    body {
        font-family: 'Outfit', 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', 'Segoe UI', sans-serif;
    }

    .rents-page {
        max-width: 1320px;
        margin: 0 auto 36px auto;
    }

    .rd-title-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: linear-gradient(135deg, #065f46 0%, #059669 100%);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        box-shadow: 0 4px 12px rgba(5, 150, 105, 0.25);
        flex-shrink: 0;
    }

    .rents-page .section-title {
        color: #0f172a;
        font-size: 1.45rem;
        font-weight: 800;
        border-bottom: none;
        padding-bottom: 0;
    }

    .rents-page .btn {
        border-radius: 8px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        transition: all 0.16s ease;
    }

    /* Unified Command Card (Tabs + Filter Strip) */
    .rd-command-card {
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 4px 18px rgba(15, 23, 42, 0.06);
    }

    .rd-tabs-bar {
        padding: 12px 16px;
        background: #ffffff;
        border-bottom: 1px solid #e2e8f0;
    }

    .rd-tab-switcher {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
        background: #f1f5f9;
        padding: 5px;
        border-radius: 12px;
    }

    .rd-tab-btn {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 10px 14px;
        border-radius: 9px;
        text-decoration: none;
        color: #475569;
        font-weight: 700;
        font-size: 0.94rem;
        transition: all 0.18s ease;
        white-space: nowrap;
    }

    .rd-tab-btn:hover {
        color: #065f46;
        background: rgba(255, 255, 255, 0.65);
    }

    .rd-tab-btn.active {
        background: linear-gradient(135deg, #065f46 0%, #059669 100%);
        color: #ffffff;
        box-shadow: 0 4px 12px rgba(5, 150, 105, 0.28);
    }

    .rd-tab-count {
        background: rgba(15, 23, 42, 0.1);
        color: #334155;
        font-size: 0.75rem;
        padding: 1px 8px;
        border-radius: 999px;
        font-weight: 700;
    }

    .rd-tab-btn.active .rd-tab-count {
        background: rgba(255, 255, 255, 0.24);
        color: #ffffff;
    }

    .rd-filter-bar {
        padding: 12px 16px 14px;
        background: #f8fafc;
    }

    .rd-filter-grid {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 10px;
    }

    .rd-field label {
        font-size: 0.8rem;
        font-weight: 700;
        color: #475569;
        margin-bottom: 4px;
        display: block;
    }

    .rd-field .form-select,
    .rd-field .form-control {
        height: 38px;
        font-size: 0.9rem;
        border-radius: 8px;
        border-color: #cbd5e1;
    }

    .rd-field-xs { flex: 0 0 110px; }
    .rd-field-sm { flex: 0 0 165px; }
    .rd-field-grow { flex: 1 1 240px; min-width: 210px; }
    .rd-field-actions {
        display: flex;
        gap: 6px;
        align-items: center;
        flex-wrap: nowrap;
    }
    .rd-field-actions .btn {
        height: 38px;
        padding: 0 12px;
        white-space: nowrap;
    }

    /* Executive KPI Grid (Modeled after add_collection.php) */
    .rd-kpi-grid {
        display: grid;
        gap: 14px;
    }
    .rd-kpi-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .rd-kpi-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }

    .rd-kpi-card {
        border-radius: 14px;
        padding: 16px 18px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
        transition: transform 0.16s ease, box-shadow 0.16s ease;
    }
    .rd-kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.08);
    }

    .rd-kpi-card.theme-blue    { border-right: 4px solid #2563eb; background: #eff6ff; border-color: #bfdbfe; }
    .rd-kpi-card.theme-emerald { border-right: 4px solid #059669; background: #ecfdf5; border-color: #a7f3d0; }
    .rd-kpi-card.theme-rose    { border-right: 4px solid #dc2626; background: #fef2f2; border-color: #fecaca; }
    .rd-kpi-card.theme-grand {
        border: none;
        background: linear-gradient(135deg, #0f172a 0%, #065f46 100%);
        color: #ffffff;
        box-shadow: 0 8px 22px rgba(6, 95, 70, 0.25);
    }

    .rd-kpi-label {
        font-size: 0.88rem;
        font-weight: 700;
        color: #475569;
        margin-bottom: 6px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }
    .theme-grand .rd-kpi-label { color: #cbd5e1; }

    .rd-kpi-value {
        font-family: 'Outfit', sans-serif;
        font-size: 1.6rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.2;
    }
    .theme-grand .rd-kpi-value { color: #fde047; }

    .rd-kpi-sub {
        font-size: 0.78rem;
        color: #64748b;
        margin-top: 4px;
    }
    .theme-grand .rd-kpi-sub { color: #d1fae5; }

    /* Panel Cards */
    .rd-panel-card {
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
    }

    .rd-panel-header {
        padding: 13px 18px;
        color: #ffffff;
        font-weight: 700;
        font-size: 1rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .rd-panel-header.theme-emerald { background: linear-gradient(135deg, #065f46 0%, #059669 100%); }
    .rd-panel-header.theme-rose    { background: linear-gradient(135deg, #991b1b 0%, #dc2626 100%); }
    .rd-panel-header.theme-slate   { background: #f8fafc; color: #0f172a; border-bottom: 1px solid #cbd5e1; }

    /* Monthly Sub-Tab Pills */
    .rd-sub-pills {
        background: #e2e8f0;
        padding: 4px;
        border-radius: 10px;
        gap: 4px;
    }
    .rd-sub-pills .nav-link {
        border-radius: 8px;
        font-weight: 700;
        font-size: 0.88rem;
        padding: 7px 14px;
        color: #475569;
    }
    .rd-sub-pills .nav-link.active {
        background: #065f46 !important;
        color: #ffffff !important;
        box-shadow: 0 2px 8px rgba(6, 95, 70, 0.25);
    }

    /* Clean Modern Data Tables */
    .rd-table thead th {
        background: #0f172a !important;
        color: #f8fafc !important;
        font-weight: 600;
        font-size: 0.86rem;
        padding: 11px 10px !important;
        border-color: #1e293b !important;
        white-space: nowrap;
    }
    .rd-table tbody td {
        padding: 10px 8px !important;
        border-color: #e2e8f0 !important;
        font-size: 0.9rem;
    }
    .rd-table tbody tr:hover {
        background-color: #f8fafc !important;
    }

    .rd-grand-row td {
        background: #ecfdf5 !important;
        color: #064e3b !important;
        font-weight: 800;
        border-top: 2px solid #059669 !important;
    }

    /* Pills & Badges inside Tables */
    .rd-shop-pill {
        display: inline-block;
        background: #e0f2fe;
        color: #075985;
        font-weight: 700;
        padding: 2px 10px;
        border-radius: 999px;
        font-size: 0.84rem;
    }
    .rd-receipt-pill {
        display: inline-block;
        background: #f1f5f9;
        color: #334155;
        border: 1px solid #cbd5e1;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 6px;
        font-size: 0.82rem;
    }
    .rd-amt-success {
        display: inline-block;
        background: #dcfce7;
        color: #166534;
        font-weight: 700;
        padding: 3px 10px;
        border-radius: 8px;
        font-size: 0.88rem;
    }
    .rd-amt-danger {
        display: inline-block;
        background: #fee2e2;
        color: #991b1b;
        font-weight: 700;
        padding: 3px 10px;
        border-radius: 8px;
        font-size: 0.88rem;
    }
    .rd-icon-btn {
        width: 30px;
        height: 30px;
        padding: 0 !important;
        border-radius: 7px !important;
    }

    /* Responsive Adjustments for Screen Breakpoints */
    @media screen and (max-width: 991.98px) {
        .rd-kpi-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .rd-kpi-3 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .rd-kpi-3 .rd-kpi-card:first-child { grid-column: 1 / -1; }
    }

    @media screen and (max-width: 767.98px) {
        .rd-tabs-bar { padding: 10px; }
        .rd-filter-bar { padding: 10px; }
        .rd-field-xs, .rd-field-sm, .rd-field-grow { flex: 1 1 calc(50% - 6px); min-width: 140px; }
        .rd-field-grow { flex: 1 1 100%; }
        .rd-field-actions { flex: 1 1 100%; }
        .rd-field-actions .btn { flex: 1 1 auto; }
    }

    @media screen and (max-width: 575.98px) {
        .rd-tab-switcher { gap: 4px; padding: 4px; }
        .rd-tab-btn { flex-direction: column; padding: 8px 4px; font-size: 0.78rem; gap: 3px; text-align: center; }
        .rd-kpi-4, .rd-kpi-3 { grid-template-columns: 1fr; gap: 10px; }
        .rd-kpi-value { font-size: 1.35rem; }
    }

    /* Matrix Table Screen Styling + Sticky Shop Columns on Scroll */
    @media screen and (min-width: 576px) {
        .matrix-table th.col-shop-no,
        .matrix-table td.col-shop-no {
            position: sticky;
            right: 0;
            z-index: 3;
            background-color: #ffffff !important;
            min-width: 68px;
        }
        .matrix-table thead th.col-shop-no {
            background-color: #0f172a !important;
            z-index: 4;
        }
        .matrix-table th.col-renter,
        .matrix-table td.col-renter {
            position: sticky;
            right: 68px;
            z-index: 3;
            background-color: #ffffff !important;
            min-width: 165px;
            box-shadow: -3px 0 8px rgba(15, 23, 42, 0.06);
        }
        .matrix-table thead th.col-renter {
            background-color: #0f172a !important;
            z-index: 4;
        }
    }

    .matrix-table {
        border-collapse: separate !important;
        border-spacing: 0 !important;
    }
    .matrix-table thead th {
        background-color: #0f172a !important;
        color: #f8fafc !important;
        font-size: 0.84rem;
        padding: 10px 8px !important;
        white-space: nowrap;
    }
    .matrix-table td {
        border: 1px solid #e2e8f0 !important;
        font-size: 0.84rem;
        padding: 8px 6px !important;
    }
    .matrix-cell-paid {
        background-color: #f0fdf4 !important;
    }
    .matrix-cell-paid a {
        color: #15803d !important;
        font-weight: 700;
        font-size: 0.82rem;
    }
    .matrix-cell-unpaid {
        background-color: #fff5f5 !important;
        color: #dc2626 !important;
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
            var batchBar = document.getElementById('monthlyBatchActionsBar');
            if (batchBar) {
                batchBar.style.setProperty('display', st === 'received' ? 'flex' : 'none', st === 'received' ? '' : 'important');
            }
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
