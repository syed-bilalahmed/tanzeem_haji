<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('collections')) {
    die("Access Denied.");
}

// Fetch Collections (with optional Year filter)
$year = isset($_GET['year']) ? intval($_GET['year']) : 0;
if ($year > 0) {
    $stmt = $pdo->prepare("SELECT * FROM collections WHERE YEAR(collection_date) = ? ORDER BY collection_date DESC");
    $stmt->execute([$year]);
} else {
    $stmt = $pdo->query("SELECT * FROM collections ORDER BY collection_date DESC");
}
$collections = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$collections) {
    die("No collections found for the selected year.");
}
?>
<!DOCTYPE html>
<html lang="ur" dir="ltr">
<head>
    <meta charset="UTF-8">
    <title>All Collections Print</title>
    <!-- We inline the critical CSS for print perfection -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="style.css?v=2"> 
    <script src="print_helper.js?v=1"></script>
    <style>
        body {
            background: #fff;
            color: #000;
            font-family: 'Noto Nastaliq Urdu', serif;
            margin: 0;
            padding: 0;
        }
        /* Override Bootstrap for Print */
        @media print {
            @page { size: A4 portrait; }
            .table-dark { 
                background-color: #000 !important; 
                color: #fff !important; 
                -webkit-print-color-adjust: exact; 
                print-color-adjust: exact;
            }
            .table-secondary {
                background-color: #e2e3e5 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .no-print { display: none !important; }
            html, body { margin: 0 !important; padding: 0 !important; }
            .container { max-width: 100% !important; width: 100% !important; padding: 0 !important; margin: 0 !important; }
            .print-page { page-break-after: always; break-after: page; margin: 0; padding: 0 !important; width: 100%; height: auto !important; }
            .print-page:last-child { page-break-after: avoid !important; break-after: avoid !important; }
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .print-page {
            box-sizing: border-box;
            padding: 20px 0;
            width: 100%;
            position: relative;
            border-bottom: 4px dashed #ccc; /* Separator for screen view */
            margin-bottom: 40px;
        }
        @media print {
            .print-page { border-bottom: none; margin-bottom: 0; }
        }
        
        /* Shared Report Styles */
        .report-header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }
        .report-table th, .report-table td {
            border: 1px solid #000;
            padding: 5px;
            text-align: center;
            font-size: 14px;
        }
        .report-table th {
            background-color: #f2f2f2 !important; /* Light Grey */
            color: #000 !important;              /* Black Text */
            border: 1px solid #000 !important;    /* Black border */
            -webkit-print-color-adjust: exact; 
            print-color-adjust: exact;
        }
        .double-border-left { border-left: 3px double #000 !important; }

        .footer-signatures {
            margin-top: 50px;
            display: flex;
            justify-content: space-between;
            padding: 0 50px;
            page-break-inside: avoid;
        }
    </style>
</head>
<body>
    <div class="no-print container py-2 mb-2 d-flex flex-wrap justify-content-between align-items-center gap-2 bg-light border rounded mt-2">
        <a href="collections.php" onclick="return tanzeemGoBack('collections.php', event)" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> واپس (Back)</a>
        <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary btn-sm"><i class="fas fa-print me-1"></i> پرنٹ کریں (Print All)</button>
    </div>

    <div class="container">
    <?php foreach ($collections as $data): ?>
        <div class="print-page">
            <!-- Header -->
            <div class="report-header" style="position: relative; height: 120px; display: flex; align-items: center; justify-content: center;">
                 <img src="logo.jpeg" style="width:100px; position: absolute; right: 0; top: 10px;">
                 <div style="text-align: center; width: 100%;">
                    <h1 class="report-title" style="font-size: 26px; margin-bottom: 5px;">تنظیم حضرت حاجی بہادرؒ، کوہاٹ</h1>
                 </div>
            </div>
            
            <?php 
            $col_time = strtotime($data['collection_date']);
            $month_num = date('n', $col_time);
            $urdu_months = [
                1 => 'جنوری', 2 => 'فروری', 3 => 'مارچ', 4 => 'اپریل', 
                5 => 'مئی', 6 => 'جون', 7 => 'جولائی', 8 => 'اگست', 
                9 => 'ستمبر', 10 => 'اکتوبر', 11 => 'نومبر', 12 => 'دسمبر'
            ];
            $month_name = $urdu_months[$month_num] ?? '';
            ?>
            <div style="text-align:right; margin-top:15px; font-weight:bold; font-size:16px;">
                <span>آج مورخہ: <u><?php echo date('d / m / Y', $col_time); ?></u> (ماہ <u><?php echo $month_name; ?></u>) کی آمدن کا گوشوارہ / ذیل ممبران صاحبان کی موجودگی میں کھولے گئے</span>
            </div>

            <?php 
            $denoms = [5000, 1000, 500, 100, 50, 20, 10];
            $row_darbar_total = $data['darbar_total'] > 0 ? $data['darbar_total'] : 0;
            $row_andron_total = $data['andron_total'] > 0 ? $data['andron_total'] : 0;
            $row_beron_total = $data['beron_total'] > 0 ? $data['beron_total'] : 0;

            $total_qty = 0;
            foreach ($denoms as $d) {
                $total_qty += isset($data['darbar_'.$d]) ? intval($data['darbar_'.$d]) : 0;
                $total_qty += isset($data['andron_'.$d]) ? intval($data['andron_'.$d]) : 0;
                $total_qty += isset($data['beron_'.$d]) ? intval($data['beron_'.$d]) : 0;
            }
            $is_direct_total = ($total_qty === 0);

            if ($is_direct_total):
                $final_darbar = $row_darbar_total;
                $final_andron = $row_andron_total;
                $final_beron = $row_beron_total;
                $grand_final = $final_darbar + $final_andron + $final_beron;
            ?>
                <!-- Simplified Direct Total Table Layout -->
                <table class="report-table table table-bordered text-center mt-3" dir="rtl">
                    <thead>
                        <tr>
                            <th style="width:25%; font-size:16px;">دربار معہ صندوق (Darbar)</th>
                            <th style="width:25%; font-size:16px;">مسجد اندرون (Masjid Andron)</th>
                            <th style="width:25%; font-size:16px;">مسجد بیرون (Masjid Beron)</th>
                            <th style="width:25%; font-size:16px;">ٹوٹل رقم (Total Amount)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr style="font-size: 18px; font-weight: bold; background-color: #f8f9fa;">
                            <td><?php echo number_format($final_darbar); ?>/- روپے</td>
                            <td><?php echo number_format($final_andron); ?>/- روپے</td>
                            <td><?php echo number_format($final_beron); ?>/- روپے</td>
                            <td class="table-secondary"><?php echo number_format($grand_final); ?>/- روپے</td>
                        </tr>
                    </tbody>
                </table>
                
                <!-- Grand Total Summary -->
                <div style="margin-top:20px; text-align:right; font-size:24px; font-weight:bold; padding:15px; border:2px solid #000; background-color:#f9f9f9;" dir="rtl">
                    کل میزان (Grand Total): <u><?php echo number_format($grand_final); ?></u> روپے
                </div>
            <?php else: ?>
                <!-- Table (Detailed Layout) -->
                <table class="report-table table table-bordered table-striped text-center" dir="rtl" style="margin-top:20px;">
                <thead>
                    <tr>
                        <th rowspan="2" style="width:5%; vertical-align:middle;">نمبر شمار</th>
                        <th rowspan="2" style="width:10%; vertical-align:middle;">نوٹ مالیت</th>
                        <th colspan="2" class="double-border-left">دربار معہ صندوق (Darbar)</th>
                        <th colspan="2" class="double-border-left">مسجد اندرون (Inside)</th>
                        <th colspan="2" class="double-border-left">مسجد بیرون (Outside)</th>
                        <th rowspan="2" style="width: 16%; vertical-align:middle;">ٹوٹل رقم<br>(Total)</th>
                    </tr>
                    <tr>
                        <th style="width: 7%;">تعداد</th><th class="double-border-left" style="width: 16%;">رقم</th>
                        <th style="width: 7%;">تعداد</th><th class="double-border-left" style="width: 16%;">رقم</th>
                        <th style="width: 7%;">تعداد</th><th class="double-border-left" style="width: 16%;">رقم</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $totals = ['darbar_qty'=>0, 'darbar_amt'=>0, 'andron_qty'=>0, 'andron_amt'=>0, 'beron_qty'=>0, 'beron_amt'=>0, 'cross_total'=>0];
                    
                    $calc_darbar = 0; $calc_andron = 0; $calc_beron = 0;
                    $i = 1;
                    foreach($denoms as $d): 
                        $qty_darbar = $data['darbar_'.$d] ?? 0; $amt_darbar = $qty_darbar * $d;
                        $totals['darbar_qty'] += $qty_darbar; $totals['darbar_amt'] += $amt_darbar;
                        $calc_darbar += $amt_darbar;
                        
                        $qty_andron = $data['andron_'.$d] ?? 0; $amt_andron = $qty_andron * $d;
                        $totals['andron_qty'] += $qty_andron; $totals['andron_amt'] += $amt_andron;
                        $calc_andron += $amt_andron;
                        
                        $qty_beron = $data['beron_'.$d] ?? 0; $amt_beron = $qty_beron * $d;
                        $totals['beron_qty'] += $qty_beron; $totals['beron_amt'] += $amt_beron;
                        $calc_beron += $amt_beron;
                        
                        $row_total = $amt_darbar + $amt_andron + $amt_beron;
                    ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><strong><?php echo $d; ?></strong></td>
                        <td><?php echo $qty_darbar > 0 ? $qty_darbar . ' x' : '-'; ?></td>
                        <td class="double-border-left"><?php echo $amt_darbar > 0 ? number_format($amt_darbar) : '-'; ?></td>
                        <td><?php echo $qty_andron > 0 ? $qty_andron . ' x' : '-'; ?></td>
                        <td class="double-border-left"><?php echo $amt_andron > 0 ? number_format($amt_andron) : '-'; ?></td>
                        <td><?php echo $qty_beron > 0 ? $qty_beron . ' x' : '-'; ?></td>
                        <td class="double-border-left"><?php echo $amt_beron > 0 ? number_format($amt_beron) : '-'; ?></td>
                        <td><strong><?php echo number_format($row_total); ?></strong></td>
                    </tr>
                    <?php endforeach; 
                    
                    $final_darbar = $row_darbar_total;
                    $final_andron = $row_andron_total;
                    $final_beron = $row_beron_total;
                    $grand_final = $final_darbar + $final_andron + $final_beron;

                    $misc_darbar = $final_darbar - $totals['darbar_amt'];
                    $misc_andron = $final_andron - $totals['andron_amt'];
                    $misc_beron = $final_beron - $totals['beron_amt'];
                    $misc_total = $misc_darbar + $misc_andron + $misc_beron;
                    ?>
                    
                    <?php if ($misc_total > 0): ?>
                    <tr class="table-light text-muted fw-bold" style="font-size: 0.95rem;">
                        <td colspan="2">براہِ راست / متفرق رقم (Direct / Misc)</td>
                        <td>-</td>
                        <td class="double-border-left"><?php echo $misc_darbar > 0 ? number_format($misc_darbar) : '-'; ?></td>
                        <td>-</td>
                        <td class="double-border-left"><?php echo $misc_andron > 0 ? number_format($misc_andron) : '-'; ?></td>
                        <td>-</td>
                        <td class="double-border-left"><?php echo $misc_beron > 0 ? number_format($misc_beron) : '-'; ?></td>
                        <td><?php echo number_format($misc_total); ?></td>
                    </tr>
                    <?php endif; ?>

                    <tr class="table-secondary" style="font-weight:bold;">
                         <td colspan="2">کل میزان</td>
                         <td><?php echo number_format($totals['darbar_qty']); ?></td>
                         <td class="double-border-left"><?php echo number_format($final_darbar); ?></td>
                         <td><?php echo number_format($totals['andron_qty']); ?></td>
                         <td class="double-border-left"><?php echo number_format($final_andron); ?></td>
                         <td><?php echo number_format($totals['beron_qty']); ?></td>
                         <td class="double-border-left"><?php echo number_format($final_beron); ?></td>
                         <td><?php echo number_format($grand_final); ?></td>
                    </tr>
                </tbody>
                </table>

                <!-- Grand Total box -->
                <div style="margin-top:20px; text-align:right; font-size:24px; font-weight:bold; padding:15px; border:2px solid #000; background-color:#f9f9f9;">
                    کل میزان (Grand Total): <?php echo number_format($grand_final); ?> روپے
                </div>
            <?php endif; ?>
            <!-- Present Officials / Box Opening Witnesses -->
            <?php
            $present_officials = [];
            if (!empty($data['naib_saddar'])) $present_officials[] = 'نائب صدر: ' . htmlspecialchars($data['naib_saddar']);
            if (!empty($data['general_secretary'])) $present_officials[] = 'جنرل سیکرٹری: ' . htmlspecialchars($data['general_secretary']);
            if (!empty($data['joint_secretary'])) $present_officials[] = 'جوائنٹ سیکرٹری: ' . htmlspecialchars($data['joint_secretary']);
            if (!empty($data['information_secretary'])) $present_officials[] = 'انفارمیشن سیکرٹری: ' . htmlspecialchars($data['information_secretary']);
            ?>
            <?php if(!empty($present_officials)): ?>
            <div class="mt-4 p-2 border rounded bg-light text-end" dir="rtl" style="font-size: 14px;">
                <strong>حاضر عہدیداران / نگران ممبران:</strong> <?php echo implode(' | ', $present_officials); ?>
            </div>
            <?php endif; ?>

            <!-- Dynamic Signatures of Finance Secretary and President -->
            <?php
            $sadr_name = !empty(trim($data['sadr'] ?? '')) ? trim($data['sadr']) : '';
            $finance_name = !empty(trim($data['finance_secretary'] ?? '')) ? trim($data['finance_secretary']) : '';

            if (empty($sadr_name) || empty($finance_name)) {
                try {
                    $stmt_sigs = $pdo->query("SELECT role_key, name_ur, name_en FROM signature_members WHERE member_type = 'cabinet' AND status = 'active'");
                    while ($s_row = $stmt_sigs->fetch(PDO::FETCH_ASSOC)) {
                        if ($s_row['role_key'] === 'sadr' && empty($sadr_name)) {
                            $sadr_name = $s_row['name_ur'] ?: ($s_row['name_en'] ?: 'Col Kamil Shah ( R )');
                        }
                        if ($s_row['role_key'] === 'finance' && empty($finance_name)) {
                            $finance_name = $s_row['name_ur'] ?: ($s_row['name_en'] ?: 'Syed Afiat Hussain Shah');
                        }
                    }
                } catch (Exception $e) {}
            }
            if (empty($sadr_name)) $sadr_name = 'Col Kamil Shah ( R )';
            if (empty($finance_name)) $finance_name = 'Syed Afiat Hussain Shah';
            ?>
            <div class="footer-signatures" dir="rtl" style="margin-top: 65px; display: flex; justify-content: space-between; padding: 0 40px; font-size: 16px; font-weight: bold;">
                <div style="border-top: 2px solid #000; width: 230px; text-align: center; padding-top: 6px;">
                    فنانس سیکرٹری (Finance Secretary)<br>
                    <span style="font-size: 14px; font-weight: normal;"><?php echo htmlspecialchars($finance_name); ?></span>
                </div>
                <div style="border-top: 2px solid #000; width: 230px; text-align: center; padding-top: 6px;">
                    صدر تنظیم (President)<br>
                    <span style="font-size: 14px; font-weight: normal;"><?php echo htmlspecialchars($sadr_name); ?></span>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</body>
</html>
