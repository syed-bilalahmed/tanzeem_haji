<?php
include __DIR__ . '/config.php';
include_once __DIR__ . '/auth_session.php';
require_once __DIR__ . '/access_helper.php';

if (!has_permission('collections')) {
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view collections summary report.</div>");
}

$urdu_months = [
    1 => 'جنوری', 2 => 'فروری', 3 => 'مارچ', 4 => 'اپریل',
    5 => 'مئی', 6 => 'جون', 7 => 'جولائی', 8 => 'اگست',
    9 => 'ستمبر', 10 => 'اکتوبر', 11 => 'نومبر', 12 => 'دسمبر'
];

$stmt = $pdo->query("SELECT * FROM collections ORDER BY collection_date ASC");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$availableYears = [];
foreach ($rows as $row) {
    $availableYears[] = (int)date('Y', strtotime($row['collection_date']));
}

if (!empty($availableYears)) {
    $minYear = min($availableYears);
    $maxYear = max($availableYears);
} else {
    $minYear = (int)date('Y');
    $maxYear = (int)date('Y');
}

$startYear = isset($_GET['start_year']) ? (int)$_GET['start_year'] : $minYear;
$startMonth = isset($_GET['start_month']) ? (int)$_GET['start_month'] : 1;
$endYear = isset($_GET['end_year']) ? (int)$_GET['end_year'] : $maxYear;
$endMonth = isset($_GET['end_month']) ? (int)$_GET['end_month'] : 12;

if ($startYear < $minYear) $startYear = $minYear;
if ($startYear > $maxYear) $startYear = $maxYear;
if ($endYear < $minYear) $endYear = $minYear;
if ($endYear > $maxYear) $endYear = $maxYear;

if ($startMonth < 1) $startMonth = 1;
if ($startMonth > 12) $startMonth = 12;
if ($endMonth < 1) $endMonth = 1;
if ($endMonth > 12) $endMonth = 12;

$startDateStr = sprintf('%04d-%02d-01', $startYear, $startMonth);
$endDateStr   = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $endYear, $endMonth)));

$years = [];

foreach ($rows as $row) {
    $c_date = $row['collection_date'];

    if ($c_date < $startDateStr || $c_date > $endDateStr) {
        continue;
    }

    $year = (int)date('Y', strtotime($c_date));

    $darbar_calc = (($row['darbar_5000'] ?? 0) * 5000) + (($row['darbar_1000'] ?? 0) * 1000) + (($row['darbar_500'] ?? 0) * 500) + (($row['darbar_100'] ?? 0) * 100) + (($row['darbar_50'] ?? 0) * 50) + (($row['darbar_20'] ?? 0) * 20) + (($row['darbar_10'] ?? 0) * 10);
    $andron_calc = (($row['andron_5000'] ?? 0) * 5000) + (($row['andron_1000'] ?? 0) * 1000) + (($row['andron_500'] ?? 0) * 500) + (($row['andron_100'] ?? 0) * 100) + (($row['andron_50'] ?? 0) * 50) + (($row['andron_20'] ?? 0) * 20) + (($row['andron_10'] ?? 0) * 10);
    $beron_calc = (($row['beron_5000'] ?? 0) * 5000) + (($row['beron_1000'] ?? 0) * 1000) + (($row['beron_500'] ?? 0) * 500) + (($row['beron_100'] ?? 0) * 100) + (($row['beron_50'] ?? 0) * 50) + (($row['beron_20'] ?? 0) * 20) + (($row['beron_10'] ?? 0) * 10);

    // Use manual totals when denomination-based totals are missing.
    $darbar = ($darbar_calc > 0) ? $darbar_calc : (float)($row['darbar_total'] ?? 0);
    $andron = ($andron_calc > 0) ? $andron_calc : (float)($row['andron_total'] ?? 0);
    $beron = ($beron_calc > 0) ? $beron_calc : (float)($row['beron_total'] ?? 0);

    if (!isset($years[$year])) {
        $years[$year] = [
            'records' => 0,
            'darbar' => 0,
            'andron' => 0,
            'beron' => 0,
            'total' => 0,
        ];
    }

    $years[$year]['records']++;
    $years[$year]['darbar'] += $darbar;
    $years[$year]['andron'] += $andron;
    $years[$year]['beron'] += $beron;
    $years[$year]['total'] += ($darbar + $andron + $beron);
}

ksort($years);

$grandRecords = 0;
$grandDarbar = 0;
$grandAndron = 0;
$grandBeron = 0;
$grandTotal = 0;
?>
<!DOCTYPE html>
<html lang="ur" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سالانہ خلاصہ چندہ رپورٹ (Collections Summary)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&family=Outfit:wght@500;700;800&display=swap" rel="stylesheet">
    <script src="print_helper.js?v=1"></script>
    <style>
        @font-face {
            font-family: 'Jameel Noori Nastaleeq';
            src: local('Jameel Noori Nastaleeq'), local('Jameel Noori Nastaliq');
        }
        body {
            font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', serif;
            background: #f8fafc;
            color: #0f172a;
            padding: 20px;
        }
        .main-card {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.05);
            padding: 28px;
            max-width: 1050px;
            margin: 0 auto;
        }
        
        /* Modern Header Banner */
        .report-header {
            border-bottom: 2.5px solid #0f172a;
            padding-bottom: 16px;
            margin-bottom: 24px;
            position: relative;
        }
        .report-header img.logo {
            width: 85px;
            height: 85px;
            object-fit: contain;
        }
        .header-title {
            font-size: 26px;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 4px;
        }
        .header-subtitle {
            font-size: 17px;
            font-weight: 700;
            color: #0284c7;
        }
        .header-badge {
            display: inline-block;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            padding: 4px 14px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 700;
            color: #334155;
            margin-top: 6px;
        }

        /* KPI Summary Cards */
        .kpi-card {
            border-radius: 12px;
            padding: 16px;
            color: #fff;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
        }

        /* High-Contrast Table Styling */
        .summary-table {
            border-collapse: collapse !important;
            width: 100%;
            margin-top: 10px;
        }
        .summary-table th,
        .summary-table td {
            border: 1.2px solid #0f172a !important;
            padding: 10px 12px;
            vertical-align: middle;
            text-align: center;
            font-size: 15px;
        }
        .summary-table thead th {
            background-color: #1e293b !important;
            color: #ffffff !important;
            font-size: 15px;
            font-weight: 700;
        }
        .summary-table tfoot td {
            background-color: #e2e8f0 !important;
            color: #0f172a !important;
            font-weight: 900;
            font-size: 16px;
        }

        /* Hero Grand Total Box */
        .hero-total-box {
            border: 2px solid #0f172a;
            border-radius: 12px;
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            padding: 16px 24px;
            margin-top: 24px;
            text-align: center;
        }

        /* Signatures */
        .footer-signatures {
            margin-top: 65px;
            display: flex;
            justify-content: space-between;
            padding: 0 40px;
            font-weight: bold;
            font-size: 15px;
        }
        .footer-signatures div {
            border-top: 2px solid #0f172a;
            width: 220px;
            text-align: center;
            padding-top: 6px;
        }

        /* Print Media Overrides */
        @media print {
            @page {
                size: A4 portrait;
                margin: 10mm 12mm;
            }
            .no-print { display: none !important; }
            body {
                background: #fff !important;
                padding: 0 !important;
                font-size: 11pt !important;
            }
            .main-card {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                max-width: 100% !important;
            }
            .summary-table th, .summary-table td {
                padding: 7px 8px !important;
                font-size: 11pt !important;
            }
            .summary-table thead th {
                background-color: #f1f5f9 !important;
                color: #000 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .summary-table tfoot td {
                background-color: #e2e8f0 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .kpi-card {
                border: 1px solid #000 !important;
                color: #000 !important;
                background: #fff !important;
                box-shadow: none !important;
            }
            .footer-signatures {
                margin-top: 65px !important;
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>
<body>

    <!-- Screen Filter Form Bar (No Print) -->
    <div class="no-print max-w-1050 mx-auto mb-4" style="max-width:1050px;">
        <div class="card border-0 shadow-sm p-3" style="border-radius: 12px; background: #ffffff;">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3" dir="rtl">
                <div class="d-flex align-items-center gap-2">
                    <a href="collections.php" onclick="return tanzeemGoBack('collections.php', event)" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-right me-1"></i> واپس (Back)</a>
                    <h5 class="mb-0 fw-bold text-dark"><i class="fas fa-filter text-primary me-1"></i> مدت منتخب کریں (Filter Range):</h5>
                </div>
                <form method="get" class="d-flex flex-wrap align-items-center gap-2 mb-0">
                    <div class="d-flex align-items-center gap-1">
                        <span class="small fw-bold">از (From):</span>
                        <select name="start_month" class="form-select form-select-sm" style="width:100px;">
                            <?php foreach ($urdu_months as $m_num => $m_name): ?>
                                <option value="<?php echo $m_num; ?>" <?php echo ($startMonth === $m_num) ? 'selected' : ''; ?>><?php echo $m_name; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="start_year" class="form-select form-select-sm" style="width:85px; font-family:'Outfit';">
                            <?php for ($y = $minYear; $y <= $maxYear; $y++): ?>
                                <option value="<?php echo $y; ?>" <?php echo ($startYear === $y) ? 'selected' : ''; ?>><?php echo $y; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="d-flex align-items-center gap-1 ms-2">
                        <span class="small fw-bold">تا (To):</span>
                        <select name="end_month" class="form-select form-select-sm" style="width:100px;">
                            <?php foreach ($urdu_months as $m_num => $m_name): ?>
                                <option value="<?php echo $m_num; ?>" <?php echo ($endMonth === $m_num) ? 'selected' : ''; ?>><?php echo $m_name; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="end_year" class="form-select form-select-sm" style="width:85px; font-family:'Outfit';">
                            <?php for ($y = $minYear; $y <= $maxYear; $y++): ?>
                                <option value="<?php echo $y; ?>" <?php echo ($endYear === $y) ? 'selected' : ''; ?>><?php echo $y; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-sm btn-dark px-3 me-2"><i class="fas fa-search me-1"></i> فلٹر کریں</button>
                    <button type="button" class="btn btn-sm btn-primary px-3" onclick="tanzeemPrintCurrentPage()"><i class="fas fa-print me-1"></i> پرنٹ کریں</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Printable Main Report Card -->
    <div class="main-card">
        
        <!-- Header Banner -->
        <div class="report-header d-flex justify-content-between align-items-center">
            <img src="logo.jpeg" alt="Logo" class="logo">
            <div class="text-center flex-grow-1 px-3">
                <h1 class="header-title">تنظیم حضرت حاجی بہادرؒ، کوہاٹ</h1>
                <div class="header-subtitle">چندہ کی سالانہ خلاصہ رپورٹ (Collections Summary Report)</div>
                <div class="header-badge">
                    <i class="fas fa-calendar-alt me-1"></i>مدت: <?php echo $urdu_months[$startMonth] . " " . $startYear; ?> تا <?php echo $urdu_months[$endMonth] . " " . $endYear; ?>
                </div>
            </div>
            <div style="width: 85px;"></div>
        </div>

        <!-- Calculate Totals upfront for KPI Cards -->
        <?php 
        $tempRecords = 0; $tempDarbar = 0; $tempAndron = 0; $tempBeron = 0; $tempTotal = 0;
        foreach ($years as $d) {
            $tempRecords += (int)$d['records'];
            $tempDarbar  += (float)$d['darbar'];
            $tempAndron  += (float)$d['andron'];
            $tempBeron   += (float)$d['beron'];
            $tempTotal   += (float)$d['total'];
        }
        ?>

        <!-- KPI Cards Grid -->
        <div class="row g-3 mb-4 no-print">
            <div class="col-md-3">
                <div class="kpi-card" style="background: linear-gradient(135deg, #059669 0%, #10b981 100%);">
                    <div class="small fw-bold opacity-75 mb-1">دربار معہ صندوق</div>
                    <div class="fs-4 fw-bold font-monospace" style="font-family:'Outfit';">Rs <?php echo number_format($tempDarbar); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="kpi-card" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);">
                    <div class="small fw-bold opacity-75 mb-1">مسجد اندرون فنڈ</div>
                    <div class="fs-4 fw-bold font-monospace" style="font-family:'Outfit';">Rs <?php echo number_format($tempAndron); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="kpi-card" style="background: linear-gradient(135deg, #d97706 0%, #f59e0b 100%);">
                    <div class="small fw-bold opacity-75 mb-1">مسجد بیرون فنڈ</div>
                    <div class="fs-4 fw-bold font-monospace" style="font-family:'Outfit';">Rs <?php echo number_format($tempBeron); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="kpi-card" style="background: linear-gradient(135deg, #0f172a 0%, #334155 100%);">
                    <div class="small fw-bold opacity-75 text-warning mb-1">کل میزان چندہ</div>
                    <div class="fs-4 fw-bold font-monospace text-warning" style="font-family:'Outfit';">Rs <?php echo number_format($tempTotal); ?></div>
                </div>
            </div>
        </div>

        <!-- Data Table -->
        <table class="summary-table">
            <thead>
                <tr>
                    <th width="15%">سال (Year)</th>
                    <th width="15%">کل اینٹریز (Entries)</th>
                    <th width="20%">دربار معہ صندوق (Darbar)</th>
                    <th width="20%">مسجد اندرون (Inside)</th>
                    <th width="20%">مسجد بیرون (Outside)</th>
                    <th width="20%">کل چندہ (Year Total)</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($years)): ?>
                    <tr>
                        <td colspan="6" class="py-4 text-muted">اس مدت کا کوئی چندہ ریکارڈ موجود نہیں (No records found)</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($years as $year => $d): ?>
                        <?php
                        $grandRecords += (int)$d['records'];
                        $grandDarbar  += (float)$d['darbar'];
                        $grandAndron  += (float)$d['andron'];
                        $grandBeron   += (float)$d['beron'];
                        $grandTotal   += (float)$d['total'];
                        ?>
                        <tr>
                            <td class="fw-bold" style="font-family:'Outfit'; font-size:16px;">
                                <?php echo htmlspecialchars((string)$year, ENT_QUOTES, 'UTF-8'); ?>
                            </td>
                            <td style="font-family:'Outfit';"><?php echo number_format((float)$d['records']); ?></td>
                            <td style="font-family:'Outfit';"><?php echo number_format((float)$d['darbar']); ?></td>
                            <td style="font-family:'Outfit';"><?php echo number_format((float)$d['andron']); ?></td>
                            <td style="font-family:'Outfit';"><?php echo number_format((float)$d['beron']); ?></td>
                            <td class="fw-bold" style="font-family:'Outfit'; background-color:#f8fafc;"><?php echo number_format((float)$d['total']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td class="fw-bold">کُل میزان (Totals)</td>
                    <td style="font-family:'Outfit';"><?php echo number_format($grandRecords); ?></td>
                    <td style="font-family:'Outfit';"><?php echo number_format($grandDarbar); ?></td>
                    <td style="font-family:'Outfit';"><?php echo number_format($grandAndron); ?></td>
                    <td style="font-family:'Outfit';"><?php echo number_format($grandBeron); ?></td>
                    <td style="font-family:'Outfit'; font-size:17px; background-color:#e2e8f0 !important;"><?php echo number_format($grandTotal); ?></td>
                </tr>
            </tfoot>
        </table>

        <!-- Hero Grand Total Summary Box -->
        <div class="hero-total-box d-flex justify-content-between align-items-center">
            <span class="fs-5 fw-bold text-dark">مجموعی کل چندہ (Grand Total Collections):</span>
            <span class="fs-3 fw-bold text-primary font-monospace" style="font-family:'Outfit';">Rs <?php echo number_format($grandTotal); ?>/- روپے</span>
        </div>

        <!-- Signatures Block -->
        <?php
        $sadr_name = 'Col Kamil Shah ( R )';
        $finance_name = 'Syed Afiat Hussain Shah';
        try {
            $stmt_sigs = $pdo->query("SELECT role_key, name_ur, name_en FROM signature_members WHERE member_type = 'cabinet' AND status = 'active'");
            while ($s_row = $stmt_sigs->fetch(PDO::FETCH_ASSOC)) {
                if ($s_row['role_key'] === 'sadr') {
                    $sadr_name = $s_row['name_ur'] ?: ($s_row['name_en'] ?: $sadr_name);
                }
                if ($s_row['role_key'] === 'finance') {
                    $finance_name = $s_row['name_ur'] ?: ($s_row['name_en'] ?: $finance_name);
                }
            }
        } catch (Exception $e) {}
        ?>
        <div class="footer-signatures" dir="rtl">
            <div>
                فنانس سیکرٹری (Finance Secretary)<br>
                <span style="font-size: 13px; font-weight: normal;"><?php echo htmlspecialchars($finance_name); ?></span>
            </div>
            <div>
                صدر تنظیم (President)<br>
                <span style="font-size: 13px; font-weight: normal;"><?php echo htmlspecialchars($sadr_name); ?></span>
            </div>
        </div>

    </div>

</body>
</html>
