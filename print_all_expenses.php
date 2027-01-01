<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('ledger')) {
    die("Access Denied.");
}
// Fetch Expenses
$stmt = $pdo->query("SELECT * FROM expenses ORDER BY expense_date DESC");
$expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
$total = 0;
?>
<!DOCTYPE html>
<html lang="ur" dir="ltr">
<head>
    <meta charset="UTF-8">
    <title>All Expense Records</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="print_helper.js?v=1"></script>
    <style>
        body { font-family: 'Noto Nastaliq Urdu', serif; background: #fff; }
        .report-header { text-align: center; margin-bottom: 20px; border-bottom: 2px solid #000; padding: 20px 0; position: relative; }
        .report-title { font-size: 26px; font-weight: bold; margin: 0; }
        .table th { background-color: #000 !important; color: #fff !important; text-align: center; border: 1px solid #000; }
        .table td { text-align: center; border: 1px solid #000; padding: 8px; font-size: 16px; }
        @media print {
            .no-print { display: none; }
            .table-dark { background-color: #000 !important; color: #fff !important; -webkit-print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <div class="no-print d-flex flex-wrap justify-content-between align-items-center gap-2 p-2 bg-light border-bottom sticky-top" dir="rtl">
        <a href="expenses.php" onclick="return tanzeemGoBack('expenses.php', event)" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-right"></i> واپس (Back)</a>
        <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary btn-sm"><i class="fas fa-print"></i> تمام پرنٹ کریں (Print All)</button>
    </div>
    <div class="container mt-4">
        <div class="report-header">
             <img src="logo.jpeg" style="width:80px; position: absolute; right: 0; top: 10px;">
             <h1 class="report-title">تنظیم حضرت حاجی بہادرؒ، کوہاٹ (سال <?php echo date('Y'); ?>)</h1>
             <h3 class="mt-2">اخراجات ریکارڈز (Expense Records)</h3>
        </div>

        <table class="table table-bordered table-striped" dir="rtl">
            <thead class="table-dark">
                <tr>
                    <th>نمبر شمار</th>
                    <th>تاریخ (Date)</th>
                    <th>عنوان (Category)</th>
                    <th>تفصیل (Details)</th>
                    <th>رقم (Amount)</th>
                </tr>
            </thead>
            <tbody>
                <?php $i=1; foreach ($expenses as $exp): 
                    $total += $exp['amount'];
                ?>
                <tr>
                    <td><?php echo $i++; ?></td>
                    <td><?php echo date('d-m-Y', strtotime($exp['expense_date'])); ?></td>
                    <td><?php echo htmlspecialchars($exp['category'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($exp['title'] ?? ($exp['details'] ?? '')); ?></td>
                    <td><strong><?php echo number_format($exp['amount']); ?></strong></td>
                </tr>
                <?php endforeach; ?>
                <tr class="table-secondary" style="font-weight:bold;">
                    <td colspan="4" style="text-align:right;">کل میزان (Grand Total):</td>
                    <td><?php echo number_format($total); ?></td>
                </tr>
            </tbody>
        </table>
        
        <div class="d-flex justify-content-between mt-5" dir="rtl">
            <div style="width:200px; text-align:center; border-top:2px solid #000;">فنانس سیکرٹری</div>
            <div style="width:200px; text-align:center; border-top:2px solid #000;">صدر تنظیم</div>
        </div>
    </div>
</body>
</html>
