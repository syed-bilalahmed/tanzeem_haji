<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('ledger')) {
    die("Access Denied.");
}

if (!isset($_GET['id'])) {
    die("Invalid Request");
}

$id = $_GET['id'];
$stmt = $pdo->prepare("SELECT * FROM incomes WHERE id = ?");
$stmt->execute([$id]);
$inc = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$inc) {
    die("Record not found");
}
?>
<!DOCTYPE html>
<html lang="ur" dir="ltr">
<head>
    <meta charset="UTF-8">
    <title>Income Receipt - <?php echo $inc['id']; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&display=swap" rel="stylesheet">
    <script src="print_helper.js?v=1"></script>
    <style>
        body { font-family: 'Noto Nastaliq Urdu', serif; background: #fff; direction: rtl; }
        .receipt-container { 
            width: 148mm; /* A5 width approx */
            margin: 20px auto; 
            border: 2px solid #000; 
            padding: 30px; 
            position: relative;
        }
        .receipt-header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #000; padding-bottom: 10px; }
        .receipt-title { font-size: 24px; font-weight: bold; }
        .receipt-body { font-size: 18px; line-height: 2.5; }
        .amount-row { background: #f1f1f1; padding: 10px; border: 1px solid #000; font-weight: bold; font-size: 20px; }
        @media print {
            .no-print { display: none; }
            body { padding: 0; }
            .receipt-container { margin: 0 auto; border: 2px solid #000; }
        }
    </style>
</head>
<body>
    <div class="no-print d-flex flex-wrap justify-content-between align-items-center gap-2 p-2 mx-auto mt-2 bg-light border rounded" style="max-width: 148mm;">
        <a href="income.php" onclick="return tanzeemGoBack('income.php', event)" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-right"></i> واپس (Back)</a>
        <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary btn-sm"><i class="fas fa-print"></i> پرنٹ کریں (Print Receipt)</button>
    </div>

    <div class="receipt-container">
        <img src="logo.jpeg" style="width:70px; position: absolute; right: 20px; top: 20px;">
        <div class="receipt-header">
            <h1 class="receipt-title">تنظیم حضرت حاجی بہادرؒ، کوہاٹ</h1>
            <h3 style="font-size: 18px; margin-top: 5px; font-weight: bold;">آمدن رسید (Income Receipt)</h3>
        </div>

        <div class="receipt-body">
            <!-- Basic Details Table -->
            <table class="table table-bordered mb-3" style="border: 1.5px solid #000;">
                <tbody>
                    <tr>
                        <th style="width: 20%; background-color: #f8f9fa;">رسید نمبر:</th>
                        <td style="width: 30%; font-weight: bold;"><?php echo $inc['id']; ?></td>
                        <th style="width: 20%; background-color: #f8f9fa;">تاریخ:</th>
                        <td style="width: 30%; font-weight: bold;"><?php echo date('d-m-Y', strtotime($inc['income_date'])); ?></td>
                    </tr>
                    <tr>
                        <th style="background-color: #f8f9fa;">تفصیل / مد:</th>
                        <td colspan="3" style="font-weight: bold;"><?php echo htmlspecialchars($inc['title']); ?></td>
                    </tr>
                </tbody>
            </table>

            <!-- Amount Breakdown Table -->
            <table class="table table-bordered text-center mt-3" style="border: 1.5px solid #000;">
                <thead style="background-color: #f1f1f1;">
                    <tr>
                        <th style="width: 15%;">شمار</th>
                        <th>تفصیل / فنڈ کھاتہ</th>
                        <th style="width: 35%;">رقم (روپے)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>1</td>
                        <td style="text-align: right; padding-right: 15px;">کیش آمدن (Cash)</td>
                        <td style="font-weight: bold;"><?php echo number_format($inc['amount']); ?>/-</td>
                    </tr>
                    <?php 
                    $total_sum = $inc['amount'];
                    $sno = 2;
                    if (!empty($inc['dargah_fund']) && $inc['dargah_fund'] > 0): 
                        $total_sum += $inc['dargah_fund'];
                    ?>
                    <tr>
                        <td><?php echo $sno++; ?></td>
                        <td style="text-align: right; padding-right: 15px;">درگاہ فنڈ</td>
                        <td><?php echo number_format($inc['dargah_fund']); ?>/-</td>
                    </tr>
                    <?php endif; ?>

                    <?php if (!empty($inc['qabristan_fund']) && $inc['qabristan_fund'] > 0): 
                        $total_sum += $inc['qabristan_fund'];
                    ?>
                    <tr>
                        <td><?php echo $sno++; ?></td>
                        <td style="text-align: right; padding-right: 15px;">قبرستان فنڈ</td>
                        <td><?php echo number_format($inc['qabristan_fund']); ?>/-</td>
                    </tr>
                    <?php endif; ?>

                    <?php if (!empty($inc['masjid_fund']) && $inc['masjid_fund'] > 0): 
                        $total_sum += $inc['masjid_fund'];
                    ?>
                    <tr>
                        <td><?php echo $sno++; ?></td>
                        <td style="text-align: right; padding-right: 15px;">مسجد فنڈ</td>
                        <td><?php echo number_format($inc['masjid_fund']); ?>/-</td>
                    </tr>
                    <?php endif; ?>

                    <?php if (!empty($inc['urs_fund']) && $inc['urs_fund'] > 0): 
                        $total_sum += $inc['urs_fund'];
                    ?>
                    <tr>
                        <td><?php echo $sno++; ?></td>
                        <td style="text-align: right; padding-right: 15px;">عرس فنڈ</td>
                        <td><?php echo number_format($inc['urs_fund']); ?>/-</td>
                    </tr>
                    <?php endif; ?>

                    <tr style="background-color: #f8f9fa; font-weight: bold; font-size: 18px; border-top: 2px solid #000;">
                        <td colspan="2" style="text-align: left; padding-left: 20px;">کل میزان (Total):</td>
                        <td style="color: #000;"><?php echo number_format($total_sum); ?>/-</td>
                    </tr>
                </tbody>
            </table>

            <!-- Signature Section -->
            <div class="mt-5 d-flex justify-content-between pt-4">
                <div style="width:200px; text-align:center; border-top:1.5px solid #000; padding-top: 5px;">
                    <strong>وصول کنندہ (Receiver)</strong>
                </div>
                <div style="width:200px; text-align:center; border-top:1.5px solid #000; padding-top: 5px;">
                    <strong>صدر تنظیم (President)</strong>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
