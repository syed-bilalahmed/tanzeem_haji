<?php
include 'config.php';
include_once 'finance_helper.php';
// Use Frontend Header
include 'frontend_header.php';

// Use GET for simple year filtering matching year_report.php URL structure
$year = tanzeem_normalize_year($_GET['year'] ?? null);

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

// DATA PREPARATION (Matching backend year_report.php logic)
$year_summary = tanzeem_year_financial_summary($pdo, $year);

$all_months_manual = [];
$all_months_exp    = [];
$all_months_fresh  = [];

for ($__m = 1; $__m <= 12; $__m++) {
    $__ms = str_pad($__m, 2, '0', STR_PAD_LEFT);
    $all_months_manual[$__m] = tanzeem_month_ledger_summary($pdo, 'income', $__ms, $year, false);
    $all_months_exp[$__m]    = tanzeem_month_ledger_summary($pdo, 'expense', $__ms, $year, false);
    $__fresh_summary         = tanzeem_month_ledger_summary($pdo, 'income', $__ms, $year, true);
    $all_months_fresh[$__m]  = $__fresh_summary ?: tanzeem_empty_fund_summary();
}

$monthly_data = [];
$grand_total_start = 0.0;
$grand_total_inc = 0.0;
$grand_total_exp = 0.0;
$grand_total_col = 0.0;

$annual_funds_inc = tanzeem_empty_fund_summary();
$annual_funds_exp = tanzeem_empty_fund_summary();
$annual_cat_col = ['darbar' => 0.0, 'indoor' => 0.0, 'outdoor' => 0.0, 'total' => 0.0];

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
        
        // Sum collections breakdown
        foreach ($annual_cat_col as $key => $val) {
            $annual_cat_col[$key] += $summary['collection_breakdown'][$key];
        }
    }
}

$initial_range_start = $monthly_data[0]['start'] ?? 0.0;
$range_end_net = !empty($monthly_data) ? $monthly_data[count($monthly_data) - 1]['net'] : 0.0;
$fresh_savings = $grand_total_inc - $grand_total_exp;

$is_custom_range = ($start_month != 1 || $end_month != 12);
$range_title = $is_custom_range 
    ? "گوشوارہ رپورٹ (" . $urdu_months[$start_month] . " تا " . $urdu_months[$end_month] . " " . $year . ")" 
    : "سالانہ گوشوارہ رپورٹ (سال " . $year . ")";
?>

<style>
@media print {
    .navbar, header, footer, #btn-back-to-top, .no-print, .sidebar, form {
        display: none !important;
    }
    @page {
        size: A4 portrait;
        margin: 10mm 12mm;
    }
    body, .container, .container-fluid {
        background: #fff !important;
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
    }
    .table-responsive {
        overflow: visible !important;
    }
    .card {
        box-shadow: none !important;
        border: 1px solid #ccc !important;
    }
}
</style>

<div class="container py-5" dir="<?php echo $dir; ?>">
    <!-- Top Bar with Header & Filter Form -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-center mb-4 gap-3 no-print">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="index.php" class="btn btn-sm btn-outline-secondary px-3 fw-bold"><i class="fas fa-arrow-right me-1"></i> واپس (Back)</a>
            <div>
                <h3 class="mb-1 fw-bold text-success"><i class="fas fa-file-invoice-dollar me-2"></i><?php echo $range_title; ?></h3>
                <span class="text-muted small">تنظیم اولاد حضرت حاجی بہادر - مالیاتی سالانہ و ماہانہ گوشوارہ</span>
            </div>
        </div>
        
        <!-- Filter Controls -->
        <div class="d-flex flex-wrap align-items-center gap-2">
            <form class="d-flex flex-wrap align-items-center gap-2 mb-0 bg-white p-2 rounded border shadow-sm">
                <select name="year" class="form-select form-select-sm" style="width: 95px; height: 34px; font-family:'Outfit'; font-weight: 600;">
                    <?php foreach(tanzeem_get_available_years($pdo) as $y) echo "<option value='$y' ".($year==$y?'selected':'').">$y</option>"; ?>
                </select>
                <span class="small fw-bold">سے:</span>
                <select name="start_month" class="form-select form-select-sm" style="width: 105px; height: 34px;">
                    <?php foreach($urdu_months as $num => $name) echo "<option value='$num' ".($start_month==$num?'selected':'').">$name</option>"; ?>
                </select>
                <span class="small fw-bold">تک:</span>
                <select name="end_month" class="form-select form-select-sm" style="width: 105px; height: 34px;">
                    <?php foreach($urdu_months as $num => $name) echo "<option value='$num' ".($end_month==$num?'selected':'').">$name</option>"; ?>
                </select>
                <button type="submit" class="btn btn-sm btn-success text-white px-3 fw-bold" style="height: 34px;">منتخب کریں</button>
            </form>
            <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-dark px-3 fw-bold" style="height: 34px;"><i class="fas fa-print me-1"></i> پرنٹ (Print)</button>
        </div>
    </div>

    <!-- Explanatory Guide Box -->
    <div class="alert alert-info border-primary mb-4 py-3 px-3 shadow-sm rounded-3 no-print" style="font-size: 0.95rem; background-color: #f0f8ff; line-height: 1.6;">
        <div class="fw-bold mb-2 text-primary fs-6"><i class="fas fa-info-circle me-1"></i> وضاحتی نکات (Financial Calculation Rules):</div>
        <ul class="mb-0 ps-3 text-dark">
            <li><strong>سابقہ بقایا (Starting Balance):</strong> پچھلے مہینے کا آخری بچا ہوا بقایا جات جو موجودہ مہینے کا ابتدائی بیلنس بنتا ہے۔</li>
            <li><strong>خالص آمدن (Fresh Income):</strong> صرف موجودہ مہینے میں اینٹریز کے ذریعے جمع ہونے والی تمام نئی خالص آمدن (سابقہ بقایا کے بغیر)۔</li>
            <li><strong>کل آمدنی مع بقایا (Total Income):</strong> سابقہ بقایا + نئی خالص آمدن (Starting Balance + Fresh Income)۔</li>
            <li><strong>اخراجات (Expenses):</strong> اس مہینے میں کیے گئے کل اخراجات۔</li>
            <li><strong>ماہانہ میزان (Monthly Net):</strong> کل آمدنی مع بقایا میں سے اخراجات تفریق کرنے کے بعد بچنے والی فائنل رقم (Total Income - Expenses)۔</li>
            <li><strong>میزانِ مدت کا سابقہ بقایا (Starting Balance Rule):</strong> میزانِ مدت سطر میں تمام مہینوں کے سابقہ بقایا جات کا مجموعی جمع (Sum) کرنے کے بجائے صرف اس مدت کے پہلے دن کا اصلی ابتدائی بیلنس (<strong>Rs. <?php echo number_format($initial_range_start); ?></strong>) ظاہر کیا جاتا ہے تاکہ ایک ہی رقم بار بار ڈبل کاؤنٹ (Double Count) نہ ہو۔</li>
            <li><strong>میزانِ مدت کی کُل صورتحال (Range Totals Summary):</strong> اس منتخب مدت کی کُل نئی خالص آمدن (<strong>Rs. <?php echo number_format($grand_total_inc); ?></strong>) اور کُل اخراجات (<strong>Rs. <?php echo number_format($grand_total_exp); ?></strong>) کے بعد کی کُل نئی خالص بچت <strong>Rs. <?php echo number_format($grand_total_inc - $grand_total_exp); ?></strong> ہے، جب کہ ابتدائی سابقہ بقایا (<strong>Rs. <?php echo number_format($initial_range_start); ?></strong>) ملا کر تنظیم کا کل فائنل بقایا <strong>Rs. <?php echo number_format($range_end_net); ?></strong> ہے۔</li>
        </ul>
    </div>

    <!-- Monthly Financial Summary Table (6 Columns) -->
    <h5 class="mb-3 pb-2 fw-bold text-dark fs-4 border-bottom"><i class="fas fa-table text-success me-2"></i>ماہانہ مالیاتی رپورٹ - خلاصہ (Monthly Financial Summary)</h5>
    <div class="table-responsive mb-4 shadow-sm rounded">
        <table class="table table-bordered text-center align-middle bg-white mb-0">
            <thead class="bg-light fw-bold" style="font-size: 1.05em;">
                <tr>
                    <th>ماہ (Month)</th>
                    <th>سابقہ بقایا (Starting Balance)</th>
                    <th>خالص آمدن (Fresh Income)</th>
                    <th>کل آمدنی مع بقایا (Total Income)</th>
                    <th>اخراجات (Total Expenses)</th>
                    <th>ماہانہ میزان (Monthly Net)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($monthly_data as $m): ?>
                <tr>
                    <td class="fw-bold"><?php echo $m['name']; ?></td>
                    <td class="text-secondary fw-semibold" style="font-family:'Outfit';"><?php echo number_format($m['start']); ?></td>
                    <td class="fw-semibold text-success" style="font-family:'Outfit';"><?php echo number_format($m['fresh_inc']); ?></td>
                    <td class="fw-bold" style="font-family:'Outfit';"><?php echo number_format($m['inc']); ?></td>
                    <td class="text-danger fw-semibold" style="font-family:'Outfit';"><?php echo number_format($m['exp']); ?></td>
                    <td class="fw-bold <?php echo $m['net']>=0 ? 'text-success':'text-danger'; ?>" style="font-family:'Outfit';">
                        <?php echo number_format($m['net']); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="fw-bold" style="font-size: 1.15em; border-top: 2.5px solid #000 !important; background-color: #e9ecef !important;">
                <tr class="fw-bold" style="background-color: #e9ecef !important;">
                    <td class="fw-bold" style="background-color: #e9ecef !important;">میزانِ مدت (Range Totals)</td>
                    <td class="text-secondary fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo number_format($initial_range_start); ?></td>
                    <td class="fw-bold text-success" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo number_format($grand_total_inc); ?></td>
                    <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo number_format($initial_range_start + $grand_total_inc); ?></td>
                    <td class="text-danger fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo number_format($grand_total_exp); ?></td>
                    <td class="fw-bold <?php echo $range_end_net >= 0 ? 'text-success' : 'text-danger'; ?>" style="font-family:'Outfit'; background-color: #e9ecef !important;">
                        <?php echo number_format($range_end_net); ?>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>

    <!-- Highlighted Summary Balance Cards (4 Cards Row) -->
    <div class="row g-3 mb-5">
        <div class="col-6 col-md-3">
            <div class="border border-2 border-success rounded p-3 text-center h-100 shadow-sm" style="background-color: #e8f5e9;">
                <span class="text-success fw-bold d-block" style="font-size: 0.95rem;">کل خالص آمدن (Fresh Income)</span>
                <span class="fs-4 fw-black text-success d-block mt-1" style="font-family:'Outfit';">Rs. <?php echo number_format($grand_total_inc); ?></span>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="border border-2 border-danger rounded p-3 text-center h-100 shadow-sm" style="background-color: #ffebee;">
                <span class="text-danger fw-bold d-block" style="font-size: 0.95rem;">کل اخراجات (Expenses)</span>
                <span class="fs-4 fw-black text-danger d-block mt-1" style="font-family:'Outfit';">Rs. <?php echo number_format($grand_total_exp); ?></span>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="border border-2 border-success rounded p-3 text-center h-100 shadow-sm" style="background-color: #d4edda;">
                <span class="text-success fw-bold d-block" style="font-size: 0.95rem;">خالص بچت اس مدت (Fresh Net Savings)</span>
                <span class="fs-4 fw-black <?php echo $fresh_savings >= 0 ? 'text-success' : 'text-danger'; ?> d-block mt-1" style="font-family:'Outfit';">Rs. <?php echo number_format($fresh_savings); ?></span>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="border border-2 border-primary rounded p-3 text-center h-100 shadow-sm" style="background-color: #f0f7ff;">
                <span class="text-primary fw-bold d-block" style="font-size: 0.95rem;">کل فائنل بقایا مع سابقہ (Net Capital)</span>
                <span class="fs-4 fw-black text-primary d-block mt-1" style="font-family:'Outfit';">Rs. <?php echo number_format($range_end_net); ?></span>
            </div>
        </div>
    </div>

    <!-- Funds Monthly Breakdown Block -->
    <div class="summary-section mb-5">
        <!-- Monthly Funds Total Income Breakdown Table (Including Carry Over) -->
        <h5 class="mb-3 pb-2 fw-bold text-primary fs-4 border-bottom"><i class="fas fa-layer-group me-2"></i>فنڈز کا ماہانہ کل آمدن بریک ڈاؤن مع سابقہ بقایا جات (Monthly Funds Total Income Breakdown)</h5>
        <div class="table-responsive shadow-sm rounded mb-4">
            <table class="table table-bordered border-dark mb-0 text-center align-middle bg-white">
                <thead class="bg-light fw-bold" style="font-size: 1.05em;">
                    <tr>
                        <th width="14%">ماہ (Month)</th>
                        <th width="15%">کیش فنڈ (Cash Fund)</th>
                        <th width="15%">درگاہ فنڈ (Dargah Fund)</th>
                        <th width="15%">قبرستان فنڈ (Qabristan Fund)</th>
                        <th width="15%">مسجد فنڈ (Masjid Fund)</th>
                        <th width="13%">عرس فنڈ (Urs Fund)</th>
                        <th width="13%">کل آمدن مع بقایا (Total)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $start_manual = $all_months_manual[$start_month] ?? [];
                    $start_fresh  = $all_months_fresh[$start_month] ?? [];
                    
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
                        <td style="font-family:'Outfit';" class="fw-bold"><?php echo number_format($c_tot); ?></td>
                        <td style="font-family:'Outfit';"><?php echo number_format($d_tot); ?></td>
                        <td style="font-family:'Outfit';"><?php echo number_format($q_tot); ?></td>
                        <td style="font-family:'Outfit';"><?php echo number_format($ma_tot); ?></td>
                        <td style="font-family:'Outfit';"><?php echo number_format($u_tot); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e8f4fd !important;"><?php echo number_format($c_tot); ?></td>
                    </tr>
                    <?php endfor; 
                    $tot_tot_cash      = $start_carry['cash'] + $range_fresh_sum['cash'];
                    $tot_tot_dargah    = $start_carry['dargah'] + $range_fresh_sum['dargah'];
                    $tot_tot_qabristan = $start_carry['qabristan'] + $range_fresh_sum['qabristan'];
                    $tot_tot_masjid    = $start_carry['masjid'] + $range_fresh_sum['masjid'];
                    $tot_tot_urs       = $start_carry['urs'] + $range_fresh_sum['urs'];
                    $tot_tot_grand     = $tot_tot_cash;
                    ?>
                    <tr class="fw-bold" style="border-top: 2.5px solid #000 !important; font-size: 1.1em; background-color: #e9ecef !important; color: #000 !important;">
                        <td class="fw-bold" style="background-color: #e9ecef !important; color: #000 !important;">مجموعی صورتحال (Total)</td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_tot_cash); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_tot_dargah); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_tot_qabristan); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_tot_masjid); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_tot_urs); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_tot_grand); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Monthly Funds Fresh Income Breakdown Table -->
        <h5 class="fw-bold text-success fs-4 mb-3"><i class="fas fa-hand-holding-usd me-2"></i>فنڈز کا ماہانہ خالص آمدن بریک ڈاؤن اس ماہ (Monthly Funds Fresh Income Breakdown)</h5>
        <div class="table-responsive shadow-sm rounded mb-4">
            <table class="table table-bordered border-dark mb-0 text-center align-middle bg-white">
                <thead class="bg-light fw-bold" style="font-size: 1.05em;">
                    <tr>
                        <th width="14%">ماہ (Month)</th>
                        <th width="15%">کیش فنڈ (Cash Fund)</th>
                        <th width="15%">درگاہ فنڈ (Dargah Fund)</th>
                        <th width="15%">قبرستان فنڈ (Qabristan Fund)</th>
                        <th width="15%">مسجد فنڈ (Masjid Fund)</th>
                        <th width="13%">عرس فنڈ (Urs Fund)</th>
                        <th width="13%">کل خالص آمدن (Total)</th>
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
                        <td style="font-family:'Outfit';"><?php echo number_format($c); ?></td>
                        <td style="font-family:'Outfit';"><?php echo number_format($d); ?></td>
                        <td style="font-family:'Outfit';"><?php echo number_format($q); ?></td>
                        <td style="font-family:'Outfit';"><?php echo number_format($ma); ?></td>
                        <td style="font-family:'Outfit';"><?php echo number_format($u); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e8f4fd !important;"><?php echo number_format($m_tot); ?></td>
                    </tr>
                    <?php endfor; ?>
                    <tr class="fw-bold" style="border-top: 2.5px solid #000 !important; font-size: 1.1em; background-color: #e9ecef !important; color: #000 !important;">
                        <td class="fw-bold" style="background-color: #e9ecef !important; color: #000 !important;">کل مجموعہ (Total)</td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_cash); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_dargah); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_qabristan); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_masjid); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_urs); ?></td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important; color: #000 !important;"><?php echo number_format($tot_grand); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Range Totals Fund Status Table (5 Funds: Overall Net Capital Status) -->
    <div class="summary-section mb-5">
        <h5 class="mb-3 pb-2 border-bottom fs-4 fw-bold text-dark"><i class="fas fa-chart-pie text-info me-2"></i>فنڈز کی تفصیلی صورتحال - میزانِ مدت (Range Totals Fund Status)</h5>
        <div class="table-responsive shadow-sm rounded mb-4">
            <table class="table table-bordered border-dark text-center align-middle bg-white mb-0">
                <thead class="bg-light fw-bold" style="font-size: 1.05em;">
                    <tr>
                        <th width="28%">فنڈ کی تفصیل (Fund Category)</th>
                        <th width="18%">خالص آمدن اس مدت (Fresh Income)</th>
                        <th width="18%">کل آمدن مع سابقہ (Total Income)</th>
                        <th width="18%">کل اخراجات (Total Expenses)</th>
                        <th width="18%" style="background-color: #e3f2fd !important;">کل فائنل بقایا / میزان (Net Capital Balance)</th>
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
                        <td style="font-family:'Outfit';"><?php echo number_format($f_fresh); ?></td>
                        <td style="font-family:'Outfit';" class="text-primary"><?php echo number_format($f_tot_inc); ?></td>
                        <td class="text-danger" style="font-family:'Outfit';"><?php echo number_format($f_exp); ?></td>
                        <td class="fw-bold fs-5 <?php echo $f_final_net >= 0 ? 'text-primary' : 'text-danger'; ?>" style="font-family:'Outfit'; background-color: #e3f2fd !important;">
                            <?php echo number_format($f_final_net); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <tr class="fw-bold" style="border-top: 2.5px solid #000 !important; font-size: 1.1em; background-color: #e9ecef !important; color: #000 !important;">
                        <td class="text-start ps-3 fw-bold" style="background-color: #e9ecef !important; color: #000 !important;">کُل مجموعی صورتحال (Total Overall Status)</td>
                        <td class="fw-bold" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo number_format($tot_fresh_sum); ?></td>
                        <td class="fw-bold text-primary" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo number_format($tot_tot_inc); ?></td>
                        <td class="fw-bold text-danger" style="font-family:'Outfit'; background-color: #e9ecef !important;"><?php echo number_format($tot_exp); ?></td>
                        <td class="fw-bold <?php echo $tot_final_net >= 0 ? 'text-primary' : 'text-danger'; ?>" style="font-family:'Outfit'; background-color: #cce5ff !important; font-size: 1.15em;"><?php echo number_format($tot_final_net); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Collections Breakdown & Net Performance -->
    <div class="row g-4 align-items-stretch">
        <div class="col-md-7">
            <h5 class="mb-3 pb-2 border-bottom fs-4 fw-bold text-dark"><i class="fas fa-coins text-warning me-2"></i>چندہ کی تفصیل (Collections Breakdown)</h5>
            <div class="table-responsive shadow-sm rounded">
                <table class="table table-bordered border-dark bg-white mb-0 text-center align-middle">
                    <thead class="bg-light fw-bold" style="font-size: 1.05em;">
                        <tr>
                            <th>کیٹیگری (Category)</th>
                            <th>رقم (Amount)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="text-start ps-3">دربار معہ (Darbar)</td>
                            <td class="fw-bold" style="font-family:'Outfit';"><?php echo number_format($annual_cat_col['darbar']); ?></td>
                        </tr>
                        <tr>
                            <td class="text-start ps-3">مسجد اندرون (Masjid Indoor)</td>
                            <td class="fw-bold" style="font-family:'Outfit';"><?php echo number_format($annual_cat_col['indoor']); ?></td>
                        </tr>
                        <tr>
                            <td class="text-start ps-3">مسجد بیرون (Masjid Outdoor)</td>
                            <td class="fw-bold" style="font-family:'Outfit';"><?php echo number_format($annual_cat_col['outdoor']); ?></td>
                        </tr>
                        <tr class="bg-light fw-bold" style="border-top: 2px solid #000 !important;">
                            <td class="text-start ps-3">کل چندہ (Total)</td>
                            <td style="font-family:'Outfit';"><?php echo number_format($annual_cat_col['darbar'] + $annual_cat_col['indoor'] + $annual_cat_col['outdoor']); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="col-md-5">
            <h5 class="mb-3 pb-2 border-bottom fs-4 fw-bold text-dark"><i class="fas fa-balance-scale text-primary me-2"></i>کارکردگی خلاصہ (Net Summary)</h5>
            <div class="card border-0 shadow-sm rounded-3 bg-light text-center p-4 h-100 d-flex flex-column justify-content-center">
                <h4 class="mb-2 text-dark">کل صافی بقایا (Net Performance)</h4>
                <h1 class="mb-1 fw-bold display-5 <?php echo $range_end_net >= 0 ? 'text-success' : 'text-danger'; ?>" style="font-family:'Outfit';">Rs. <?php echo number_format($range_end_net); ?></h1>
                <small class="text-muted fs-6">(Net Range Performance - Final Remaining Balance)</small>
            </div>
        </div>
    </div>
</div>

<?php include 'frontend_footer.php'; ?>

