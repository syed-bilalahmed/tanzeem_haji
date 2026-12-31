<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('collections')) { 
    die("Access Denied."); 
}

$blank_mode = isset($_REQUEST['blank_mode']) ? intval($_REQUEST['blank_mode']) : 0;

$collection_date = isset($_POST['collection_date']) ? $_POST['collection_date'] : '';
$year = '';
$month_name = '';
$formatted_date = '';

if ($blank_mode === 0 && !empty($collection_date)) {
    $time = strtotime($collection_date);
    $year = date('Y', $time);
    $month_num = date('n', $time);
    
    $urdu_months = [
        1 => 'جنوری', 2 => 'فروری', 3 => 'مارچ', 4 => 'اپریل', 
        5 => 'مئی', 6 => 'جون', 7 => 'جولائی', 8 => 'اگست', 
        9 => 'ستمبر', 10 => 'اکتوبر', 11 => 'نومبر', 12 => 'دسمبر'
    ];
    $month_name = isset($urdu_months[$month_num]) ? $urdu_months[$month_num] : '';
    $formatted_date = date('d / m / Y', $time);
} else {
    $year = date('Y'); // fallback or current
}

// Fetch posted officials
$naib_saddar = isset($_POST['naib_saddar']) ? trim($_POST['naib_saddar']) : '';
$general_secretary = isset($_POST['general_secretary']) ? trim($_POST['general_secretary']) : '';
$joint_secretary = isset($_POST['joint_secretary']) ? trim($_POST['joint_secretary']) : '';
$information_secretary = isset($_POST['information_secretary']) ? trim($_POST['information_secretary']) : '';
?>
<!DOCTYPE html>
<html lang="ur" dir="ltr">
<head>
    <meta charset="UTF-8">
    <title><?php echo ($blank_mode === 1) ? 'خالی چندہ رسید' : 'مینوئل چندہ رسید'; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=2"> 
    <script src="print_helper.js?v=1"></script>
    <style>
        @font-face {
            font-family: 'Jameel Noori Nastaleeq';
            src: local('Jameel Noori Nastaleeq'), local('Jameel Noori Nastaliq');
        }
        body {
            background: #fff;
            color: #000;
            font-family: 'Jameel Noori Nastaleeq', 'Jameel Noori Nastaliq', 'Noto Nastaliq Urdu', 'Urdu Typesetting', serif;
        }

        /* Print Styles */
        @media print {
            @page {
                size: A4 portrait;
                margin: 6mm 8mm;
            }
            .no-print { display: none !important; }
            html, body {
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                background: #fff !important;
                font-size: 12pt !important;
                font-family: 'Jameel Noori Nastaleeq', 'Jameel Noori Nastaliq', 'Noto Nastaliq Urdu', 'Urdu Typesetting', serif !important;
            }
            .container, .container-fluid {
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                page-break-inside: avoid !important;
            }
            .report-header {
                height: 85px !important;
                margin-bottom: 12px !important;
                padding-bottom: 6px !important;
            }
            .report-header img {
                width: 80px !important;
                top: 0 !important;
            }
            .report-title {
                font-size: 22pt !important;
                font-weight: bold !important;
            }
            /* Row height optimized so pen handwriting fits comfortably in cells */
            .report-table th, .report-table td {
                padding: 6px 8px !important;
                font-size: 13pt !important;
                height: 32px !important;
                vertical-align: middle !important;
            }
            .officials-table td, .officials-table th {
                padding: 5px 8px !important;
                font-size: 12pt !important;
                height: 30px !important;
                vertical-align: middle !important;
            }
            .officials-table {
                margin-top: 15px !important;
            }
            .footer-signatures {
                margin-top: 50px !important;
                font-size: 14pt !important;
                font-weight: bold !important;
                page-break-inside: avoid !important;
            }
            .grand-total-box {
                margin-top: 15px !important;
                font-size: 16pt !important;
                padding: 10px 15px !important;
            }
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
            margin-bottom: 15px;
            border-bottom: 2px solid #000;
            padding-bottom: 8px;
        }
        .report-title {
            font-size: 26px;
            font-weight: bold;
            margin: 0;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            border: 2px solid #000;
        }
        .report-table th, .report-table td {
            border: 1px solid #000;
            padding: 7px 8px;
            text-align: center;
            font-size: 16px;
            height: 34px;
            vertical-align: middle;
        }
        .report-table th {
            background-color: #f2f2f2 !important;
            color: #000 !important;
            border: 1px solid #000 !important;
            -webkit-print-color-adjust: exact; 
            print-color-adjust: exact;
        }
        .double-border-left {
            border-left: 3px double #000 !important;
        }
        .officials-table {
            width: 100%;
            margin-top: 20px;
            border: 2px solid #000;
        }
        .officials-table td, .officials-table th {
            border: 1px solid #000;
            padding: 7px;
            text-align: center;
            font-size: 15px;
            height: 32px;
            vertical-align: middle;
        }
        .footer-signatures {
            margin-top: 55px;
            display: flex;
            justify-content: space-between;
            padding: 0 40px;
            font-size: 17px;
            font-weight: bold;
        }
        .footer-signatures div {
            border-top: 2px solid #000;
            width: 200px;
            text-align: center;
            padding-top: 5px;
        }
        .underline-input {
            border-bottom: 1px dashed #000;
            display: inline-block;
            min-width: 120px;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="container py-3">
        <!-- Back and Print Buttons (no-print) -->
        <div class="no-print d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <a href="print_collection_manual.php" onclick="return tanzeemGoBack('print_collection_manual.php', event)" class="btn btn-secondary"><i class="fas fa-arrow-left me-1"></i> واپس جائیں (Back)</a>
            <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary btn-lg"><i class="fas fa-print me-1"></i> پرنٹ کریں (Print)</button>
        </div>

        <!-- Header -->
        <div class="report-header style-header" style="position: relative; height: 120px; display: flex; align-items: center; justify-content: center;">
             <img src="logo.jpeg" style="width:100px; position: absolute; right: 0; top: 10px;">
             <div style="text-align: center; width: 100%;">
                <h1 class="report-title">
                    تنظیم حضرت حاجی بہادرؒ، کوہاٹ 
                    <?php if ($blank_mode === 0): ?>
                        (سال <?php echo $year; ?>)
                    <?php else: ?>
                        (سال ____________)
                    <?php endif; ?>
                </h1>
             </div>
        </div>

        <!-- Date Header -->
        <div style="text-align:right; margin-top:15px; font-weight:bold; font-size:16px;" dir="rtl">
            <?php if ($blank_mode === 1): ?>
                <span>آج مورخہ: <span class="underline-input" style="min-width: 150px;">&nbsp;</span> (ماہ <span class="underline-input" style="min-width: 100px;">&nbsp;</span>) کی آمدن کا گوشوارہ / ذیل ممبران صاحبان کی موجودگی میں کھولے گئے</span>
            <?php else: ?>
                <span>آج مورخہ: <u><?php echo $formatted_date; ?></u> (ماہ <u><?php echo $month_name; ?></u>) کی آمدن کا گوشوارہ / ذیل ممبران صاحبان کی موجودگی میں کھولے گئے</span>
            <?php endif; ?>
        </div>

        <?php
        $denoms = [5000, 1000, 500, 100, 50, 20, 10];
        $total_qty = 0;
        if ($blank_mode === 0) {
            foreach ($denoms as $d) {
                $total_qty += isset($_POST['darbar_'.$d]) ? intval($_POST['darbar_'.$d]) : 0;
                $total_qty += isset($_POST['andron_'.$d]) ? intval($_POST['andron_'.$d]) : 0;
                $total_qty += isset($_POST['beron_'.$d]) ? intval($_POST['beron_'.$d]) : 0;
            }
        }
        $is_direct_total = ($blank_mode === 0 && $total_qty === 0);

        // Pre-calculate totals
        $row_darbar_total = isset($_POST['darbar_total']) ? floatval($_POST['darbar_total']) : 0;
        $row_andron_total = isset($_POST['andron_total']) ? floatval($_POST['andron_total']) : 0;
        $row_beron_total = isset($_POST['beron_total']) ? floatval($_POST['beron_total']) : 0;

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
            
            <!-- Grand Total box -->
            <div class="grand-total-box" style="margin-top:12px; text-align:right; font-size:18px; font-weight:bold; padding:8px 12px; border:2px solid #000; background-color:#f9f9f9;" dir="rtl">
                کل میزان (Grand Total): <u><?php echo number_format($grand_final); ?></u> روپے
            </div>
        <?php else: ?>
            <!-- Table -->
            <table class="report-table table table-bordered text-center mt-3" dir="rtl">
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
                        if ($blank_mode === 1) {
                            $qty_darbar_str = '';
                            $amt_darbar_str = '';
                            $qty_andron_str = '';
                            $amt_andron_str = '';
                            $qty_beron_str = '';
                            $amt_beron_str = '';
                            $row_total_str = '';
                        } else {
                            $qty_darbar = isset($_POST['darbar_'.$d]) ? intval($_POST['darbar_'.$d]) : 0;
                            $amt_darbar = $qty_darbar * $d;
                            $totals['darbar_qty'] += $qty_darbar;
                            $totals['darbar_amt'] += $amt_darbar;
                            
                            $qty_andron = isset($_POST['andron_'.$d]) ? intval($_POST['andron_'.$d]) : 0;
                            $amt_andron = $qty_andron * $d;
                            $totals['andron_qty'] += $qty_andron;
                            $totals['andron_amt'] += $amt_andron;
                            
                            $qty_beron = isset($_POST['beron_'.$d]) ? intval($_POST['beron_'.$d]) : 0;
                            $amt_beron = $qty_beron * $d;
                            $totals['beron_qty'] += $qty_beron;
                            $totals['beron_amt'] += $amt_beron;
                            
                            $row_total = $amt_darbar + $amt_andron + $amt_beron;
                            $totals['cross_total'] += $row_total;

                            $qty_darbar_str = $qty_darbar > 0 ? $qty_darbar . ' x' : '-';
                            $amt_darbar_str = $amt_darbar > 0 ? number_format($amt_darbar) : '-';
                            $qty_andron_str = $qty_andron > 0 ? $qty_andron . ' x' : '-';
                            $amt_andron_str = $amt_andron > 0 ? number_format($amt_andron) : '-';
                            $qty_beron_str = $qty_beron > 0 ? $qty_beron . ' x' : '-';
                            $amt_beron_str = $amt_beron > 0 ? number_format($amt_beron) : '-';
                            $row_total_str = number_format($row_total);
                        }
                    ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><strong><?php echo $d; ?></strong></td>
                        <td><?php echo $qty_darbar_str; ?></td>
                        <td class="double-border-left"><?php echo $amt_darbar_str; ?></td>
                        <td><?php echo $qty_andron_str; ?></td>
                        <td class="double-border-left"><?php echo $amt_andron_str; ?></td>
                        <td><?php echo $qty_beron_str; ?></td>
                        <td class="double-border-left"><?php echo $amt_beron_str; ?></td>
                        <td><strong><?php echo $row_total_str; ?></strong></td>
                    </tr>
                    <?php endforeach; 
                    
                    if ($blank_mode === 1) {
                        $final_darbar_str = '';
                        $final_andron_str = '';
                        $final_beron_str = '';
                        $grand_final_str = '';
                        $darbar_qty_str = '';
                        $andron_qty_str = '';
                        $beron_qty_str = '';
                    } else {
                        $final_darbar = $row_darbar_total;
                        $final_andron = $row_andron_total;
                        $final_beron = $row_beron_total;
                        $grand_final = $final_darbar + $final_andron + $final_beron;

                        $misc_darbar = $final_darbar - $totals['darbar_amt'];
                        $misc_andron = $final_andron - $totals['andron_amt'];
                        $misc_beron = $final_beron - $totals['beron_amt'];
                        $misc_total = $misc_darbar + $misc_andron + $misc_beron;

                        $darbar_qty_str = number_format($totals['darbar_qty']);
                        $andron_qty_str = number_format($totals['andron_qty']);
                        $beron_qty_str = number_format($totals['beron_qty']);

                        $final_darbar_str = number_format($final_darbar);
                        $final_andron_str = number_format($final_andron);
                        $final_beron_str = number_format($final_beron);
                        $grand_final_str = number_format($grand_final);
                    }
                    ?>
                    
                    <?php if ($blank_mode === 0 && $misc_total > 0): ?>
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

                    <tr class="table-secondary fw-bold">
                        <td colspan="2">کل میزان</td>
                        <td><?php echo $darbar_qty_str; ?></td>
                        <td class="double-border-left"><?php echo $final_darbar_str; ?></td>
                        <td><?php echo $andron_qty_str; ?></td>
                        <td class="double-border-left"><?php echo $final_andron_str; ?></td>
                        <td><?php echo $beron_qty_str; ?></td>
                        <td class="double-border-left"><?php echo $final_beron_str; ?></td>
                        <td><?php echo $grand_final_str; ?></td>
                    </tr>
                </tbody>
            </table>

            <!-- Grand Total box -->
            <div class="grand-total-box" style="margin-top:12px; text-align:right; font-size:18px; font-weight:bold; padding:8px 12px; border:2px solid #000; background-color:#f9f9f9;" dir="rtl">
                <?php if ($blank_mode === 1): ?>
                    <span>کل میزان (Grand Total): <span class="underline-input" style="min-width: 250px;">&nbsp;</span> روپے</span>
                <?php else: ?>
                    <span>کل میزان (Grand Total): <u><?php echo $grand_final_str; ?></u> روپے</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Present Officials / Box Opening Witnesses -->
        <?php
        $present_officials = [];
        if (!empty($_POST['naib_saddar'])) $present_officials[] = 'نائب صدر: ' . htmlspecialchars(trim($_POST['naib_saddar']));
        if (!empty($_POST['general_secretary'])) $present_officials[] = 'جنرل سیکرٹری: ' . htmlspecialchars(trim($_POST['general_secretary']));
        if (!empty($_POST['joint_secretary'])) $present_officials[] = 'جوائنٹ سیکرٹری: ' . htmlspecialchars(trim($_POST['joint_secretary']));
        if (!empty($_POST['information_secretary'])) $present_officials[] = 'انفارمیشن سیکرٹری: ' . htmlspecialchars(trim($_POST['information_secretary']));
        ?>
        <?php if(!empty($present_officials)): ?>
        <div class="mt-4 p-2 border rounded bg-light text-end" dir="rtl" style="font-size: 14px;">
            <strong>حاضر عہدیداران / نگران ممبران:</strong> <?php echo implode(' | ', $present_officials); ?>
        </div>
        <?php endif; ?>

        <!-- Signatures of Finance Secretary and President -->
        <?php
        // Fetch dynamic signature names if not provided in POST
        $sadr_name = isset($_POST['sadr']) && !empty(trim($_POST['sadr'])) ? trim($_POST['sadr']) : '';
        $finance_name = isset($_POST['finance']) && !empty(trim($_POST['finance'])) ? trim($_POST['finance']) : '';
        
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
        <div class="footer-signatures" dir="rtl" style="margin-top: 75px; display: flex; justify-content: space-between; padding: 0 40px; font-size: 16px; font-weight: bold;">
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
