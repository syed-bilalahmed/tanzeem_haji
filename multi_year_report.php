<?php
include 'config.php';
include_once 'auth_session.php';
include_once 'finance_helper.php';
if (!has_permission('reports')) { die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view multi-year reports.</div>"); }
include 'header.php';

$start_year = tanzeem_normalize_year($_GET['start_year'] ?? date('Y'));
$end_year = tanzeem_normalize_year($_GET['end_year'] ?? (date('Y') + 4)); // Default 5 year range

if ($end_year < $start_year) $end_year = $start_year;

$urdu_months = [
    1 => 'جنوری', 2 => 'فروری', 3 => 'مارچ', 4 => 'اپریل', 
    5 => 'مئی', 6 => 'جون', 7 => 'جولائی', 8 => 'اگست', 
    9 => 'ستمبر', 10 => 'اکتوبر', 11 => 'نومبر', 12 => 'دسمبر'
];

$end_month = isset($_GET['end_month']) ? intval($_GET['end_month']) : 12;
if ($end_month < 1) $end_month = 1;
if ($end_month > 12) $end_month = 12;

// --- DATA PREPARATION ---
$years_data = [];
$grand_total_inc = 0.0;
$grand_total_exp = 0.0;

// Funds Aggregation across all years
$total_funds_inc = ['cash'=>0.0, 'dargah'=>0.0, 'qabristan'=>0.0, 'masjid'=>0.0, 'urs'=>0.0];
$total_funds_exp = ['cash'=>0.0, 'dargah'=>0.0, 'qabristan'=>0.0, 'masjid'=>0.0, 'urs'=>0.0];
$total_cat_col = ['darbar'=>0.0, 'indoor'=>0.0, 'outdoor'=>0.0];
$grand_total_col = 0.0;

$urdu_months_list = [
    1  => 'جنوری',  2  => 'فروری',  3  => 'مارچ',   4  => 'اپریل',
    5  => 'مئی',    6  => 'جون',    7  => 'جولائی',  8  => 'اگست',
    9  => 'ستمبر', 10  => 'اکتوبر', 11  => 'نومبر',  12  => 'دسمبر'
];

// Per-year monthly detail storage (for Portion 4)
$years_monthly = [];

for ($y = $start_year; $y <= $end_year; $y++) {
    $summary = tanzeem_year_financial_summary($pdo, $y);
    
    $y_col = 0.0;
    $y_inc_total = 0.0;
    $y_exp_total = 0.0;
    
    $y_funds_inc = ['cash'=>0.0, 'dargah'=>0.0, 'qabristan'=>0.0, 'masjid'=>0.0, 'urs'=>0.0];
    $y_funds_exp = ['cash'=>0.0, 'dargah'=>0.0, 'qabristan'=>0.0, 'masjid'=>0.0, 'urs'=>0.0];
    $y_cat_col = ['darbar'=>0.0, 'indoor'=>0.0, 'outdoor'=>0.0];

    $y_end_m = ($y == $end_year) ? $end_month : 12;

    // Collect monthly details for Portion 4
    $y_months_detail = [];
    foreach ($summary['months'] as $m_summary) {
        $m_num = (int)$m_summary['month'];
        if ($m_num >= 1 && $m_num <= $y_end_m) {
            $y_col += $m_summary['collection_total'];
            $y_inc_total += $m_summary['income_fresh'];
            $y_exp_total += $m_summary['expense_total'];
            
            $y_cat_col['darbar'] += $m_summary['collection_breakdown']['darbar'];
            $y_cat_col['indoor'] += $m_summary['collection_breakdown']['indoor'];
            $y_cat_col['outdoor'] += $m_summary['collection_breakdown']['outdoor'];

            $y_months_detail[] = [
                'month_num'   => $m_num,
                'month_name'  => $urdu_months_list[$m_num] ?? "ماہ $m_num",
                'income'      => $m_summary['income_fresh'],
                'expense'     => $m_summary['expense_total'],
                'net'         => $m_summary['income_fresh'] - $m_summary['expense_total'],
                'col'         => $m_summary['collection_total'],
                'has_data'    => ($m_summary['income_fresh'] > 0 || $m_summary['expense_total'] > 0 || $m_summary['collection_total'] > 0),
            ];
        }
    }
    $years_monthly[$y] = $y_months_detail;

    // Compute per-fund fresh income and expenses for year $y up to $y_end_m
    $prev_net_by_fund = ['dargah'=>0.0,'qabristan'=>0.0,'masjid'=>0.0,'urs'=>0.0];
    if ($y > 2024) {
        $prev_year_dec_manual = tanzeem_month_ledger_summary($pdo, 'income', '12', $y - 1, false);
        $prev_year_dec_exp    = tanzeem_month_ledger_summary($pdo, 'expense', '12', $y - 1, false);
        if ($prev_year_dec_manual !== null) {
            foreach (['dargah','qabristan','masjid','urs'] as $__f) {
                $prev_net_by_fund[$__f] = (float)($prev_year_dec_manual[$__f] ?? 0.0) - (float)($prev_year_dec_exp[$__f] ?? 0.0);
            }
        }
    }

    for ($__m = 1; $__m <= $y_end_m; $__m++) {
        $__ms = str_pad($__m, 2, '0', STR_PAD_LEFT);
        $__manual = tanzeem_month_ledger_summary($pdo, 'income', $__ms, $y, false);
        $__exp    = tanzeem_month_ledger_summary($pdo, 'expense', $__ms, $y, false);

        foreach (['dargah','qabristan','masjid','urs'] as $__f) {
            $__manual_f = (float)(($__manual !== null) ? ($__manual[$__f] ?? 0.0) : 0.0);
            $__exp_f    = (float)($__exp[$__f] ?? 0.0);

            $__carry_f  = $prev_net_by_fund[$__f];
            $__fresh_f  = max(0.0, $__manual_f - $__carry_f);
            $__net_f    = $__manual_f - $__exp_f;

            $y_funds_inc[$__f] += $__fresh_f;
            $y_funds_exp[$__f] += $__exp_f;

            $prev_net_by_fund[$__f] = $__net_f;
        }
    }

    $spec_fresh = $y_funds_inc['dargah'] + $y_funds_inc['qabristan'] + $y_funds_inc['masjid'] + $y_funds_inc['urs'];
    $y_funds_inc['cash'] = max(0.0, $y_inc_total - $spec_fresh);

    $spec_exp = $y_funds_exp['dargah'] + $y_funds_exp['qabristan'] + $y_funds_exp['masjid'] + $y_funds_exp['urs'];
    $y_funds_exp['cash'] = max(0.0, $y_exp_total - $spec_exp);

    // Compute Net Funds Balances
    $y_funds_net = ['cash'=>0.0, 'dargah'=>0.0, 'qabristan'=>0.0, 'masjid'=>0.0, 'urs'=>0.0];
    foreach(['cash','dargah','qabristan','masjid','urs'] as $f) {
        $y_funds_net[$f] = $y_funds_inc[$f] - $y_funds_exp[$f];
    }

    $years_data[$y] = [
        'col' => $y_col,
        'inc_total' => $y_inc_total,
        'exp_total' => $y_exp_total,
        'net' => $y_inc_total - $y_exp_total,
        'cat_col' => $y_cat_col,
        'funds_inc' => $y_funds_inc,
        'funds_exp' => $y_funds_exp,
        'funds_net' => $y_funds_net
    ];

    $grand_total_inc += $y_inc_total;
    $grand_total_exp += $y_exp_total;
    
    // Summing up totals
    foreach(['cash','dargah','qabristan','masjid','urs'] as $f) {
        $total_funds_inc[$f] += $years_data[$y]['funds_inc'][$f];
        $total_funds_exp[$f] += $years_data[$y]['funds_exp'][$f];
    }

    foreach(['darbar','indoor','outdoor'] as $c) {
        $total_cat_col[$c] += $years_data[$y]['cat_col'][$c];
    }
    $grand_total_col += $years_data[$y]['col'];
}

$total_funds_net = ['cash'=>0.0, 'dargah'=>0.0, 'qabristan'=>0.0, 'masjid'=>0.0, 'urs'=>0.0];
foreach(['cash','dargah','qabristan','masjid','urs'] as $f) {
    $total_funds_net[$f] = $total_funds_inc[$f] - $total_funds_exp[$f];
}

$is_custom_range = ($end_month != 12);
$range_title = $is_custom_range 
    ? "کثیر سالانہ رپورٹ ($start_year تا " . $urdu_months[$end_month] . " $end_year)" 
    : "کثیر سالانہ رپورٹ (Multi-Year Report: $start_year - $end_year)";
?>

<div class="card shadow-sm" dir="rtl">
    <div class="no-print mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <h3 class="mb-0">کثیر سالانہ رپورٹ (Multi-Year Report)</h3>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <form class="d-flex flex-wrap align-items-center gap-2 mb-0 bg-white p-2 rounded border shadow-sm">
                    <div>
                        <label class="small text-muted d-block fw-bold mb-1">سے سال (From Year):</label>
                        <select name="start_year" class="form-select form-select-sm" style="width: 90px; height: 31px; font-family:'Outfit';">
                            <?php foreach(tanzeem_get_available_years($pdo, 25) as $y) echo "<option value='$y' ".($start_year==$y?'selected':'').">$y</option>"; ?>
                        </select>
                    </div>
                    <div>
                        <label class="small text-muted d-block fw-bold mb-1">تک سال (To Year):</label>
                        <select name="end_year" class="form-select form-select-sm" style="width: 90px; height: 31px; font-family:'Outfit';">
                            <?php foreach(tanzeem_get_available_years($pdo, 25) as $y) echo "<option value='$y' ".($end_year==$y?'selected':'').">$y</option>"; ?>
                        </select>
                    </div>
                    <div>
                        <label class="small text-muted d-block fw-bold mb-1">تک ماہ (Up to Month):</label>
                        <select name="end_month" class="form-select form-select-sm" style="width: 110px; height: 31px;">
                            <?php foreach($urdu_months as $num => $name) echo "<option value='$num' ".($end_month==$num?'selected':'').">$name</option>"; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-sm btn-dark px-3 align-self-end mb-0" style="height: 31px; border-radius: 4px;">دکھائیں</button>
                </form>
                <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-sm btn-success align-self-end mb-0 px-3 fw-bold" style="height: 31px;"><i class="fas fa-print me-1"></i> پرنٹ کریں (Print)</button>
                <a href="dashboard.php" onclick="return tanzeemGoBack('dashboard.php', event)" class="btn btn-sm btn-outline-secondary align-self-end mb-0 px-3 tanzeem-back-btn" style="height: 31px;"><i class="fas fa-arrow-right"></i> واپس</a>
            </div>
        </div>
        <!-- Explanation Info Box -->
        <div class="alert alert-info py-2 px-3 mb-2 text-start" style="font-size: 13.5px; border-radius: 8px; font-weight: 500;">
            <i class="fas fa-info-circle me-1"></i> <strong>وضاحت (Explanation):</strong> منتخب کردہ <strong>'تک ماہ' (Up to Month)</strong> صرف آخری سال کے میزان کے لیے لاگو ہوگا۔ سابقہ تمام سال مکمل (جنوری تا دسمبر) شمار کیے جائیں گے۔
        </div>
        

    </div>

    <!-- PRINT HEADER -->
    <div class="print-only">
        <?php get_org_header($range_title, "$start_year - $end_year", false); ?>
    </div>

    <!-- PORTION 1: ANNUAL OVERVIEW -->
    <div class="card mb-4 border shadow-sm">
        <div class="card-header bg-light py-2">
            <h5 class="m-0 text-dark fw-bold"><i class="fas fa-chart-line text-primary me-2"></i> پورشن ۱: کثیر سالانہ خلاصہ (Annual Overview Summary)</h5>
        </div>
        <div class="card-body p-2">
            <div class="table-responsive">
                <table class="table table-bordered text-center align-middle mb-0" style="border: 2px solid #000;">
                    <thead class="bg-dark text-white fw-bold">
                        <tr>
                            <th>سال (Year)</th>
                            <th>چندہ (Collections)</th>
                            <th>کل خالص آمدنی (Total Fresh Income)</th>
                            <th>کل اخراجات (Total Expenses)</th>
                            <th>صافی بچت (Net Balance)</th>
                            <th class="no-print">تفصیلی سالانہ رپورٹ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($years_data as $y => $d): ?>
                        <tr>
                            <td class="fw-bold fs-6" style="font-family:'Outfit';"><?php echo $y; ?></td>
                            <td style="font-family:'Outfit';"><?php echo number_format($d['col']); ?></td>
                            <td class="num-font text-success fw-bold">Rs <?php echo number_format($d['inc_total']); ?></td>
                            <td class="num-font text-danger">Rs <?php echo number_format($d['exp_total']); ?></td>
                            <td class="num-font fw-bold <?php echo $d['net']>=0?'text-primary':'text-danger'; ?>" style="font-size:1.05em; background-color:#e3f2fd;">Rs <?php echo number_format($d['net']); ?></td>
                            <td class="no-print">
                                <a href="year_report.php?year=<?php echo $y; ?>&start_month=1&end_month=12" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-0 fs-6">
                                    <i class="fas fa-external-link-alt me-1"></i> سال <?php echo $y; ?> کی تفصیلی رپورٹ
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="bg-dark text-white fw-bold" style="font-size: 1.05em;">
                        <tr>
                            <td>ٹوٹل میزان</td>
                            <td style="font-family:'Outfit';"><?php echo number_format($grand_total_col); ?></td>
                            <td class="num-font text-success">Rs <?php echo number_format($grand_total_inc); ?></td>
                            <td class="num-font text-danger">Rs <?php echo number_format($grand_total_exp); ?></td>
                            <td class="num-font text-warning" style="background-color:#0d6efd !important;">Rs <?php echo number_format($grand_total_inc - $grand_total_exp); ?></td>
                            <td class="no-print">-</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- PORTION 2: FUND STATUS PER YEAR (year_report.php style) -->
    <div class="card mb-4 border shadow-sm">
        <div class="card-header bg-light py-2">
            <h5 class="m-0 text-dark fw-bold"><i class="fas fa-folder-open text-primary me-2"></i> پورشن ۲: فنڈز کی سالانہ تفصیلی صورتحال (Yearly Fund Status Breakdown)</h5>
        </div>
        <div class="card-body p-2">
            <div class="table-responsive">
                <table class="table table-sm table-bordered border-dark text-center align-middle mb-0" style="border: 2px solid #000;">
                    <thead class="bg-light fw-bold" style="font-size: 1.05em;">
                        <tr>
                            <th width="10%">سال (Year)</th>
                            <th>فنڈ کی تفصیل (Fund Category)</th>
                            <th width="18%">خالص آمدن (Fresh Income)</th>
                            <th width="18%">اخراجات (Expenses)</th>
                            <th width="18%">صافی بچت (Net Balance)</th>
                        </tr>
                    </thead>
                    <?php 
                    $fund_names = [
                        'dargah' => 'درگاہ فنڈ (Dargah Fund)',
                        'qabristan' => 'قبرستان فنڈ (Qabristan Fund)',
                        'masjid' => 'مسجد فنڈ (Masjid Fund)',
                        'urs' => 'عرس فنڈ (Urs Fund)'
                    ];
                    
                    foreach($years_data as $y => $d):
                    ?>
                    <tbody class="year-block" style="page-break-inside: avoid !important; break-inside: avoid !important;">
                        <?php 
                        $first = true;
                        foreach (['dargah', 'qabristan', 'masjid', 'urs'] as $f):
                            $f_inc = $d['funds_inc'][$f];
                            $f_exp = $d['funds_exp'][$f];
                            $f_net = $d['funds_net'][$f];
                        ?>
                        <tr>
                            <?php if ($first): ?>
                                <td rowspan="5" class="fw-bold align-middle bg-light" style="font-size: 1.15em; font-family:'Outfit'; background-color: #f8f9fa !important; color: #000 !important; border-left: 2px solid #000 !important; border-right: 2px solid #000 !important;">
                                    <?php echo $y; ?>
                                </td>
                            <?php $first = false; endif; ?>
                            <td class="text-start ps-3"><?php echo $fund_names[$f]; ?></td>
                            <td class="num-font text-success" style="font-family:'Outfit';">Rs <?php echo number_format($f_inc); ?></td>
                            <td class="num-font text-danger" style="font-family:'Outfit';">Rs <?php echo number_format($f_exp); ?></td>
                            <td class="num-font fw-bold <?php echo $f_net >= 0 ? 'text-primary' : 'text-danger'; ?>" style="font-family:'Outfit'; background-color:#e8f4fd !important;">
                                Rs <?php echo number_format($f_net); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <!-- Year Total Row -->
                        <tr class="fw-bold" style="background-color: #f8f9fa;">
                            <td class="text-start ps-3 fw-bold">کل فنڈز میزان (Total Funds Balance)</td>
                            <td class="num-font fw-bold text-success" style="font-family:'Outfit';">Rs <?php echo number_format($d['inc_total']); ?></td>
                            <td class="num-font fw-bold text-danger" style="font-family:'Outfit';">Rs <?php echo number_format($d['exp_total']); ?></td>
                            <td class="num-font fw-bold <?php echo $d['net'] >= 0 ? 'text-primary' : 'text-danger'; ?>" style="font-family:'Outfit'; background-color:#d0e8ff !important; font-size:1.05em;">
                                Rs <?php echo number_format($d['net']); ?>
                            </td>
                        </tr>
                    </tbody>
                    <?php endforeach; ?>
                    <!-- Grand Total All Years -->
                    <tbody class="bg-dark text-white fw-bold" style="font-size: 1.1em; border-top: 3px solid #000 !important; page-break-inside: avoid !important;">
                        <tr>
                            <td colspan="2" class="text-start ps-3 text-white" style="background-color: #212529 !important;">تمام سالوں کا کل میزان (Grand Total All Years)</td>
                            <td class="num-font text-white" style="font-family:'Outfit'; background-color: #212529 !important;">Rs <?php echo number_format($grand_total_inc); ?></td>
                            <td class="num-font text-white" style="font-family:'Outfit'; background-color: #212529 !important;">Rs <?php echo number_format($grand_total_exp); ?></td>
                            <td class="num-font fw-bold <?php echo ($grand_total_inc - $grand_total_exp) >= 0 ? 'text-warning' : 'text-danger'; ?>" style="font-family:'Outfit'; background-color: #212529 !important; font-size:1.1em;">
                                Rs <?php echo number_format($grand_total_inc - $grand_total_exp); ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- PORTION 3: COLLECTIONS BREAKDOWN -->
    <div class="card mb-4 border shadow-sm">
        <div class="card-header bg-light py-2">
            <h5 class="m-0 text-dark fw-bold"><i class="fas fa-coins text-warning me-2"></i> پورشن ۳: چندہ کی تفصیل (Collections Breakdown)</h5>
        </div>
        <div class="card-body p-2">
            <div class="table-responsive">
                <table class="table table-bordered text-center align-middle mb-0" style="border: 2px solid #000;">
                    <thead class="bg-light fw-bold">
                        <tr>
                            <th>سال (Year)</th>
                            <th>دربار (Darbar)</th>
                            <th>اندرون (Indoor)</th>
                            <th>بیرون (Outdoor)</th>
                            <th>کل چندہ (Total)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($years_data as $y => $d): ?>
                        <tr>
                            <td class="fw-bold"><?php echo $y; ?></td>
                            <td style="font-family:'Outfit';"><?php echo number_format($d['cat_col']['darbar']); ?></td>
                            <td style="font-family:'Outfit';"><?php echo number_format($d['cat_col']['indoor']); ?></td>
                            <td style="font-family:'Outfit';"><?php echo number_format($d['cat_col']['outdoor']); ?></td>
                            <td class="fw-bold" style="font-family:'Outfit';"><?php echo number_format($d['col']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="bg-dark text-white fw-bold">
                        <tr>
                            <td>ٹوٹل (Totals)</td>
                            <td style="font-family:'Outfit';"><?php echo number_format($total_cat_col['darbar']); ?></td>
                            <td style="font-family:'Outfit';"><?php echo number_format($total_cat_col['indoor']); ?></td>
                            <td style="font-family:'Outfit';"><?php echo number_format($total_cat_col['outdoor']); ?></td>
                            <td style="font-family:'Outfit';"><?php echo number_format($grand_total_col); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
    <!-- PORTION 4: MONTHLY DETAIL PER YEAR -->
    <div class="card mb-4 border shadow-sm">
        <div class="card-header bg-light py-2">
            <h5 class="m-0 text-dark fw-bold"><i class="fas fa-calendar-alt text-success me-2"></i> پورشن ۴: ہر سال کی ماہانہ تفصیل (Monthly Breakdown Per Year)</h5>
        </div>
        <div class="card-body p-2">
            <?php foreach ($years_monthly as $yr => $months_det): ?>
            <div class="mb-3" style="page-break-inside: avoid !important; break-inside: avoid !important;">
                <h6 class="fw-bold text-white bg-dark px-3 py-2 mb-0 rounded-top" style="font-family:'Outfit'; font-size: 1.05em;">
                    <?php echo $yr; ?> &nbsp;—&nbsp; ماہانہ تفصیل
                    <?php if ($yr == $end_year && $end_month != 12): ?>
                        <small class="fw-normal opacity-75">(جنوری تا <?php echo $urdu_months_list[$end_month] ?? $end_month; ?>)</small>
                    <?php endif; ?>
                </h6>
                <table class="table table-bordered table-sm text-center align-middle mb-0" style="border: 1.5px solid #000; font-size: 0.97em;">
                    <thead class="fw-bold" style="background-color:#f0f4f8;">
                        <tr>
                            <th style="width:5%;">شمار</th>
                            <th style="width:16%;">مہینہ</th>
                            <th style="width:18%;">چندہ (Collections)</th>
                            <th style="width:20%;">خالص آمدن (Fresh Income)</th>
                            <th style="width:20%;">اخراجات (Expenses)</th>
                            <th style="width:21%; background-color:#e8f4fd;">صافی بچت (Net)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $m_idx = 1;
                        $yr_col_tot = 0.0;
                        $yr_inc_tot = 0.0;
                        $yr_exp_tot = 0.0;
                        $yr_net_tot = 0.0;
                        foreach ($months_det as $md):
                            $yr_col_tot += $md['col'];
                            $yr_inc_tot += $md['income'];
                            $yr_exp_tot += $md['expense'];
                            $yr_net_tot += $md['net'];
                            $net_cls = $md['net'] >= 0 ? 'text-primary' : 'text-danger';
                            $row_style = !$md['has_data'] ? 'color:#bbb;' : '';
                        ?>
                        <tr style="<?php echo $row_style; ?>">
                            <td class="text-muted"><?php echo $m_idx++; ?></td>
                            <td class="fw-bold" style="font-family:'Outfit';"><?php echo $md['month_name']; ?></td>
                            <td style="font-family:'Outfit';"><?php echo $md['has_data'] ? number_format($md['col']) : '—'; ?></td>
                            <td class="text-success fw-bold" style="font-family:'Outfit';"><?php echo $md['has_data'] ? 'Rs '.number_format($md['income']) : '—'; ?></td>
                            <td class="text-danger" style="font-family:'Outfit';"><?php echo $md['has_data'] ? 'Rs '.number_format($md['expense']) : '—'; ?></td>
                            <td class="fw-bold <?php echo $net_cls; ?>" style="font-family:'Outfit'; background-color:#f0f8ff !important;"><?php echo $md['has_data'] ? 'Rs '.number_format($md['net']) : '—'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="fw-bold" style="background-color:#1e293b; color:#fff; font-size:1.0em;">
                        <tr>
                            <td colspan="2" class="text-end pe-2">کل <?php echo $yr; ?></td>
                            <td style="font-family:'Outfit';"><?php echo number_format($yr_col_tot); ?></td>
                            <td style="font-family:'Outfit'; color:#86efac;">Rs <?php echo number_format($yr_inc_tot); ?></td>
                            <td style="font-family:'Outfit'; color:#fca5a5;">Rs <?php echo number_format($yr_exp_tot); ?></td>
                            <td style="font-family:'Outfit'; color:#fde047; font-size:1.07em;">Rs <?php echo number_format($yr_net_tot); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="print-only signature-block" style="margin-top: 40px !important; page-break-inside: avoid !important; break-inside: avoid !important;">
        <div style="display: flex !important; justify-content: space-between !important; width: 100% !important; align-items: flex-end !important;">
            <div style="width: 250px; text-align: center; border-top: 2px solid #000; padding-top: 10px; font-weight: bold; margin-left: 20px;">
                فنانس سیکرٹری (Finance Secretary)<br>
                Syed Afiat Hussain Shah
            </div>
            <div style="width: 250px; text-align: center; border-top: 2px solid #000; padding-top: 10px; font-weight: bold; margin-right: 20px;">
                صدر تنظیم (President)<br>
                Col Kamil Shah ( R )
            </div>
        </div>
    </div>

    <!-- Prepared By Footer -->
    <div class="print-only text-center mt-2" style="border-top: 1px solid #ccc; padding-top: 6px; font-size: 10pt; color: #000; page-break-inside: avoid !important; page-break-after: avoid !important; break-after: avoid !important;">
        <p class="mb-0 fw-bold">Prepared by: Tanzeem Aulad Hazrat Haji Bahadur</p>
    </div>
</div>

<style>
@media print {
    @page { 
        size: A4 portrait; 
        margin: 6mm 8mm !important; 
    }

    /* Prevent blank last page — critical fix */
    html, body {
        height: auto !important;
        min-height: 0 !important;
        overflow: visible !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    /* Container padding causes blank last page */
    .container {
        padding: 0 !important;
        margin: 0 !important;
        max-width: 100% !important;
    }
    
    /* Reset all wrappers */
    .main-wrapper, .content-wrapper, .card, .table-responsive {
        border: none !important;
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        overflow: visible !important;
        background-color: #fff !important;
        background: #fff !important;
        font-size: 8.8pt !important;
        line-height: 1.18 !important;
        color: #000 !important;
    }

    /* Hide navbar, footer, sidebar — main blank-page culprits */
    nav, footer, .navbar, .sidebar, #sidebar,
    .footer, #footer, #main-footer,
    .no-print { display: none !important; }

    .print-only { display: block !important; margin-top: 0 !important; padding-top: 0 !important; }
    
    /* Card styling for print */
    .card { border: none !important; box-shadow: none !important; margin-bottom: 4px !important; }
    .card-body { padding: 0 !important; }
    
    /* Table styling */
    .table-bordered, .table-bordered th, .table-bordered td { 
        border: 0.9px solid #000 !important; 
        border-color: #000 !important;
    }
    
    /* Compact table sizing for A4 portrait */
    .table td, .table th,
    .table-sm td, .table-sm th { 
        padding: 2.2px 4px !important; 
        font-size: 8.8pt !important;
        line-height: 1.18 !important;
        word-break: break-word !important;
        white-space: normal !important;
    }

    .table {
        table-layout: fixed !important;
        width: 100% !important;
        margin-bottom: 4px !important;
    }
    
    /* Prevent page breaks inside year blocks */
    .year-block {
        page-break-inside: avoid !important;
        break-inside: avoid !important;
    }
    
    /* Section card breaks */
    .card { 
        page-break-inside: avoid !important; 
        break-inside: avoid !important;
    }
    
    thead { display: table-header-group !important; }
    tfoot { display: table-footer-group !important; }
    tr { page-break-inside: avoid !important; }
    
    /* Bold text & headers */
    .fw-bold, strong, b, th, tfoot td, tr.fw-bold td {
        font-weight: 900 !important;
        color: #000 !important;
    }
    tfoot td, tr.fw-bold td { 
        font-size: 9.2pt !important; 
        font-weight: 900 !important;
        background-color: #e5e5e5 !important;
        color: #000 !important;
    }
    thead th {
        font-size: 9.0pt !important;
        font-weight: 900 !important;
        background-color: #f0f0f0 !important;
        color: #000 !important;
        border-bottom: 1.2px solid #000 !important;
    }
    
    /* Headings */
    h1 { font-size: 13pt !important; font-weight: 900 !important; color: #000 !important; }
    h3 { font-size: 11pt !important; font-weight: 900 !important; color: #000 !important; }
    h4 { font-size: 10pt !important; font-weight: 900 !important; color: #000 !important; }
    h5 { font-size: 9.8pt !important; margin: 4px 0 !important; font-weight: 900 !important; color: #000 !important; }
    
    /* Section headers */
    .card > .card-header { 
        display: block !important; 
        background: none !important; 
        border: none !important; 
        padding: 2px 0 !important; 
    }
    .card > .card-header h5 { color: #000 !important; font-weight: 900 !important; }
    .card > .card-header h5 i { display: none !important; }

    .signature-block {
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        page-break-after: avoid !important;
        break-after: avoid !important;
        margin-top: 8mm !important;
    }

    /* Last element — never add page after it */
    body > *:last-child,
    .main-wrapper > *:last-child,
    .content-wrapper > *:last-child {
        page-break-after: avoid !important;
        break-after: avoid !important;
        margin-bottom: 0 !important;
        padding-bottom: 0 !important;
    }
}
</style>

<?php include 'footer.php'; ?>
