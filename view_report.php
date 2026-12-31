<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('collections')) {
    die("Access Denied.");
}

if (!isset($_GET['id'])) {
    die("Invalid Request");
}

$id = $_GET['id'];
$stmt = $pdo->prepare("SELECT * FROM collections WHERE id = ?");
$stmt->execute([$id]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data) {
    die("Record not found");
}

function get_row_total($data, $denom) {
    // helper to calculate total for a specific row across all 3 locs? No, usually columns are independent.
    // Actually the user wants 3 separate columns.
    return 0; // Not needed
}

?>
<!DOCTYPE html>
<html lang="ur" dir="ltr">
<head>
    <meta charset="UTF-8">
    <title>Monthly Report</title>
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
        }
        /* Override Bootstrap for Print */
        @media print {
            .table-dark { 
                background-color: #212529 !important; 
                color: #fff !important; 
                -webkit-print-color-adjust: exact; 
                print-color-adjust: exact;
            }
            .table-secondary {
                background-color: #e2e3e5 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }

        .report-header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }
        .report-title {
            font-size: 24px;
            font-weight: bold;
            margin: 0;
        }
        .report-subtitle {
            font-size: 18px;
            margin: 5px 0;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            border: 2px solid #000;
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
            padding: 5px;
            text-align: center;
            font-size: 14px;
            -webkit-print-color-adjust: exact; 
            print-color-adjust: exact;
        }
        /* Grid specific to the image provided */
        .double-border-left {
            border-left: 3px double #000 !important;
        }
        .double-border-right {
            border-right: 3px double #000 !important;
        }
        
        /* Layout for Officials lower table */
        .officials-table {
            width: 100%;
            margin-top: 20px;
            border: 2px solid #000;
        }
        .officials-table td, .officials-table th {
            border: 1px solid #000;
            padding: 8px;
            text-align: center;
        }
        
        .footer-signatures {
            margin-top: 50px;
            display: flex;
            justify-content: space-between;
            padding: 0 50px;
        }
        .footer-signatures div {
            border-top: 2px solid #000;
            width: 200px;
            text-align: center;
            padding-top: 5px;
        }
        
        /* Column Widths */
        .col-sno { width: 5%; }
        .col-denom { width: 10%; }
        .col-qty { width: 10%; }
        .col-amt { width: 15%; }
        
        @media print {
            @page { size: A4 portrait; margin: 10mm 12mm; }
            .btn, .no-print { display: none !important; }
            .container { padding: 0 !important; margin: 0 !important; max-width: 100% !important; width: 100% !important; }
            html, body { margin: 0 !important; padding: 0 !important; }
            .footer-signatures { margin-top: 45px !important; }
        }
    </style>
</head>
<body>
    <div class="container">
        
        <div class="no-print d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 mt-2">
            <a href="collections.php" onclick="return tanzeemGoBack('collections.php', event)" class="btn btn-secondary"><i class="fas fa-arrow-left me-1"></i> واپس جائیں (Back)</a>
            <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary"><i class="fas fa-print me-1"></i> پرنٹ کریں (Print)</button>
        </div>

        <!-- Header from Image -->
        <div class="report-header" style="position: relative; height: 120px; display: flex; align-items: center; justify-content: center;">
             <img src="logo.jpeg" style="width:100px; position: absolute; right: 0; top: 10px;">
             
             <div style="text-align: center; width: 100%;">
                <?php 
                $col_time = strtotime($data['collection_date']);
                $year = date('Y', $col_time);
                $month_num = date('n', $col_time);
                
                $urdu_months = [
                    1 => 'جنوری', 2 => 'فروری', 3 => 'مارچ', 4 => 'اپریل', 
                    5 => 'مئی', 6 => 'جون', 7 => 'جولائی', 8 => 'اگست', 
                    9 => 'ستمبر', 10 => 'اکتوبر', 11 => 'نومبر', 12 => 'دسمبر'
                ];
                $month_name = $urdu_months[$month_num];
                ?>
                <h1 class="report-title" style="font-size: 26px; margin-bottom: 5px;">تنظیم حضرت حاجی بہادرؒ، کوہاٹ (سال <?php echo $year; ?>)</h1>
             </div>
        </div>
        <div style="text-align:right; margin-top:15px; font-weight:bold; font-size:16px;">
            <span>آج مورخہ: <u><?php echo date('d / m / Y', $col_time); ?></u> (ماہ <?php echo $month_name; ?>) کی آمدن کا گوشوارہ / ذیل ممبران صاحبان کی موجودگی میں کھولے گئے</span>
        </div>

        <?php
        $denoms = [5000, 1000, 500, 100, 50, 20, 10];
        $total_qty = 0;
        foreach ($denoms as $d) {
            $total_qty += ($data['darbar_'.$d] ?? 0);
            $total_qty += ($data['andron_'.$d] ?? 0);
            $total_qty += ($data['beron_'.$d] ?? 0);
        }
        $is_direct_total = ($total_qty === 0);

        // Pre-calculate final totals for direct total fallback
        $row_darbar_total = $data['darbar_total'] > 0 ? $data['darbar_total'] : 0;
        $row_andron_total = $data['andron_total'] > 0 ? $data['andron_total'] : 0;
        $row_beron_total = $data['beron_total'] > 0 ? $data['beron_total'] : 0;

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
            <!-- Main Data Table (Detailed Layout) -->
            <table class="report-table table table-bordered text-center" dir="rtl">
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
                        <th style="width: 7%;">تعداد</th>
                        <th class="double-border-left" style="width: 16%;">رقم</th>
                        <th style="width: 7%;">تعداد</th>
                        <th class="double-border-left" style="width: 16%;">رقم</th>
                        <th style="width: 7%;">تعداد</th>
                        <th class="double-border-left" style="width: 16%;">رقم</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $totals = [
                        'darbar_qty' => 0, 'darbar_amt' => 0,
                        'andron_qty' => 0, 'andron_amt' => 0,
                        'beron_qty' => 0, 'beron_amt' => 0,
                        'cross_total' => 0
                    ];
                    
                    $i = 1;
                    foreach($denoms as $d): 
                        $qty_darbar = $data['darbar_'.$d];
                        $amt_darbar = $qty_darbar * $d;
                        $totals['darbar_qty'] += $qty_darbar;
                        $totals['darbar_amt'] += $amt_darbar;
                        
                        $qty_andron = $data['andron_'.$d];
                        $amt_andron = $qty_andron * $d;
                        $totals['andron_qty'] += $qty_andron;
                        $totals['andron_amt'] += $amt_andron;
                        
                        $qty_beron = $data['beron_'.$d];
                        $amt_beron = $qty_beron * $d;
                        $totals['beron_qty'] += $qty_beron;
                        $totals['beron_amt'] += $amt_beron;
                        
                        $row_total = $amt_darbar + $amt_andron + $amt_beron;
                        $totals['cross_total'] += $row_total;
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
            
            <!-- Grand Total Summary -->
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
</body>
</html>
