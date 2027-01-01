<?php
include 'config.php'; // finance_helper.php is already included by config.php
include 'header.php';

// Dashboard defaults to the current month; choosing "Whole Year" sends an empty month.
$month = array_key_exists('month', $_GET)
    ? tanzeem_normalize_month($_GET['month'], null)
    : tanzeem_normalize_month(date('m'));
$year = tanzeem_normalize_year($_GET['year'] ?? null);

$year_summary = tanzeem_year_financial_summary($pdo, $year);
if ($month) {
    $period_summary = tanzeem_month_financial_summary($pdo, $month, $year);
} else {
    $period_summary = $year_summary;
}

$fresh_inc = $month ? ($period_summary['income_fresh'] ?? 0) : ($year_summary['income_total'] ?? 0);
$total_inc = $month ? ($period_summary['income_total'] ?? 0) : ($year_summary['income_total'] ?? 0);
$exp_val   = $period_summary['expense_total'] ?? 0;
$net_bal   = $month ? ($period_summary['month_end_balance'] ?? 0) : ($year_summary['net'] ?? 0);
$final_year_bal = $year_summary['dec_remaining'] ?? $year_summary['net'];

// --- CHART DATA (Annual Trend) ---
$labels = []; $data_col = []; $data_inc = []; $data_exp = []; $data_running = [];
$running_sum = tanzeem_ledger_net_before_year($pdo, $year);

foreach ($year_summary['months'] as $month_summary) {
    $labels[] = $month_summary['name'];
    $data_col[] = $month_summary['collection_total'];
    $data_inc[] = $month_summary['income_total'];
    $data_exp[] = $month_summary['expense_total'];
    $running_sum += $month_summary['net'];
    $data_running[] = $running_sum;
}
?>

<?php if(is_admin() || has_role('manager') || has_role('accountant') || has_permission('reports') || has_permission('ledger')): ?>
<div class="row mb-4 align-items-center g-2 no-print">
    <div class="col-12 col-lg-5">
        <h2 class="section-title mb-0">ڈیش بورڈ (Dashboard)</h2>
    </div>
    <div class="col-12 col-lg-7 d-flex flex-wrap justify-content-lg-end gap-2">
        <form class="d-flex flex-wrap gap-2 tanzeem-filter-row">
            <select name="month" class="form-control form-control-sm" style="min-width: 140px; flex: 1 1 auto;">
                <option value="" <?php echo !$month ? 'selected' : ''; ?>>پورے سال کا (Whole Year)</option>
                <?php for($m=1;$m<=12;$m++) echo "<option value='".str_pad($m,2,'0',STR_PAD_LEFT)."' ".($month==str_pad($m,2,'0',STR_PAD_LEFT)?'selected':'').">".date('M',mktime(0,0,0,$m,1))."</option>"; ?>
            </select>
            <select name="year" class="form-control form-control-sm" style="min-width: 90px; flex: 0 1 100px;">
                <?php for($y=2024;$y<=2050;$y++) echo "<option value='$y' ".($year==$y?'selected':'').">$y</option>"; ?>
            </select>
            <button type="submit" class="btn btn-sm btn-dark">فلٹر</button>
        </form>
        <a href="year_report.php?year=<?php echo $year; ?>" class="btn btn-sm btn-outline-success"><i class="fas fa-file-invoice"></i> سالانہ رپورٹ</a>
        <a href="multi_year_report.php" class="btn btn-sm btn-outline-dark"><i class="fas fa-layer-group"></i> کثیر سالانہ (Multi-Year)</a>
    </div>
</div>

<!-- Quick Actions Bar -->
<div class="card shadow-sm p-3 mb-4 no-print" style="border-radius: 10px; background: #ffffff;">
    <h6 class="fw-bold mb-2 text-dark"><i class="fas fa-bolt text-warning me-1"></i> فوری اقدامات (Quick Actions):</h6>
    <div class="d-flex flex-wrap gap-2">
        <a href="add_collection.php" class="btn btn-outline-success btn-sm"><i class="fas fa-plus-circle me-1"></i> نیا چندہ (Add Collection)</a>
        <a href="monthly_sheet.php" class="btn btn-outline-primary btn-sm"><i class="fas fa-calendar-plus me-1"></i> نیا کھاتہ (New Sheet)</a>
        <?php if(has_permission('ledger_edit')): ?>
        <a href="ai_income_scan.php" class="btn btn-outline-success btn-sm"><i class="fas fa-camera-retro me-1"></i> AI رجسٹر اسکین (AI Scan)</a>
        <?php endif; ?>
        <a href="generate_rent_receipts_batch.php" class="btn btn-outline-info btn-sm"><i class="fas fa-receipt me-1"></i> کرایہ رسیدیں (Batch Rent)</a>
        <a href="year_report.php?year=<?php echo $year; ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-file-invoice me-1"></i> سالانہ رپورٹ (Yearly Report)</a>
        <a href="details.php" class="btn btn-outline-warning text-dark btn-sm"><i class="fas fa-book me-1"></i> رہنمائی (Documentation)</a>
        <a href="backup.php" class="btn btn-outline-dark btn-sm"><i class="fas fa-database me-1"></i> بیک اپ (Backup)</a>
    </div>
</div>

<div class="print-only mb-4">
    <?php if(function_exists('get_org_header')) get_org_header("ڈیش بورڈ رپورٹ", ($month ? date('F', mktime(0,0,0, (int)$month, 1)) . " " : "") . $year); ?>
</div>

<div class="stats-grid mb-4">
    <!-- 1. Fresh Income Card -->
    <div class="stat-card" style="background: linear-gradient(135deg, #059669 0%, #10b981 100%); color: white; border: none; border-radius: 16px; padding: 22px;">
        <div class="d-flex justify-content-between align-items-start mb-2">
            <h3 class="text-white fw-bold mb-0" style="font-family: 'Jameel Noori Nastaleeq', serif; font-size: 1.4rem;">
                <?php echo $month ? "خالص آمدن (" . date('M', mktime(0,0,0,(int)$month,1)) . ")" : "سالانہ خالص آمدن ($year)"; ?>
            </h3>
            <i class="fas fa-wallet fs-2 text-white-50"></i>
        </div>
        <div class="value my-1" style="font-size: 2.2rem; font-weight: 800; font-family: 'Outfit', sans-serif;">Rs <?php echo number_format($fresh_inc); ?></div>
        <div class="small text-white-50">Fresh Income (<?php echo $month ? "Monthly" : "Yearly"; ?>)</div>
    </div>

    <!-- 2. Expenses Card -->
    <div class="stat-card" style="background: linear-gradient(135deg, #dc2626 0%, #ef4444 100%); color: white; border: none; border-radius: 16px; padding: 22px;">
        <div class="d-flex justify-content-between align-items-start mb-2">
            <h3 class="text-white fw-bold mb-0" style="font-family: 'Jameel Noori Nastaleeq', serif; font-size: 1.4rem;">
                <?php echo $month ? "اخراجات (" . date('M', mktime(0,0,0,(int)$month,1)) . ")" : "سالانہ اخراجات ($year)"; ?>
            </h3>
            <i class="fas fa-file-invoice-dollar fs-2 text-white-50"></i>
        </div>
        <div class="value my-1" style="font-size: 2.2rem; font-weight: 800; font-family: 'Outfit', sans-serif;">Rs <?php echo number_format($exp_val); ?></div>
        <div class="small text-white-50">Total Expenses (<?php echo $month ? "Monthly" : "Yearly"; ?>)</div>
    </div>

    <!-- 3. Net Savings / Change Card (Fresh Income minus Expenses) -->
    <div class="stat-card" style="background: linear-gradient(135deg, #0d9488 0%, #14b8a6 100%); color: white; border: none; border-radius: 16px; padding: 22px;">
        <div class="d-flex justify-content-between align-items-start mb-2">
            <h3 class="text-white fw-bold mb-0" style="font-family: 'Jameel Noori Nastaleeq', serif; font-size: 1.4rem;">
                <?php echo $month ? "خالص بچت (" . date('M', mktime(0,0,0,(int)$month,1)) . ")" : "سالانہ خالص بچت ($year)"; ?>
            </h3>
            <i class="fas fa-chart-line fs-2 text-white-50"></i>
        </div>
        <div class="value my-1" style="font-size: 2.2rem; font-weight: 800; font-family: 'Outfit', sans-serif;">Rs <?php echo number_format($fresh_inc - $exp_val); ?></div>
        <div class="small text-white-50">Net Change (Fresh Income - Expenses)</div>
    </div>

    <!-- 4. Ending Net Capital Balance Card -->
    <div class="stat-card" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); color: white; border: none; border-radius: 16px; padding: 22px;">
        <div class="d-flex justify-content-between align-items-start mb-2">
            <h3 class="text-white fw-bold mb-0" style="font-family: 'Jameel Noori Nastaleeq', serif; font-size: 1.4rem;">
                <?php echo $month ? "نیٹ کیپیٹل بقایا (" . date('M', mktime(0,0,0,(int)$month,1)) . ")" : "فائنل بقایا / میزان ($year)"; ?>
            </h3>
            <i class="fas fa-piggy-bank fs-2 text-white-50"></i>
        </div>
        <div class="value my-1" style="font-size: 2.2rem; font-weight: 800; font-family: 'Outfit', sans-serif;">Rs <?php echo number_format($net_bal); ?></div>
        <div class="small text-white-50">Ending Net Capital Balance</div>
    </div>

    <!-- 5. Additional Detail Card (Only shown when month is selected) -->
    <?php if($month): ?>
    <div class="stat-card" style="background: linear-gradient(135deg, #4f46e5 0%, #6366f1 100%); color: white; border: none; border-radius: 16px; padding: 22px;">
        <div class="d-flex justify-content-between align-items-start mb-2">
            <h3 class="text-white fw-bold mb-0" style="font-family: 'Jameel Noori Nastaleeq', serif; font-size: 1.4rem;">
                کل دستیاب آمدن (مع بقایا)
            </h3>
            <i class="fas fa-coins fs-2 text-white-50"></i>
        </div>
        <div class="value my-1" style="font-size: 2.2rem; font-weight: 800; font-family: 'Outfit', sans-serif;">Rs <?php echo number_format($total_inc); ?></div>
        <div class="small text-white-50">Starting Bal + Fresh Income</div>
    </div>
    <?php endif; ?>

    <!-- Funeral Stats -->
    <?php
    // Total Deaths (Respecting Month)
    $where_f = "year = ?";
    $params_f = [$year];
    if ($month) { $where_f .= " AND MONTH(death_date) = ?"; $params_f[] = $month; }

    $stmt_fun = $pdo->prepare("SELECT count(*) as total_deaths, SUM(digging + tea + truck + other) as total_expense FROM funeral_records WHERE $where_f");
    $stmt_fun->execute($params_f);
    $fun_stats = $stmt_fun->fetch(PDO::FETCH_ASSOC);
    $fun_expense = $fun_stats['total_expense'] ?: 0;

    // Returned Amount (Optimized for both Year and Month)
    if ($month) {
        $stmt_ret = $pdo->prepare("SELECT SUM(digging + tea + truck + other) as total_return
                                   FROM funeral_records
                                   WHERE is_returned = 1 AND MONTH(death_date) = ? AND YEAR(death_date) = ?");
        $stmt_ret->execute([$month, $year]);
        $fun_return = $stmt_ret->fetchColumn() ?: 0;
    } else {
        $stmt_ret = $pdo->prepare("SELECT (ret_digging + ret_tea + ret_truck + ret_other) as total_return
                                   FROM funeral_year_summary WHERE year = ?");
        $stmt_ret->execute([$year]);
        $fun_return = $stmt_ret->fetchColumn() ?: 0;
    }
    ?>
    <div class="stat-card" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color:white; border: none; border-radius: 16px; padding: 22px;">
        <h3 class="d-flex justify-content-between align-items-center mb-3" style="font-family: 'Jameel Noori Nastaleeq', serif; font-size: 1.4rem;">
            <span>تجہیز و تکفین</span> <i class="fas fa-hand-holding-heart text-warning fs-3 opacity-75"></i>
        </h3>

        <div class="d-flex justify-content-between align-items-end mb-2">
             <div>
                <div class="value"><?php echo $fun_stats['total_deaths']; ?></div>
                <div class="small text-white-50">اموات (Deaths)</div>
             </div>
             <div class="text-end">
                <div class="fs-5 fw-bold text-warning">Exp: <?php echo number_format($fun_expense); ?></div>
                <div class="small text-white-50">Net: <?php echo number_format($fun_expense - $fun_return); ?></div>
             </div>
        </div>

        <div class="small text-white-50 border-top pt-2 mt-1 border-secondary d-flex justify-content-between">
            <span><?php echo $month ? 'Monthly' : 'Yearly'; ?> Return: <?php echo number_format($fun_return); ?></span>
            <a href="funeral_record.php" class="text-white text-decoration-none">تفصیل <i class="fas fa-arrow-right ms-1"></i></a>
        </div>
    </div>
</div>



<div class="row mb-4">
    <div class="col-md-6 mb-4">
        <div class="card h-100 shadow-sm">
            <h5 class="mb-3"><i class="fas fa-hand-holding-heart text-danger"></i> چندہ رجحان (Collections Graph)</h5>
            <div style="position: relative; height: 250px; width: 100%;">
                <canvas id="colChart"></canvas>
            </div>
        </div>
    </div>
    <div class="col-md-6 mb-4">
        <div class="card h-100 shadow-sm">
            <h5 class="mb-3"><i class="fas fa-chart-line text-primary"></i> جاری بیلنس (Continuous Net Balance)</h5>
            <div style="position: relative; height: 250px; width: 100%;">
                <canvas id="runningChart"></canvas>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card shadow-sm">
            <h5 class="mb-3"><i class="fas fa-exchange-alt text-success"></i> ماہانہ آمدن و اخراجات (Monthly Flow)</h5>
            <div style="position: relative; height: 300px; width: 100%;">
                <canvas id="flowChart"></canvas>
            </div>
        </div>
    </div>
</div>

<script>
const commonOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { position: 'top' } },
    scales: { y: { beginAtZero: false } }
};

// 1. Collections Chart
new Chart(document.getElementById('colChart'), {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($labels); ?>,
        datasets: [{
            label: 'چندہ (Collections)',
            data: <?php echo json_encode($data_col); ?>,
            backgroundColor: '#dc3545'
        }]
    },
    options: commonOptions
});

// 2. Running Balance Chart
new Chart(document.getElementById('runningChart'), {
    type: 'line',
    data: {
        labels: <?php echo json_encode($labels); ?>,
        datasets: [{
            label: 'کل سرمایہ (Running Balance)',
            data: <?php echo json_encode($data_running); ?>,
            borderColor: '#007bff',
            backgroundColor: 'rgba(0, 123, 255, 0.1)',
            fill: true,
            tension: 0.3
        }]
    },
    options: commonOptions
});

// 3. Monthly Flow Chart
new Chart(document.getElementById('flowChart'), {
    type: 'line',
    data: {
        labels: <?php echo json_encode($labels); ?>,
        datasets: [
            {
                label: 'آمدن (Income)',
                data: <?php echo json_encode($data_inc); ?>,
                borderColor: '#28a745',
                tension: 0.4
            },
            {
                label: 'اخراجات (Expense)',
                data: <?php echo json_encode($data_exp); ?>,
                borderColor: '#6c757d',
                tension: 0.4
            }
        ]
    },
    options: {
        ...commonOptions,
        scales: { y: { beginAtZero: true } }
    }
});
</script>

<?php else: ?>
<div class="row mt-4">
    <div class="col-12 text-center mb-4">
        <img src="logo.jpeg" alt="Logo" style="height: 100px; border-radius: 50%; box-shadow: 0 4px 10px rgba(0,0,0,0.1); margin-bottom: 15px;">
        <h2 class="mb-1" style="font-family: 'Jameel Noori Nastaleeq', 'Arial', sans-serif;">خوش آمدید، <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?></h2>
        <p class="text-muted">آپ کے تفویض کردہ ماڈیولز نیچے درج ہیں۔ براؤز کرنے کے لیے کسی بھی آپشن پر کلک کریں۔</p>
    </div>
</div>

<div class="row g-3 justify-content-center mb-5">
    <?php if(has_permission('collections')): ?>
    <div class="col-12 col-sm-6 col-lg-4">
        <div class="card h-100 shadow-sm text-center p-3 border-0" style="border-radius: 12px; background: #e8f5e9;">
            <i class="fas fa-layer-group fa-3x text-success mb-3"></i>
            <h4 class="fw-bold">چندہ (Collections)</h4>
            <p class="text-muted small">چندہ اندراج اور ریکارڈز کا انتظام</p>
            <a href="collections.php" class="btn btn-success mt-auto"><i class="fas fa-arrow-right me-1"></i> کھولیں (Open)</a>
        </div>
    </div>
    <?php endif; ?>

    <?php if(has_permission('notices')): ?>
    <div class="col-12 col-sm-6 col-lg-4">
        <div class="card h-100 shadow-sm text-center p-3 border-0" style="border-radius: 12px; background: #e0f2fe;">
            <i class="fas fa-bullhorn fa-3x text-info mb-3"></i>
            <h4 class="fw-bold">نوٹیفکیشن (Notices)</h4>
            <p class="text-muted small">اعلانات اور نوٹیفکیشن ریکارڈز</p>
            <a href="notices.php" class="btn btn-info text-white mt-auto"><i class="fas fa-arrow-right me-1"></i> کھولیں (Open)</a>
        </div>
    </div>
    <?php endif; ?>

    <?php if(has_permission('funeral')): ?>
    <div class="col-12 col-sm-6 col-lg-4">
        <div class="card h-100 shadow-sm text-center p-3 border-0" style="border-radius: 12px; background: #f3e8ff;">
            <i class="fas fa-praying-hands fa-3x text-purple mb-3" style="color: #7e22ce;"></i>
            <h4 class="fw-bold">تجہیز و تکفین (Funeral)</h4>
            <p class="text-muted small">کفن دفن اور ایمبولینس سروس ریکارڈز</p>
            <a href="funeral_record.php" class="btn btn-dark mt-auto"><i class="fas fa-arrow-right me-1"></i> کھولیں (Open)</a>
        </div>
    </div>
    <?php endif; ?>

    <?php if(has_permission('salaries')): ?>
    <div class="col-12 col-sm-6 col-lg-4">
        <div class="card h-100 shadow-sm text-center p-3 border-0" style="border-radius: 12px; background: #fef3c7;">
            <i class="fas fa-money-check-alt fa-3x text-warning mb-3"></i>
            <h4 class="fw-bold">ماہانہ تنخواہ (Salaries)</h4>
            <p class="text-muted small">ملازمین کی تنخواہیں اور واؤچرز</p>
            <a href="salaries.php" class="btn btn-warning mt-auto"><i class="fas fa-arrow-right me-1"></i> کھولیں (Open)</a>
        </div>
    </div>
    <?php endif; ?>

    <?php if(has_permission('rents')): ?>
    <div class="col-12 col-sm-6 col-lg-4">
        <div class="card h-100 shadow-sm text-center p-3 border-0" style="border-radius: 12px; background: #fef2f2;">
            <i class="fas fa-store fa-3x text-danger mb-3"></i>
            <h4 class="fw-bold">دکانوں کا کرایہ (Shop Rents)</h4>
            <p class="text-muted small">دکانداروں کے کرائے اور رسیدیں</p>
            <a href="rents_detail.php" class="btn btn-danger mt-auto"><i class="fas fa-arrow-right me-1"></i> کھولیں (Open)</a>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include 'footer.php'; ?>
