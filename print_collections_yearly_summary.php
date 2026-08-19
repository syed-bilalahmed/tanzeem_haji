<?php
include __DIR__ . '/config.php';
include_once __DIR__ . '/auth_session.php';
require_once __DIR__ . '/access_helper.php';

if (!has_permission('collections')) {
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view collections summary report.</div>");
}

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
$endYear = isset($_GET['end_year']) ? (int)$_GET['end_year'] : $maxYear;

if ($startYear < $minYear) $startYear = $minYear;
if ($startYear > $maxYear) $startYear = $maxYear;
if ($endYear < $minYear) $endYear = $minYear;
if ($endYear > $maxYear) $endYear = $maxYear;
if ($endYear < $startYear) $endYear = $startYear;

$years = [];

foreach ($rows as $row) {
    $year = (int)date('Y', strtotime($row['collection_date']));

    if ($year < $startYear || $year > $endYear) {
        continue;
    }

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
    <title>All Years Collections Summary</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #fff;
            color: #000;
            padding: 16px;
        }
        .report-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .report-head .logo {
            width: 64px;
            height: 64px;
            object-fit: contain;
        }
        .report-head .title-wrap {
            flex: 1;
            text-align: center;
        }
        .header-wrap {
            border-bottom: 2px solid #000;
            margin-bottom: 16px;
            padding-bottom: 10px;
            background: #fff;
        }
        .title {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .sub-title {
            font-size: 16px;
            font-weight: 600;
            color: #222;
        }
        .report-table th,
        .report-table td {
            border: 1px solid #000 !important;
            text-align: center;
            vertical-align: middle;
            padding: 8px;
        }
        .report-table thead th {
            background: #f1f3f5 !important;
            color: #000 !important;
        }
        .summary-box {
            margin-top: 14px;
            border: 2px solid #000;
            padding: 10px;
            font-weight: 700;
            font-size: 18px;
            background: #fafafa;
        }
        .no-print {
            margin-bottom: 12px;
        }
        @media print {
            @page {
                size: A4 portrait;
                margin: 10mm;
            }
            .no-print {
                display: none !important;
            }
            body {
                padding: 0;
            }
            .report-table thead th {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <form method="get" class="row g-2 align-items-end mb-2">
            <div class="col-auto">
                <label class="form-label mb-1">From Year</label>
                <select name="start_year" class="form-select">
                    <?php for ($y = $minYear; $y <= $maxYear; $y++): ?>
                        <option value="<?php echo $y; ?>" <?php echo ($startYear === $y) ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label mb-1">To Year</label>
                <select name="end_year" class="form-select">
                    <?php for ($y = $minYear; $y <= $maxYear; $y++): ?>
                        <option value="<?php echo $y; ?>" <?php echo ($endYear === $y) ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-secondary">Apply</button>
                <button type="button" class="btn btn-primary" onclick="window.print()">پرنٹ کریں (Print)</button>
            </div>
        </form>
    </div>

    <div class="header-wrap">
        <div class="report-head">
            <img src="logo.jpeg" alt="Logo" class="logo">
            <div class="title-wrap">
                <div class="title">تنظیم حضرت حاجی بہادرؒ، کوہاٹ</div>
                <div class="sub-title">چندہ کی سالانہ خلاصہ رپورٹ (All Years Collections Summary)</div>
                <div class="sub-title">سال: <?php echo $startYear; ?> تا <?php echo $endYear; ?></div>
            </div>
            <div style="width:64px;"></div>
        </div>
    </div>

    <table class="table report-table">
        <thead>
            <tr>
                <th>سال (Year)</th>
                <th>ریکارڈز (Entries)</th>
                <th>دربار (Darbar)</th>
                <th>اندرون (Andron)</th>
                <th>بیرون (Beron)</th>
                <th>کل چندہ (Year Total)</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($years)): ?>
                <tr>
                    <td colspan="6">کوئی ریکارڈ موجود نہیں (No records found)</td>
                </tr>
            <?php else: ?>
                <?php foreach ($years as $year => $d): ?>
                    <?php
                    $grandRecords += (int)$d['records'];
                    $grandDarbar += (float)$d['darbar'];
                    $grandAndron += (float)$d['andron'];
                    $grandBeron += (float)$d['beron'];
                    $grandTotal += (float)$d['total'];
                    ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars((string)$year, ENT_QUOTES, 'UTF-8'); ?></strong></td>
                        <td><?php echo number_format((float)$d['records']); ?></td>
                        <td><?php echo number_format((float)$d['darbar']); ?></td>
                        <td><?php echo number_format((float)$d['andron']); ?></td>
                        <td><?php echo number_format((float)$d['beron']); ?></td>
                        <td><strong><?php echo number_format((float)$d['total']); ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
        <tfoot>
            <tr style="background:#f1f3f5; font-weight:700;">
                <td>کل میزان (Totals)</td>
                <td><?php echo number_format($grandRecords); ?></td>
                <td><?php echo number_format($grandDarbar); ?></td>
                <td><?php echo number_format($grandAndron); ?></td>
                <td><?php echo number_format($grandBeron); ?></td>
                <td><?php echo number_format($grandTotal); ?></td>
            </tr>
        </tfoot>
    </table>

    <div class="summary-box">
        گرینڈ ٹوٹل (Grand Total): <?php echo number_format($grandTotal); ?> روپے
    </div>
</body>
</html>
