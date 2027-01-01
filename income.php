<?php
include 'config.php';
include 'header.php';
if (!has_permission('ledger')) { die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view incomes.</div>"); }

// Handle Delete Month
if (isset($_GET['delete_month']) && isset($_GET['delete_year'])) {
    if (!has_permission('ledger_edit')) { die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to delete incomes.</div>"); }
    $m = $_GET['delete_month'];
    $y = $_GET['delete_year'];
    $stmt = $pdo->prepare("DELETE FROM incomes WHERE MONTH(income_date) = ? AND YEAR(income_date) = ?");
    $stmt->execute([$m, $y]);
    tanzeem_cascade_carry_over($pdo, 12, max((int)$y, (int)date('Y')), true, false);
    echo "<script>window.location.href='income.php';</script>";
}

// Fetch Grouped Monthly Incomes
$stmt = $pdo->query("SELECT 
    MONTH(income_date) as m, 
    YEAR(income_date) as y, 
    SUM(amount) as total_cash,
    SUM(dargah_fund) as total_dargah,
    SUM(qabristan_fund) as total_qabristan,
    SUM(masjid_fund) as total_masjid,
    SUM(urs_fund) as total_urs
    FROM incomes 
    GROUP BY y, m 
    ORDER BY y DESC, m DESC");
$monthly_ledgers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Grand Totals
$grand = ['cash' => 0, 'dargah' => 0, 'qabristan' => 0, 'masjid' => 0, 'urs' => 0];
foreach ($monthly_ledgers as $l) {
    $grand['cash'] += $l['total_cash'];
    $grand['dargah'] += $l['total_dargah'];
    $grand['qabristan'] += $l['total_qabristan'];
    $grand['masjid'] += $l['total_masjid'];
    $grand['urs'] += $l['total_urs'];
}
?>

<div class="card" dir="rtl">
    <div class="tanzeem-page-topbar border-bottom pb-2 mb-4">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="dashboard.php" class="btn btn-outline-secondary btn-sm tanzeem-back-btn">
                <i class="fas fa-arrow-right"></i> واپس (Back)
            </a>
            <h3 class="mb-0">آمدن (Income / Amdan) - ماہانہ گوشوارہ جات (Monthly Ledgers)</h3>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (has_permission('ledger_edit')): ?>
            <a href="ai_income_scan.php" class="btn btn-primary btn-sm"><i class="fas fa-camera-retro me-1"></i> AI رجسٹر اسکین (AI Scan)</a>
            <?php endif; ?>
            <button type="button" onclick="tanzeemPrintUrl('print_all_incomes.php', this, event)" class="btn btn-outline-dark btn-sm"><i class="fas fa-print"></i> مکمل آمدن پرنٹ</button>
            <a href="monthly_sheet.php" class="btn btn-success"><i class="fas fa-plus-circle"></i> نیا گوشوارہ (New Ledger)</a>
        </div>
    </div>

    <!-- Summary Overview -->
    <div class="row text-center mb-4">
        <div class="col-md-2 mb-2">
            <div class="p-2 border rounded bg-light">
                <small class="text-muted d-block">کل کیش (Total Income)</small>
                <strong><?php echo number_format($grand['cash']); ?>/-</strong>
            </div>
        </div>
        <div class="col-md-2 mb-2">
            <div class="p-2 border rounded bg-white border-primary">
                <small class="text-primary d-block">درگاہ فنڈ</small>
                <strong><?php echo number_format($grand['dargah']); ?>/-</strong>
            </div>
        </div>
        <div class="col-md-2 mb-2">
            <div class="p-2 border rounded bg-white border-success">
                <small class="text-success d-block">قبرستان فنڈ</small>
                <strong><?php echo number_format($grand['qabristan']); ?>/-</strong>
            </div>
        </div>
        <div class="col-md-2 mb-2">
            <div class="p-2 border rounded bg-white border-info">
                <small class="text-info d-block">مسجد فنڈ</small>
                <strong><?php echo number_format($grand['masjid']); ?>/-</strong>
            </div>
        </div>
        <div class="col-md-2 mb-2">
            <div class="p-2 border rounded bg-white border-warning">
                <small class="text-warning d-block">عرس فنڈ</small>
                <strong><?php echo number_format($grand['urs']); ?>/-</strong>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover text-center" style="border: 1px solid #000;">
            <thead class="table-dark">
                <tr>
                    <th width="8%">سیریل نمبر</th>
                    <th>مہینہ اور سال (Month & Year)</th>
                    <th>کیش آمدن (Cash)</th>
                    <th>درگاہ فنڈ</th>
                    <th>قبرستان فنڈ</th>
                    <th>مسجد فنڈ</th>
                    <th>عرس فنڈ</th>
                    <th width="20%">ایکشن (Actions)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($monthly_ledgers as $index => $row): 
                    $m_label = date('F', mktime(0, 0, 0, $row['m'], 10));
                ?>
                <tr>
                    <td><?php echo $index + 1; ?></td>
                    <td class="fw-bold"><?php echo $m_label . " " . $row['y']; ?></td>
                    <td class="text-primary fw-bold"><?php echo number_format($row['total_cash']); ?>/-</td>
                    <td><?php echo number_format($row['total_dargah']); ?></td>
                    <td><?php echo number_format($row['total_qabristan']); ?></td>
                    <td><?php echo number_format($row['total_masjid']); ?></td>
                    <td><?php echo number_format($row['total_urs']); ?></td>
                    <td class="text-nowrap">
                        <a href="monthly_sheet.php?month=<?php echo str_pad($row['m'],2,'0',STR_PAD_LEFT); ?>&year=<?php echo $row['y']; ?>" class="btn btn-sm btn-primary"><i class="fas fa-edit"></i> دیکھیں/ترمیم</a>
                        <button type="button" onclick="tanzeemPrintUrl('monthly_sheet.php?month=<?php echo str_pad($row['m'],2,'0',STR_PAD_LEFT); ?>&year=<?php echo $row['y']; ?>&print=1', this, event)" class="btn btn-sm btn-info"><i class="fas fa-print"></i> پرنٹ</button>
                        <a href="income.php?delete_month=<?php echo $row['m']; ?>&delete_year=<?php echo $row['y']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('کیا آپ اس مکمل مہینے کا ریکارڈ حذف کرنا چاہتے ہیں؟')"><i class="fas fa-trash"></i> حذف</a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($monthly_ledgers)): ?>
                <tr><td colspan="8">کوئی ریکارڈ نہیں ملا</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'footer.php'; ?>
