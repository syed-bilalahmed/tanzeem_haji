<?php
include 'config.php';
include_once 'auth_session.php';
include_once 'finance_helper.php';
if (!has_permission('reports')) { die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view reports.</div>"); }
include 'header.php';

$year = tanzeem_normalize_year($_GET['year'] ?? null);
$blank = isset($_GET['blank']) && $_GET['blank'] == '1';

function render_val($val, $blank, $is_rs = false) {
    if ($blank) return '';
    $num = (float)$val;
    $formatted = number_format(abs($num));
    $prefix = $is_rs ? 'Rs. ' : '';
    if ($num < 0) {
        return '<span dir="ltr" style="unicode-bidi: isolate; direction: ltr; display: inline-block;">-' . $prefix . $formatted . '</span>';
    }
    return $prefix . $formatted;
}

$urdu_months = [
    1 => 'جنوری', 2 => 'فروری', 3 => 'مارچ', 4 => 'اپریل', 
    5 => 'مئی', 6 => 'جون', 7 => 'جولائی', 8 => 'اگست', 
    9 => 'ستمبر', 10 => 'اکتوبر', 11 => 'نومبر', 12 => 'دسمبر'
];

$start_month = isset($_GET['start_month']) ? intval($_GET['start_month']) : 1;
$end_month = isset($_GET['end_month']) ? intval($_GET['end_month']) : 12;

if ($start_month < 1) $start_month = 1;
if ($end_month > 12) $end_month = 12;
if ($start_month > $end_month) {
    $temp = $start_month;
    $start_month = $end_month;
    $end_month = $temp;
}

// DATA PREPARATION
$year_summary = tanzeem_year_financial_summary($pdo, $year);

$all_months_manual = [];
$all_months_exp    = [];
for ($__m = 1; $__m <= 12; $__m++) {
    $__ms = str_pad($__m, 2, '0', STR_PAD_LEFT);
    $all_months_manual[$__m] = tanzeem_month_ledger_summary($pdo, 'income', $__ms, $year, false);
    $all_months_exp[$__m]    = tanzeem_month_ledger_summary($pdo, 'expense', $__ms, $year, false);
}

$all_months_fresh = [];
$prev_net_by_fund = ['dargah'=>0.0,'qabristan'=>0.0,'masjid'=>0.0,'urs'=>0.0];
if ($year > 2024) {
    $prev_year_dec_inc = tanzeem_month_ledger_summary($pdo, 'income', '12', $year - 1, false);
    $prev_year_dec_exp = tanzeem_month_ledger_summary($pdo, 'expense', '12', $year - 1, false);
    if ($prev_year_dec_inc !== null && $prev_year_dec_exp !== null) {
        foreach (['dargah','qabristan','masjid','urs'] as $__f) {
            $prev_net_by_fund[$__f] = (float)($prev_year_dec_inc[$__f] ?? 0.0) - (float)($prev_year_dec_exp[$__f] ?? 0.0);
        }
    }
}
$start_net_by_fund = $prev_net_by_fund;

for ($__m = 1; $__m <= 12; $__m++) {
    $__ms = str_pad($__m, 2, '0', STR_PAD_LEFT);
    $__fresh_summary = tanzeem_month_ledger_summary($pdo, 'income', $__ms, $year, true);
    $all_months_fresh[$__m] = $__fresh_summary ?: tanzeem_empty_fund_summary();
}

// Calculate month-wise breakdown for 4 core funds (Combined)
$monthly_funds_breakdown = [];
foreach ($year_summary['months'] as $summary) {
    $m_num = (int)$summary['month'];
    if ($m_num >= $start_month && $m_num <= $end_month) {
        $inc_fresh = $all_months_fresh[$m_num] ?? [];
        $exp       = $all_months_exp[$m_num] ?? [];

        $month_funds = [];
        foreach (['dargah', 'qabristan', 'masjid', 'urs'] as $f) {
            $month_funds[$f] = [
                'fresh' => (float)($inc_fresh[$f] ?? 0.0),
                'exp'   => (float)($exp[$f] ?? 0.0)
            ];
        }

        $month_funds['total'] = [
            'fresh' => $summary['income_fresh'],
            'exp'   => $summary['expense_total']
        ];

        $monthly_funds_breakdown[$m_num] = [
            'name'  => $urdu_months[$m_num] ?? $summary['name'],
            'funds' => $month_funds
        ];
    }
}

$monthly_data = [];
$grand_total_start = 0.0;
$grand_total_inc = 0.0;
$grand_total_exp = 0.0;
$grand_total_col = 0.0;

$annual_funds_inc = tanzeem_empty_fund_summary();
$annual_funds_exp = tanzeem_empty_fund_summary();
$annual_cat_col = ['darbar' => 0.0, 'indoor' => 0.0, 'outdoor' => 0.0, 'total' => 0.0];

$dec_remaining = 0.0;

foreach ($year_summary['months'] as $summary) {
    $m_num = (int)$summary['month'];
    if ($m_num >= $start_month && $m_num <= $end_month) {
        $monthly_data[] = [
            'name' => $urdu_months[$m_num] ?? $summary['name'],
            'start' => $summary['starting_balance'],
            'fresh_inc' => $summary['income_fresh'],
            'inc' => $summary['income_total'],
            'exp' => $summary['expense_total'],
            'net' => $summary['net'],
            'col' => $summary['collection_total']
        ];
        
        $grand_total_start += $summary['starting_balance'];
        $grand_total_inc += $summary['income_fresh'];
        $grand_total_exp += $summary['expense_total'];
        $grand_total_col += $summary['collection_total'];
        
        // Sum funds for selected range
        foreach (tanzeem_fund_keys() as $key) {
            $annual_funds_inc[$key] += $summary['income_funds'][$key];
            $annual_funds_exp[$key] += $summary['expense_funds'][$key];
        }
        
        // Sum collections breakdown
        foreach ($annual_cat_col as $key => $val) {
            $annual_cat_col[$key] += $summary['collection_breakdown'][$key];
        }
        
        $dec_remaining = $summary['month_end_balance'];
    }
}

$initial_range_start = $monthly_data[0]['start'] ?? 0.0;
$range_end_net = !empty($monthly_data) ? $monthly_data[count($monthly_data) - 1]['net'] : 0.0;

$is_custom_range = ($start_month != 1 || $end_month != 12);
$range_title = $blank
    ? ($is_custom_range ? "خالی گوشوارہ شیٹ (" . $urdu_months[$start_month] . " تا " . $urdu_months[$end_month] . " " . $year . ")" : "خالی سالانہ گوشوارہ شیٹ (سال " . $year . ")")
    : ($is_custom_range 
        ? "گوشوارہ رپورٹ (" . $urdu_months[$start_month] . " تا " . $urdu_months[$end_month] . " " . $year . ")" 
        : "سالانہ گوشوارہ رپورٹ (سال " . $year . ")");
?>

<div class="card shadow-sm year-report-card" dir="rtl">
    <div class="no-print d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="dashboard.php" onclick="return tanzeemGoBack('dashboard.php', event)" class="btn btn-outline-secondary btn-sm tanzeem-back-btn"><i class="fas fa-arrow-right"></i> واپس (Back)</a>
            <h3 class="mb-0 fw-bold"><?php echo $blank ? 'خالی سالانہ گوشوارہ شیٹ (Blank Sheet)' : 'گوشوارہ رپورٹ (Financial Report)'; ?></h3>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <form class="d-flex flex-wrap align-items-center gap-2 mb-0 tanzeem-filter-row">
                <?php if ($blank): ?><input type="hidden" name="blank" value="1"><?php endif; ?>
                <select name="year" class="form-select" style="min-width: 100px; flex: 1 1 100px; height: 36px; font-family:'Outfit'; font-size: 1rem;">
                    <?php foreach(tanzeem_get_available_years($pdo) as $y) echo "<option value='$y' ".($year==$y?'selected':'').">$y</option>"; ?>
                </select>
                <span class="fw-bold">سے:</span>
                <select name="start_month" class="form-select" style="min-width: 110px; flex: 1 1 110px; height: 36px; font-size: 1rem;">
                    <?php foreach($urdu_months as $num => $name) echo "<option value='$num' ".($start_month==$num?'selected':'').">$name</option>"; ?>
                </select>
                <span class="fw-bold">تک:</span>
                <select name="end_month" class="form-select" style="min-width: 110px; flex: 1 1 110px; height: 36px; font-size: 1rem;">
                    <?php foreach($urdu_months as $num => $name) echo "<option value='$num' ".($end_month==$num?'selected':'').">$name</option>"; ?>
                </select>
                <button type="submit" class="btn btn-dark px-3" style="height: 36px;">منتخب کریں</button>
            </form>
            <button type="button" onclick="this.blur(); tanzeemPrintCurrentPage();" class="btn btn-primary" style="height: 36px;"><i class="fas fa-print"></i> پرنٹ کریں</button>
            <?php if (!$blank): ?>
                <a href="year_report.php?blank=1&year=<?php echo $year; ?>&start_month=<?php echo $start_month; ?>&end_month=<?php echo $end_month; ?>" class="btn btn-outline-dark" style="height: 36px;"><i class="fas fa-file-alt"></i> خالی سالانہ شیٹ (Print Blank Sheet)</a>
            <?php else: ?>
                <a href="year_report.php?year=<?php echo $year; ?>&start_month=<?php echo $start_month; ?>&end_month=<?php echo $end_month; ?>" class="btn btn-outline-primary" style="height: 36px;"><i class="fas fa-chart-line"></i> اعداد و شمار کے ساتھ رپورٹ (View Filled Report)</a>
            <?php endif; ?>
        </div>
        <div class="form-check form-switch ms-3">
             <input class="form-check-input" type="checkbox" id="show_fs" checked onchange="toggleFS()">
             <label class="form-check-label fw-bold" for="show_fs">فنانس سیکرٹری دستخط (Show Finance Sec)</label>
        </div>
    </div>

    <div class="page-1-container">
        <div class="print-only">
            <?php get_org_header($range_title); ?>
        </div>

        <!-- Explanatory Guide Box -->
        <div class="alert alert-info border-primary mb-4 py-3 px-3 shadow-sm no-print" style="font-size: 1.05rem; background-color: #f0f8ff; line-height: 1.6;">
            <div class="fw-bold mb-2 text-primary fs-5"><i class="fas fa-info-circle me-1"></i> وضاحتی نکات (Financial Calculation Rules):</div>
            <ul class="mb-0 ps-3 text-dark">
                <li><strong>سابقہ بقایا (Starting Balance):</strong> پچھلے مہینے کا آخری بچا ہوا بقایا جات جو موجودہ مہینے کا ابتدائی بیلنس بنتا ہے۔</li>
                <li><strong>خالص آمدن (Fresh Income):</strong> صرف موجودہ مہینے میں اینٹریز کے ذریعے جمع ہونے والی تمام نئی خالص آمدن (سابقہ بقایا کے بغیر)۔</li>
                <li><strong>کل آمدنی مع بقایا (Total Income):</strong> سابقہ بقایا + نئی خالص آمدن (Starting Balance + Fresh Income)۔</li>
                <li><strong>اخراجات (Expenses):</strong> اس مہینے میں کیے گئے کل اخراجات۔</li>
                <li><strong>ماہانہ میزان (Monthly Net / Net Capital):</strong> کل آمدنی مع بقایا میں سے اخراجات تفریق کرنے کے بعد بچنے والی فائنل رقم (Total Income - Expenses)۔</li>
                <li><strong>میزانِ مدت کا سابقہ بقایا (Starting Balance Rule):</strong> میزانِ مدت سطر میں تمام مہینوں کے سابقہ بقایا جات کا مجموعی جمع (Sum) کرنے کے بجائے صرف اس مدت کے پہلے دن کا اصلی ابتدائی بیلنس (<?php echo render_val($initial_range_start, $blank); ?>) ظاہر کیا جاتا ہے تاکہ ایک ہی رقم بار بار ڈبل کاؤنٹ (Double Count) نہ ہو۔</li>
                <li><strong>میزانِ مدت کی کُل صورتحال (Range Totals Summary):</strong> اس منتخب مدت کی کُل نئی خالص آمدن (<?php echo render_val($grand_total_inc, $blank); ?>) اور کُل اخراجات (<?php echo render_val($grand_total_exp, $blank); ?>) کے بعد کی کُل نئی خالص بچت <strong><?php echo render_val($grand_total_inc - $grand_total_exp, $blank); ?></strong> ہے، جب کہ ابتدائی سابقہ بقایا (<?php echo render_val($initial_range_start, $blank); ?>) ملا کر تنظیم کا کل فائنل بقایا <strong><?php echo render_val($range_end_net, $blank); ?></strong> ہے۔</li>
            </ul>
        </div>

        <h5 class="mb-3 pb-2 fw-bold text-dark fs-4">ماہانہ مالیاتی رپورٹ - خلاصہ (Monthly Financial Summary)</h5>
        <div class="table-responsive mb-4">
            <table class="table table-bordered text-center align-middle">
                <thead class="bg-light fw-bold">
                    <tr>
                        <th style="width: 15%;">ماہ<br><small class="fw-normal text-muted">(Month)</small></th>
                        <th style="width: 17%;">سابقہ بقایا<br><small class="fw-normal text-muted">(Starting Balance)</small></th>
                        <th style="width: 17%;">خالص آمدن<br><small class="fw-normal text-muted">(Fresh Income)</small></th>
                        <th style="width: 17%;">کل آمدنی مع بقایا<br><small class="fw-normal text-muted">(Total Income)</small></th>
                        <th style="width: 17%;">اخراجات<br><small class="fw-normal text-muted">(Total Expenses)</small></th>
                        <th style="width: 17%;">ماہانہ میزان<br><small class="fw-normal text-muted">(Monthly Net)</small></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($monthly_data as $m): ?>
                    <tr>
                        <td class="fw-bold"><?php echo $m['name']; ?></td>
                        <td class="text-secondary fw-semibold" style="font-family:'Outfit';"><?php echo render_val($m['start'], $blank); ?></td>
                        <td class="fw-semibold" style="font-family:'Outfit';"><?php echo render_val($m['fresh_inc'], $blank); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit';"><?php echo render_val($m['inc'], $blank); ?></td>
                        <td class="text-danger fw-semibold" style="font-family:'Outfit';"><?php echo render_val($m['exp'], $blank); ?></td>
                        <td class="fw-bold <?php echo $m['net']>=0 ? 'text-success':'text-danger'; ?>" style="font-family:'Outfit';">
                            <?php echo render_val($m['net'], $blank); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="fw-bold" style="font-size: 1.2em; border-top: 2.5px solid #000 !important; background-color: #e9ecef !important;">
                    <?php $initial_range_start = $monthly_data[0]['start'] ?? 0.0; ?>
                    <tr class="fw-bold" style="background-color: #e9ecef !important;">
                        <td class="fw-bold" style="background-color: #e9ecef !important;">میزانِ مدت (Range Totals)</td>
                        <td class="text-secondary fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo render_val($initial_range_start, $blank); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo render_val($grand_total_inc, $blank); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo render_val($initial_range_start + $grand_total_inc, $blank); ?></td>
                        <td class="text-danger fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo render_val($grand_total_exp, $blank); ?></td>
                        <td class="fw-bold <?php echo $range_end_net >= 0 ? 'text-success' : 'text-danger'; ?>" style="font-family:'Outfit'; background-color: #e9ecef !important;">
                            <?php echo render_val($range_end_net, $blank); ?>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Highlighted Summary Balance Boxes (4-column row) -->
        <?php $fresh_savings = $grand_total_inc - $grand_total_exp; ?>
        <div class="row g-3 mb-4">
            <div class="col-3">
                <div class="border border-2 border-success rounded p-3 text-center h-100 summary-box-item" style="background-color: #e8f5e9;">
                    <span class="text-success fw-bold d-block summary-box-title" style="font-size: 0.95rem;">کل خالص آمدن (Fresh Income)</span>
                    <span class="fs-4 fw-black text-success d-block mt-1 summary-box-val" style="font-family:'Outfit';"><?php echo render_val($grand_total_inc, $blank, true); ?></span>
                </div>
            </div>
            <div class="col-3">
                <div class="border border-2 border-danger rounded p-3 text-center h-100 summary-box-item" style="background-color: #ffebee;">
                    <span class="text-danger fw-bold d-block summary-box-title" style="font-size: 0.95rem;">کل اخراجات (Expenses)</span>
                    <span class="fs-4 fw-black text-danger d-block mt-1 summary-box-val" style="font-family:'Outfit';"><?php echo render_val($grand_total_exp, $blank, true); ?></span>
                </div>
            </div>
            <div class="col-3">
                <div class="border border-2 border-success rounded p-3 text-center h-100 summary-box-item" style="background-color: #d4edda;">
                    <span class="text-success fw-bold d-block summary-box-title" style="font-size: 0.95rem;">خالص بچت اس مدت (Fresh Net Savings)</span>
                    <span class="fs-4 fw-black <?php echo $fresh_savings >= 0 ? 'text-success' : 'text-danger'; ?> d-block mt-1 summary-box-val" style="font-family:'Outfit';"><?php echo render_val($fresh_savings, $blank, true); ?></span>
                </div>
            </div>
            <div class="col-3">
                <div class="border border-2 border-primary rounded p-3 text-center h-100 summary-box-item" style="background-color: #f0f7ff;">
                    <span class="text-primary fw-bold d-block summary-box-title" style="font-size: 0.95rem;">کل فائنل بقایا مع سابقہ (Net Capital)</span>
                    <span class="fs-4 fw-black text-primary d-block mt-1 summary-box-val" style="font-family:'Outfit';"><?php echo render_val($range_end_net, $blank, true); ?></span>
                </div>
            </div>
        </div>

        <div class="monthly-breakdown-block summary-section mt-3">
            <!-- Monthly Funds Total Income Breakdown Table (Including Carry Over) -->
            <h5 class="mb-3 pb-2 fw-bold text-primary fs-4">فنڈز کا ماہانہ کل آمدن بریک ڈاؤن مع سابقہ بقایا جات (Monthly Funds Total Income Breakdown - Including Carry Over)</h5>
            <div class="table-responsive">
                <table class="table table-bordered border-dark mb-3 text-center align-middle">
                    <thead class="bg-light fw-bold">
                        <tr>
                            <th style="width: 14%;">ماہ<br><small class="fw-normal text-muted">(Month)</small></th>
                            <th style="width: 14%;">کیش فنڈ<br><small class="fw-normal text-muted">(Cash Fund)</small></th>
                            <th style="width: 14%;">درگاہ فنڈ<br><small class="fw-normal text-muted">(Dargah Fund)</small></th>
                            <th style="width: 15%;">قبرستان فنڈ<br><small class="fw-normal text-muted">(Qabristan Fund)</small></th>
                            <th style="width: 14%;">مسجد فنڈ<br><small class="fw-normal text-muted">(Masjid Fund)</small></th>
                            <th style="width: 14%;">عرس فنڈ<br><small class="fw-normal text-muted">(Urs Fund)</small></th>
                            <th style="width: 15%;">کل آمدن مع بقایا<br><small class="fw-normal text-muted">(Total)</small></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $start_manual = $all_months_manual[$start_month] ?? [];
                        $start_fresh  = $all_months_fresh[$start_month] ?? [];
                        
                        // Initial Starting Carry Over for each fund at the start of selected range
                        $start_carry = [
                            'cash'      => max(0.0, (float)($start_manual['cash'] ?? 0) - (float)($start_fresh['cash'] ?? 0)),
                            'dargah'    => max(0.0, (float)($start_manual['dargah'] ?? 0) - (float)($start_fresh['dargah'] ?? 0)),
                            'qabristan' => max(0.0, (float)($start_manual['qabristan'] ?? 0) - (float)($start_fresh['qabristan'] ?? 0)),
                            'masjid'    => max(0.0, (float)($start_manual['masjid'] ?? 0) - (float)($start_fresh['masjid'] ?? 0)),
                            'urs'       => max(0.0, (float)($start_manual['urs'] ?? 0) - (float)($start_fresh['urs'] ?? 0)),
                        ];

                        $range_fresh_sum = ['cash'=>0.0, 'dargah'=>0.0, 'qabristan'=>0.0, 'masjid'=>0.0, 'urs'=>0.0];

                        for ($__m = $start_month; $__m <= $end_month; $__m++):
                            $__manual = $all_months_manual[$__m] ?? [];
                            $__fresh  = $all_months_fresh[$__m] ?? [];

                            $c_tot  = (float)($__manual['cash'] ?? 0.0);
                            $d_tot  = (float)($__manual['dargah'] ?? 0.0);
                            $q_tot  = (float)($__manual['qabristan'] ?? 0.0);
                            $ma_tot = (float)($__manual['masjid'] ?? 0.0);
                            $u_tot  = (float)($__manual['urs'] ?? 0.0);

                            $range_fresh_sum['cash']      += (float)($__fresh['cash'] ?? 0.0);
                            $range_fresh_sum['dargah']    += (float)($__fresh['dargah'] ?? 0.0);
                            $range_fresh_sum['qabristan'] += (float)($__fresh['qabristan'] ?? 0.0);
                            $range_fresh_sum['masjid']    += (float)($__fresh['masjid'] ?? 0.0);
                            $range_fresh_sum['urs']       += (float)($__fresh['urs'] ?? 0.0);
                        ?>
                        <tr>
                            <td class="fw-bold bg-light"><?php echo $urdu_months[$__m] ?? "Month $__m"; ?></td>
                            <td style="font-family:'Outfit';" class="fw-bold"><?php echo render_val($c_tot, $blank); ?></td>
                            <td style="font-family:'Outfit';"><?php echo render_val($d_tot, $blank); ?></td>
                            <td style="font-family:'Outfit';"><?php echo render_val($q_tot, $blank); ?></td>
                            <td style="font-family:'Outfit';"><?php echo render_val($ma_tot, $blank); ?></td>
                            <td style="font-family:'Outfit';"><?php echo render_val($u_tot, $blank); ?></td>
                            <td class="fw-bold" style="font-family:'Outfit'; background-color: #e8f4fd !important;"><?php echo render_val($c_tot, $blank); ?></td>
                        </tr>
                        <?php endfor; 
                        $tot_tot_cash      = $start_carry['cash'] + $range_fresh_sum['cash'];
                        $tot_tot_dargah    = $start_carry['dargah'] + $range_fresh_sum['dargah'];
                        $tot_tot_qabristan = $start_carry['qabristan'] + $range_fresh_sum['qabristan'];
                        $tot_tot_masjid    = $start_carry['masjid'] + $range_fresh_sum['masjid'];
                        $tot_tot_urs       = $start_carry['urs'] + $range_fresh_sum['urs'];
                        $tot_tot_grand     = $tot_tot_cash;
                        ?>
                        <!-- Total Row -->
                        <tr class="fw-bold" style="border-top: 2.5px solid #000 !important; font-size: 1.2em; background-color: #e9ecef !important; color: #000 !important;">
                            <td class="fw-bold" style="background-color: #e9ecef !important; color: #000 !important;">مجموعی صورتحال (Total)</td>
                            <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_tot_cash, $blank); ?></td>
                            <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_tot_dargah, $blank); ?></td>
                            <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_tot_qabristan, $blank); ?></td>
                            <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_tot_masjid, $blank); ?></td>
                            <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_tot_urs, $blank); ?></td>
                            <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_tot_grand, $blank); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="range-totals-block summary-section mt-3">
            <!-- Range Totals Fund Status Table (All 5 Funds: Overall Net Capital Status) -->
            <h5 class="mb-2 pb-1 range-totals-heading fw-bold">فنڈز کی تفصیلی صورتحال - میزانِ مدت (Range Totals Fund Status)</h5>
            <div class="table-responsive mb-3">
            <table class="table table-bordered border-dark mb-0 text-center align-middle range-totals-table">
                <thead class="bg-light fw-bold">
                    <tr>
                        <th style="width: 28%;">فنڈ کی تفصیل<br><small class="fw-normal text-muted">(Fund Category)</small></th>
                        <th style="width: 18%;">خالص آمدن اس مدت<br><small class="fw-normal text-muted">(Fresh Income)</small></th>
                        <th style="width: 18%;">کل آمدن مع سابقہ<br><small class="fw-normal text-muted">(Total Income)</small></th>
                        <th style="width: 18%;">کل اخراجات<br><small class="fw-normal text-muted">(Total Expenses)</small></th>
                        <th style="width: 18%; background-color: #e3f2fd !important;">کل فائنل بقایا / میزان<br><small class="fw-normal text-muted">(Net Capital Balance)</small></th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $fund_names = [
                        'cash'      => 'کیش فنڈ / عام فنڈ (Cash Fund)',
                        'dargah'    => 'درگاہ فنڈ (Dargah Fund)',
                        'qabristan' => 'قبرستان فنڈ (Qabristan Fund)',
                        'masjid'    => 'مسجد فنڈ (Masjid Fund)',
                        'urs'       => 'عرس فنڈ (Urs Fund)'
                    ];

                    $fund_fresh_range = ['cash'=>0.0,'dargah'=>0.0,'qabristan'=>0.0,'masjid'=>0.0,'urs'=>0.0];
                    $fund_exp_range   = ['cash'=>0.0,'dargah'=>0.0,'qabristan'=>0.0,'masjid'=>0.0,'urs'=>0.0];

                    for ($__m = $start_month; $__m <= $end_month; $__m++) {
                        $__fresh = $all_months_fresh[$__m] ?? [];
                        $__exp   = $all_months_exp[$__m] ?? [];

                        foreach (['cash','dargah','qabristan','masjid','urs'] as $__f) {
                            $fund_fresh_range[$__f] += (float)($__fresh[$__f] ?? 0.0);
                            $fund_exp_range[$__f]   += (float)($__exp[$__f] ?? 0.0);
                        }
                    }

                    $start_manual = $all_months_manual[$start_month] ?? [];
                    $start_fresh  = $all_months_fresh[$start_month] ?? [];

                    $tot_fresh_sum = 0.0; $tot_tot_inc = 0.0; $tot_exp = 0.0; $tot_final_net = 0.0;

                    foreach (['cash','dargah','qabristan','masjid','urs'] as $f):
                        $f_fresh       = $fund_fresh_range[$f];
                        $f_start_carry = max(0.0, (float)($start_manual[$f] ?? 0) - (float)($start_fresh[$f] ?? 0));
                        $f_tot_inc     = $f_start_carry + $f_fresh;
                        $f_exp         = $fund_exp_range[$f];
                        $f_final_net   = $f_tot_inc - $f_exp;

                        if ($f === 'cash') {
                            $tot_fresh_sum = $f_fresh;
                            $tot_tot_inc   = $f_tot_inc;
                            $tot_exp       = $f_exp;
                            $tot_final_net = $f_final_net;
                        }
                    ?>
                    <tr class="fw-bold">
                        <td class="text-start ps-3" style="background-color: #f8f9fa !important;"><?php echo $fund_names[$f]; ?></td>
                        <td style="font-family:'Outfit';"><?php echo render_val($f_fresh, $blank); ?></td>
                        <td style="font-family:'Outfit';" class="text-primary"><?php echo render_val($f_tot_inc, $blank); ?></td>
                        <td class="text-danger" style="font-family:'Outfit';"><?php echo render_val($f_exp, $blank); ?></td>
                        <td class="fw-bold fs-5 <?php echo $f_final_net >= 0 ? 'text-primary' : 'text-danger'; ?>" style="font-family:'Outfit'; background-color: #e3f2fd !important;">
                            <?php echo render_val($f_final_net, $blank); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <!-- Total Row -->
                    <tr class="fw-bold" style="border-top: 2.5px solid #000 !important; font-size: 1.2em; background-color: #e9ecef !important; color: #000 !important;">
                        <td class="text-start ps-3 fw-bold" style="background-color: #e9ecef !important; color: #000 !important;">کُل مجموعی صورتحال (Total Overall Status)</td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo render_val($tot_fresh_sum, $blank); ?></td>
                        <td class="fw-bold text-primary" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo render_val($tot_tot_inc, $blank); ?></td>
                        <td class="fw-bold text-danger" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo render_val($tot_exp, $blank); ?></td>
                        <td class="fw-bold <?php echo $tot_final_net >= 0 ? 'text-primary' : 'text-danger'; ?>" style="font-family:'Outfit'; background-color: #cce5ff !important; font-size: 1.25em;"><?php echo render_val($tot_final_net, $blank); ?></td>
                    </tr>
                </tbody>
            </table>
            </div>
        </div>
    </div> <!-- End Page 1 Container -->

    <!-- Start Page 2 Container -->
    <div class="page-2-container">
        <div class="print-only text-center mb-2 page-2-header" style="border-bottom: 2px solid #000; padding-top: 8px; padding-bottom: 5px;">
            <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                <span style="font-size: 11pt; font-weight: bold; font-family: 'Jameel Noori Nastaleeq', serif; line-height: 1.4; padding-top: 4px;">تنظیم اولاد حضرت حاجی بہادرؒ، کوہاٹ</span>
                <span style="font-size: 10.5pt; font-weight: bold; border: 1.5px solid #000; padding: 2px 18px; border-radius: 4px; background: #f8f9fa; line-height: 1.3;"><?php echo $range_title; ?> — صفحہ 2</span>
                <span style="font-size: 10.5pt; font-weight: bold; font-family: 'Outfit'; line-height: 1.4; padding-top: 4px;">سال <?php echo $year; ?></span>
            </div>
        </div>

        <div class="fresh-income-breakdown-block">
            <h5 class="fw-bold text-success fs-4 mb-3">فنڈز کا ماہانہ خالص آمدن بریک ڈاؤن اس ماہ (Monthly Funds Fresh Income Breakdown - Current Month Only)</h5>
            <div class="table-responsive mb-4">
            <table class="table table-bordered border-dark mb-0 text-center align-middle">
                <thead class="bg-light fw-bold">
                    <tr>
                        <th style="width: 14%;">ماہ<br><small class="fw-normal text-muted">(Month)</small></th>
                        <th style="width: 14%;">کیش فنڈ<br><small class="fw-normal text-muted">(Cash Fund)</small></th>
                        <th style="width: 14%;">درگاہ فنڈ<br><small class="fw-normal text-muted">(Dargah Fund)</small></th>
                        <th style="width: 15%;">قبرستان فنڈ<br><small class="fw-normal text-muted">(Qabristan Fund)</small></th>
                        <th style="width: 14%;">مسجد فنڈ<br><small class="fw-normal text-muted">(Masjid Fund)</small></th>
                        <th style="width: 14%;">عرس فنڈ<br><small class="fw-normal text-muted">(Urs Fund)</small></th>
                        <th style="width: 15%;">کل خالص آمدن<br><small class="fw-normal text-muted">(Total)</small></th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $tot_cash = 0; $tot_dargah = 0; $tot_qabristan = 0; $tot_masjid = 0; $tot_urs = 0; $tot_grand = 0;
                    for ($__m = $start_month; $__m <= $end_month; $__m++):
                        $__fresh = $all_months_fresh[$__m] ?? [];
                        $c  = (float)($__fresh['cash'] ?? 0.0);
                        $d  = (float)($__fresh['dargah'] ?? 0.0);
                        $q  = (float)($__fresh['qabristan'] ?? 0.0);
                        $ma = (float)($__fresh['masjid'] ?? 0.0);
                        $u  = (float)($__fresh['urs'] ?? 0.0);
                        $m_tot = $c + $d + $q + $ma + $u;

                        $tot_cash += $c;
                        $tot_dargah += $d;
                        $tot_qabristan += $q;
                        $tot_masjid += $ma;
                        $tot_urs += $u;
                        $tot_grand += $m_tot;
                    ?>
                    <tr>
                        <td class="fw-bold bg-light"><?php echo $urdu_months[$__m] ?? "Month $__m"; ?></td>
                        <td style="font-family:'Outfit';"><?php echo render_val($c, $blank); ?></td>
                        <td style="font-family:'Outfit';"><?php echo render_val($d, $blank); ?></td>
                        <td style="font-family:'Outfit';"><?php echo render_val($q, $blank); ?></td>
                        <td style="font-family:'Outfit';"><?php echo render_val($ma, $blank); ?></td>
                        <td style="font-family:'Outfit';"><?php echo render_val($u, $blank); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e8f4fd !important;"><?php echo render_val($m_tot, $blank); ?></td>
                    </tr>
                    <?php endfor; ?>
                    <!-- Total Row -->
                    <tr class="fw-bold" style="border-top: 2.5px solid #000 !important; font-size: 1.2em; background-color: #e9ecef !important; color: #000 !important;">
                        <td class="fw-bold" style="background-color: #e9ecef !important; color: #000 !important;">کل مجموعہ (Total)</td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_cash, $blank); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_dargah, $blank); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_qabristan, $blank); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_masjid, $blank); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_urs, $blank); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($tot_grand, $blank); ?></td>
                    </tr>
                </tbody>
            </table>
            </div>
        </div>

        <!-- Collections Breakdown Table -->
        <div class="collections-breakdown-block mb-3">
            <h5 class="mb-2 pb-1 fs-4 fw-bold">چندہ کی تفصیل (Collections Breakdown)</h5>
            <div class="table-responsive">
            <table class="table table-bordered border-dark mb-0">
                <thead class="bg-light">
                    <tr>
                        <th style="width: 50%;">کیٹیگری<br><small class="fw-normal text-muted">(Category)</small></th>
                        <th style="width: 50%;">رقم<br><small class="fw-normal text-muted">(Amount)</small></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>دربار معہ (Darbar)</td>
                        <td class="fw-bold" style="font-family:'Outfit';"><?php echo render_val($annual_cat_col['darbar'], $blank); ?></td>
                    </tr>
                    <tr>
                        <td>مسجد اندرون (Masjid Indoor)</td>
                        <td class="fw-bold" style="font-family:'Outfit';"><?php echo render_val($annual_cat_col['indoor'], $blank); ?></td>
                    </tr>
                    <tr>
                        <td>مسجد بیرون (Masjid Outdoor)</td>
                        <td class="fw-bold" style="font-family:'Outfit';"><?php echo render_val($annual_cat_col['outdoor'], $blank); ?></td>
                    </tr>
                    <tr class="fw-bold" style="border-top: 2.5px solid #000 !important; font-size: 1.2em; background-color: #e9ecef !important; color: #000 !important;">
                        <td class="fw-bold" style="background-color: #e9ecef !important; color: #000 !important;">کل چندہ (Total)</td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo render_val($annual_cat_col['darbar'] + $annual_cat_col['indoor'] + $annual_cat_col['outdoor'], $blank); ?></td>
                    </tr>
                </tbody>
            </table>
            </div>
        <!-- Net Performance - Centered Below -->
        <div class="text-center py-2 net-performance-box my-2">
            <h5 class="mb-1 fw-bold fs-5">کل نیٹ بچت / خسارہ (Net Performance)</h5>
            <div class="mb-0 fw-black display-6" style="font-family:'Outfit';"><?php echo render_val($range_end_net, $blank); ?></div>
            <small class="text-muted">(Net Range Performance - Remaining Balance)</small>
        </div>

        <!-- SIGNATURES -->
        <div class="print-only signature-block">
            <div style="display: flex !important; justify-content: space-between !important; width: 100% !important; align-items: flex-end !important;">
                <div class="fs-sig" style="width: 250px; text-align: center; border-top: 2px solid #000; padding-top: 8px; font-weight: bold; margin-left: 20px; font-size: 10pt;">
                    فنانس سیکرٹری (Finance Secretary)<br>
                    Syed Afiat Hussain Shah
                </div>
                <div style="width: 250px; text-align: center; border-top: 2px solid #000; padding-top: 8px; font-weight: bold; margin-right: 20px; font-size: 10pt;">
                    صدر تنظیم (President)<br>
                    Col Kamil Shah ( R )
                </div>
            </div>
        </div>

        <!-- Prepared By Footer -->
        <div class="print-only text-center mt-3" style="border-top: 1px solid #ccc; padding-top: 4px; font-size: 8pt; color: #000;">
            <p class="mb-0 fw-bold">Prepared by: Tanzeem Aulad Hazrat Haji Bahadur</p>
        </div>
    </div> <!-- End Page 2 Container -->

</div>

<style>
/* ── Screen Sizing Improvements (Large & Clear) ── */
.year-report-card {
    font-size: 1.05rem;
}
.year-report-card .table {
    font-size: 1.08rem;
}
.year-report-card .table th, 
.year-report-card .table td {
    padding: 10px 12px;
    vertical-align: middle;
}
.year-report-card .table thead th {
    font-size: 1.15rem;
    font-weight: 700;
    background-color: #f1f3f5 !important;
}
.year-report-card .table tfoot tr td,
.year-report-card .table tr.fw-bold td {
    font-size: 1.22rem;
    font-weight: 700;
}
.year-report-card h5 {
    font-size: 1.35rem;
    font-weight: 700;
}

@media print {
    /* ── Precise 2-Page A4 Portrait Setup with Stapling / Binding Gutter Margin ── */
    @page {
        size: A4 portrait;
        margin: 8mm 15mm 6mm 10mm !important; /* Top: 8mm (Protects Nastaleeq dots & diacritics), Right: 15mm (Stapler), Bottom: 6mm, Left: 10mm */
    }

    /* ── Reset & General Typography ── */
    html, body {
        margin: 0 !important; 
        padding: 0 !important;
        width: 100% !important; 
        max-width: 100% !important;
        background: #fff !important;
        font-size: 9pt !important;
        line-height: 1.12 !important;
        overflow: visible !important;
        color: #000 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .main-wrapper, .content-wrapper, .content,
    .container, .container-fluid {
        margin: 0 !important; 
        padding: 0 !important;
        width: 100% !important; 
        max-width: 100% !important;
        display: block !important;
        overflow: visible !important;
    }
    .card, .year-report-card {
        border: none !important; 
        box-shadow: none !important;
        padding: 0 !important; 
        margin: 0 !important;
        width: 100% !important; 
        overflow: visible !important;
        background-color: #fff !important;
    }

    /* ── Hide screen-only elements ── */
    .no-print, .no-print-sm { display: none !important; }

    /* ── Page 1 & Page 2 Explicit Hard Breaks ── */
    .page-1-container {
        page-break-after: always !important;
        break-after: page !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        margin: 0 !important;
        padding: 0 !important;
        display: block !important;
        overflow: visible !important;
    }

    .page-2-container {
        page-break-before: always !important;
        break-before: page !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        margin: 0 !important;
        padding: 0 !important;
        display: block !important;
        overflow: visible !important;
    }

    .page-2-header {
        page-break-before: always !important;
        break-before: page !important;
        page-break-after: avoid !important;
        break-after: avoid !important;
        margin-top: 0 !important;
        padding-top: 8px !important;
        padding-bottom: 5px !important;
        overflow: visible !important;
    }
    .page-2-header span {
        line-height: 1.4 !important;
        display: inline-block !important;
        padding-top: 3px !important;
    }

    /* ── Org Header (Crisp & Fully Visible Nastaleeq) ── */
    .report-header {
        padding: 4px 0 3px !important;
        margin-bottom: 2px !important;
        border-bottom: 2px solid #000 !important;
        overflow: visible !important;
        position: relative !important;
    }
    .header-logo {
        width: 38px !important;
        height: 38px !important;
        top: 2px !important;
        right: 0 !important;
    }
    .report-header h1 {
        font-size: 15pt !important;
        font-weight: 900 !important;
        margin: 0 !important;
        padding-top: 5px !important;
        line-height: 1.35 !important;
        font-family: 'Jameel Noori Nastaleeq', serif !important;
        overflow: visible !important;
    }
    .report-header h3 {
        font-size: 10pt !important;
        padding: 1px 16px !important;
        margin: 2px 0 1px !important;
        border: 1.5px solid #000 !important;
        display: inline-block !important;
    }
    .header-subtitle-dynamic {
        font-size: 7.5pt !important;
        margin-top: 0 !important;
        padding-top: 0 !important;
    }

    /* ── Headings ── */
    h5, .range-totals-heading { 
        font-size: 9.5pt !important; 
        font-weight: 900 !important; 
        color: #000 !important; 
        margin-top: 2px !important;
        margin-bottom: 1px !important; 
        page-break-after: avoid !important; 
        break-after: avoid !important;
    }

    /* ── Crisp Dark Table Borders & Compact Cells ── */
    .table-bordered, .table-bordered th, .table-bordered td {
        border: 1px solid #000 !important;
        border-color: #000 !important;
    }

    .table {
        table-layout: fixed !important;
        width: 100% !important;
        margin-bottom: 2px !important;
        border-collapse: collapse !important;
    }

    .table td, .table th,
    .table-sm td, .table-sm th {
        padding: 1.5px 3px !important;
        font-size: 8.5pt !important;
        line-height: 1.1 !important;
        word-break: break-word !important;
        white-space: normal !important;
        overflow-wrap: break-word !important;
        vertical-align: middle !important;
    }

    /* Bold & Header / Footer background shading */
    .fw-bold, strong, b, th, tfoot td, tr.fw-bold td {
        font-weight: 900 !important;
        color: #000 !important;
    }
    .table thead th {
        font-size: 8.5pt !important;
        font-weight: 900 !important;
        padding: 2px 2.5px !important;
        border-bottom: 1.5px solid #000 !important;
        background-color: #f0f2f5 !important;
    }
    .table thead th small {
        font-size: 6.8pt !important;
        display: block !important;
        font-weight: normal !important;
        line-height: 1 !important;
        color: #333 !important;
    }
    tfoot td, tr.fw-bold td, tr[style*="background-color: #e9ecef"] td { 
        font-size: 9pt !important; 
        font-weight: 900 !important;
        padding: 2px 3px !important;
        background-color: #e2e8f0 !important;
        color: #000 !important;
        border-top: 1.5px solid #000 !important;
    }

    /* Subtle row highlighting */
    tr[style*="background-color: #e8f4fd"] td,
    tr[style*="background-color: #f8f9fa"] td,
    td[style*="background-color: #d4edda"] {
        background-color: #f4f6f8 !important;
    }

    /* ── Summary 4 Balance Boxes (Page 1) ── */
    .row.g-3.mb-4 {
        margin: 1px 0 !important;
        display: flex !important;
        flex-wrap: nowrap !important;
    }
    .col-3 {
        width: 25% !important;
        flex: 0 0 25% !important;
        max-width: 25% !important;
        padding: 0 2px !important;
    }
    .summary-box-item {
        padding: 2px 3px !important;
        border: 1px solid #000 !important;
        border-radius: 3px !important;
        background-color: #f8fafc !important;
    }
    .summary-box-title {
        font-size: 7.2pt !important;
        font-weight: 700 !important;
        line-height: 1 !important;
    }
    .summary-box-val {
        font-size: 9.8pt !important;
        font-weight: 900 !important;
        margin-top: 1px !important;
    }

    /* ── Net Performance Banner (Page 2) ── */
    .net-performance-box {
        padding: 3px 6px !important;
        margin: 6px 0 !important;
        border: 1px solid #000 !important;
        border-radius: 4px !important;
        background-color: #f1f5f9 !important;
    }
    .net-performance-box h5 {
        font-size: 9.5pt !important;
        margin: 0 !important;
    }
    .net-performance-box div {
        font-size: 12.5pt !important;
        font-weight: 900 !important;
    }
    .net-performance-box small {
        font-size: 7.2pt !important;
    }

    /* ── Page 1 Block Spacing (Compact so Page 1 stays on 1 sheet) ── */
    .range-totals-block,
    .range-totals-table {
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        margin-top: 2px !important;
        margin-bottom: 2px !important;
    }

    /* ── Page 2 Blocks & Heading Spacing (Move Page 2 Heading Down) ── */
    .fresh-income-breakdown-block {
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        margin-top: 25px !important;   /* صفحہ 2 کے پہلے بلاک اور ہیڈنگ کا اوپر سے فاصلہ */
        margin-bottom: 12px !important;
    }

    .fresh-income-breakdown-block h5 {
        margin-top: 15px !important;
        margin-bottom: 8px !important;
    }

    .collections-breakdown-block {
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        margin-top: 15px !important;   /* چندہ ٹیبل کا اوپر سے فاصلہ */
        margin-bottom: 10px !important;
    }

    /* ── Signatures ── */
    .signature-block {
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        margin-top: 60px !important;   /* دستخط کی جگہ */
        margin-bottom: 5px !important;
    }
    .signature-block div {
        font-size: 9pt !important;
    }

    /* ── Footer ── */
    .print-only.text-center.mt-3 {
        margin-top: 10px !important;
        padding-top: 2px !important;
        font-size: 7.5pt !important;
    }

    .table-responsive {
        overflow: visible !important;
        width: 100% !important;
        display: block !important;
        margin-bottom: 1px !important;
    }
}
</style>

<script>
function toggleFS() {
    const isChecked = document.getElementById('show_fs').checked;
    document.querySelectorAll('.fs-sig').forEach(el => {
        el.style.visibility = isChecked ? 'visible' : 'hidden'; 
    });
}
</script>

<?php include 'footer.php'; ?>
