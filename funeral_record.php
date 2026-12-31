<?php
include 'config.php';
include_once 'auth_session.php';
require_once __DIR__ . '/access_helper.php';

if (!has_permission('funeral')) { 
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view or manage funeral records.</div>"); 
}

$current_year = isset($_GET['year']) ? $_GET['year'] : date('Y');
$current_view = isset($_GET['view']) ? $_GET['view'] : 'records'; // 'records' or 'summary'
$flash_import_message = $_SESSION['funeral_import_message'] ?? '';
$flash_import_error = $_SESSION['funeral_import_error'] ?? '';
unset($_SESSION['funeral_import_message'], $_SESSION['funeral_import_error']);

// --- AUTO-SETUP TABLES ---
$pdo->exec("CREATE TABLE IF NOT EXISTS funeral_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    year INT NOT NULL,
    name VARCHAR(255),
    death_date VARCHAR(20),
    place VARCHAR(255),
    kafan_kit VARCHAR(50),
    digging DECIMAL(10,2) DEFAULT 0,
    tea DECIMAL(10,2) DEFAULT 0,
    truck DECIMAL(10,2) DEFAULT 0,
    other DECIMAL(10,2) DEFAULT 0,
    remarks TEXT,
    ret_digging DECIMAL(10,2) DEFAULT 0,
    ret_tea DECIMAL(10,2) DEFAULT 0,
    ret_truck DECIMAL(10,2) DEFAULT 0,
    ret_other DECIMAL(10,2) DEFAULT 0,
    is_returned INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS funeral_year_summary (
    year INT PRIMARY KEY,
    ret_digging DECIMAL(10,2) DEFAULT 0,
    ret_tea DECIMAL(10,2) DEFAULT 0,
    ret_truck DECIMAL(10,2) DEFAULT 0,
    ret_other DECIMAL(10,2) DEFAULT 0
)");

// EXPORT CSV FOR EXCEL
if (isset($_GET['download_csv'])) {
    $export_year = isset($_GET['year']) ? $_GET['year'] : date('Y');
    $export_columns = [
        'S.No', 'Year', 'Name', 'Death Date', 'Place', 'Kafan Kit',
        'Digging', 'Tea', 'Truck', 'Other', 'Total', 'Returned', 'Remaining', 'Remarks'
    ];

    if ($export_year === 'overall') {
        $stmt = $pdo->prepare("SELECT * FROM funeral_records ORDER BY year ASC, death_date ASC, id ASC");
        $stmt->execute();
    } else {
        $stmt = $pdo->prepare("SELECT * FROM funeral_records WHERE year = ? ORDER BY death_date ASC, id ASC");
        $stmt->execute([$export_year]);
    }

    $filename = 'funeral_records_' . $export_year . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    fputcsv($output, $export_columns);

    $row_number = 0;
    while ($rec = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $row_number++;
        $total_orig = (float)$rec['digging'] + (float)$rec['tea'] + (float)$rec['truck'] + (float)$rec['other'];
        $total_ret = (float)$rec['ret_digging'] + (float)$rec['ret_tea'] + (float)$rec['ret_truck'] + (float)$rec['ret_other'];
        if (isset($rec['is_returned']) && $rec['is_returned'] && $total_ret == 0) {
            $total_ret = $total_orig;
        }
        $remaining = max(0, $total_orig - $total_ret);

        fputcsv($output, [
            $row_number,
            $rec['year'],
            $rec['name'],
            $rec['death_date'],
            $rec['place'],
            $rec['kafan_kit'],
            $rec['digging'],
            $rec['tea'],
            $rec['truck'],
            $rec['other'],
            $total_orig,
            $total_ret > 0 ? $total_ret : '',
            $remaining > 0 ? $remaining : '',
            $rec['remarks']
        ]);
    }

    fclose($output);
    exit;
}

// Fetch all unique years from database for tabs
$years_query = $pdo->query("SELECT DISTINCT year FROM funeral_records ORDER BY year DESC");
$db_years = $years_query->fetchAll(PDO::FETCH_COLUMN);
if (empty($db_years)) {
    $db_years = [date('Y')];
}
$standard_years = range(2024, date('Y') + 1);
$all_years = array_unique(array_merge($db_years, $standard_years));
sort($all_years);

// --- ACTIONS ---
if (isset($_GET['delete_id'])) {
    if(!has_permission('funeral_edit')) { die("Access Denied to Delete."); }
    $stmt = $pdo->prepare("DELETE FROM funeral_records WHERE id = ?");
    $stmt->execute([$_GET['delete_id']]);
    header("Location: funeral_record.php?year=$current_year&view=$current_view");
    exit;
}

// RETURN RECORD ACTION
if (isset($_GET['return_id'])) {
    if(!has_permission('funeral_edit')) { die("Access Denied to Edit."); }
    $r_id = (int)$_GET['return_id'];
    $stmt = $pdo->prepare("SELECT * FROM funeral_records WHERE id = ?");
    $stmt->execute([$r_id]);
    $rec = $stmt->fetch();
    if ($rec) {
        $rem_digging = floatval($rec['digging']) - floatval($rec['ret_digging']);
        $rem_tea = floatval($rec['tea']) - floatval($rec['ret_tea']);
        $rem_truck = floatval($rec['truck']) - floatval($rec['ret_truck']);
        $rem_other = floatval($rec['other']) - floatval($rec['ret_other']);

        $digging = isset($_GET['digging']) ? floatval($_GET['digging']) : $rem_digging;
        $tea = isset($_GET['tea']) ? floatval($_GET['tea']) : $rem_tea;
        $truck = isset($_GET['truck']) ? floatval($_GET['truck']) : $rem_truck;
        $other = isset($_GET['other']) ? floatval($_GET['other']) : $rem_other;
        
        $rec_year = $rec['year'] ?: $current_year;
        
        $pdo->prepare("INSERT INTO funeral_year_summary (year, ret_digging, ret_tea, ret_truck, ret_other) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE ret_digging=ret_digging+?, ret_tea=ret_tea+?, ret_truck=ret_truck+?, ret_other=ret_other+?")
            ->execute([$rec_year, $digging, $tea, $truck, $other, $digging, $tea, $truck, $other]);
            
        $pdo->prepare("UPDATE funeral_records SET ret_digging=ret_digging+?, ret_tea=ret_tea+?, ret_truck=ret_truck+?, ret_other=ret_other+? WHERE id=?")
            ->execute([$digging, $tea, $truck, $other, $r_id]);

        $stmt_check = $pdo->prepare("SELECT * FROM funeral_records WHERE id = ?");
        $stmt_check->execute([$r_id]);
        $updated_rec = $stmt_check->fetch();
        if ($updated_rec) {
            $total_orig = floatval($updated_rec['digging']) + floatval($updated_rec['tea']) + floatval($updated_rec['truck']) + floatval($updated_rec['other']);
            $total_ret = floatval($updated_rec['ret_digging']) + floatval($updated_rec['ret_tea']) + floatval($updated_rec['ret_truck']) + floatval($updated_rec['ret_other']);
            if ($total_ret >= $total_orig) {
                $pdo->prepare("UPDATE funeral_records SET is_returned=1 WHERE id=?")->execute([$r_id]);
            }
        }
    }
    header("Location: funeral_record.php?year=$current_year&view=$current_view");
    exit;
}

// SAVE ALL
if (isset($_POST['save_funeral'])) {
    if ($current_year === 'overall') {
        die("Access Denied. Saving is not allowed in Overall view.");
    }
    if(!has_permission('funeral_edit')) { die("Access Denied to Edit Funeral Records."); }
    
    if (isset($_POST['records'])) {
        foreach ($_POST['records'] as $r) {
            $name = trim((string)($r['name'] ?? ''));
            if (empty($name) && empty($r['id'])) continue;

            $dd_raw = trim((string)($r['death_date'] ?? ''));
            $death_date_db = ($dd_raw === '' || $dd_raw === '0000-00-00') ? null : $dd_raw;

            if (!empty($r['id'])) {
                $stmt = $pdo->prepare("UPDATE funeral_records SET year=?, name=?, death_date=?, place=?, kafan_kit=?, digging=?, tea=?, truck=?, other=?, remarks=? WHERE id=?");
                $stmt->execute([$current_year, $name, $death_date_db, $r['place'] ?? '', $r['kafan_kit'] ?? '', $r['digging'] ?: 0, $r['tea'] ?: 0, $r['truck'] ?: 0, $r['other'] ?: 0, $r['remarks'] ?? '', $r['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO funeral_records (year, name, death_date, place, kafan_kit, digging, tea, truck, other, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$current_year, $name, $death_date_db, $r['place'] ?? '', $r['kafan_kit'] ?? '', $r['digging'] ?: 0, $r['tea'] ?: 0, $r['truck'] ?: 0, $r['other'] ?: 0, $r['remarks'] ?? '']);
            }
        }
    }

    if (isset($_POST['ret_digging'])) {
        $stmt = $pdo->prepare("INSERT INTO funeral_year_summary (year, ret_digging, ret_tea, ret_truck, ret_other) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE ret_digging=?, ret_tea=?, ret_truck=?, ret_other=?");
        $stmt->execute([
            $current_year, 
            $_POST['ret_digging'], $_POST['ret_tea'], $_POST['ret_truck'], $_POST['ret_other'],
            $_POST['ret_digging'], $_POST['ret_tea'], $_POST['ret_truck'], $_POST['ret_other']
        ]);
    }

    header("Location: funeral_record.php?year=$current_year&view=$current_view");
    exit;
}

// FETCH CURRENT VIEW DATA
if ($current_year === 'overall') {
    $stmt = $pdo->prepare("SELECT * FROM funeral_records ORDER BY year ASC, death_date ASC, id ASC");
    $stmt->execute();
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("SELECT SUM(ret_digging) as ret_digging, SUM(ret_tea) as ret_tea, SUM(ret_truck) as ret_truck, SUM(ret_other) as ret_other FROM funeral_year_summary");
    $stmt->execute();
    $summary = $stmt->fetch(PDO::FETCH_ASSOC);
} else {
    $stmt = $pdo->prepare("SELECT * FROM funeral_records WHERE year = ? ORDER BY death_date ASC, id ASC");
    $stmt->execute([$current_year]);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("SELECT * FROM funeral_year_summary WHERE year = ?");
    $stmt->execute([$current_year]);
    $summary = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$summary) {
    $summary = ['ret_digging'=>0, 'ret_tea'=>0, 'ret_truck'=>0, 'ret_other'=>0];
}

// Calculate KPI Totals for Active Selection
$kpi_deaths = count($records);
$kpi_expenses = 0;
$kpi_returned = 0;
$kpi_kafan = 0;
$kpi_beneficiaries = 0;

foreach ($records as $r) {
    $exp = (float)$r['digging'] + (float)$r['tea'] + (float)$r['truck'] + (float)$r['other'];
    $ret = (float)$r['ret_digging'] + (float)$r['ret_tea'] + (float)$r['ret_truck'] + (float)$r['ret_other'];
    if (isset($r['is_returned']) && $r['is_returned'] && $ret == 0) {
        $ret = $exp;
    }
    $kpi_expenses += $exp;
    $kpi_returned += $ret;
    if ($exp > 0) $kpi_beneficiaries++;
    
    $k = strtolower(trim((string)$r['kafan_kit']));
    if ($k !== '' && $k !== '-' && $k !== '0' && $k !== 'no') {
        $kpi_kafan++;
    }
}
$kpi_net = $kpi_expenses - $kpi_returned;

// PERIODICAL SUMMARY (6-Month / Yearly Groups)
// ---- Performance Fix: Use SQL GROUP BY instead of fetchAll + PHP loop ----
// This avoids loading all funeral_records into PHP memory (critical for 100k+ records).
$period_agg_stmt = $pdo->query(
    "SELECT 
        year AS y,
        CASE WHEN death_date IS NULL OR MONTH(death_date) <= 6 THEN 'H1' ELSE 'H2' END AS half,
        COUNT(*) AS deaths,
        SUM(digging + tea + truck + other) AS total_exp,
        SUM(CASE WHEN ret_digging + ret_tea + ret_truck + ret_other > 0 THEN ret_digging + ret_tea + ret_truck + ret_other
                 WHEN is_returned = 1 THEN digging + tea + truck + other
                 ELSE 0 END) AS total_ret,
        SUM(CASE WHEN digging + tea + truck + other > 0 THEN 1 ELSE 0 END) AS beneficiaries,
        SUM(CASE WHEN ret_digging + ret_tea + ret_truck + ret_other > 0 
                      OR (is_returned = 1 AND ret_digging + ret_tea + ret_truck + ret_other = 0) 
                 THEN 1 ELSE 0 END) AS returned,
        SUM(CASE WHEN kafan_kit IS NOT NULL AND kafan_kit != '' AND kafan_kit != '-' 
                      AND kafan_kit != '0' AND LOWER(kafan_kit) != 'no' 
                 THEN 1 ELSE 0 END) AS kafan
    FROM funeral_records
    WHERE name IS NOT NULL AND TRIM(name) != ''
    GROUP BY y, half
    ORDER BY y ASC, half ASC"
);
$agg_rows = $period_agg_stmt->fetchAll(PDO::FETCH_ASSOC);

$period_groups = [];
$period_grand = ['deaths' => 0, 'beneficiaries' => 0, 'returned' => 0, 'kafan' => 0, 'exp' => 0, 'ret' => 0, 'net' => 0];

foreach ($agg_rows as $agg) {
    $y = (int)$agg['y'];
    $half = $agg['half'];
    $pkey = "{$y}_{$half}";
    $plabel = ($half === 'H1')
        ? "ماہ جنوری {$y} سے جون {$y}"
        : "ماہ جولائی {$y} سے دسمبر {$y}";
    $exp = (float)$agg['total_exp'];
    $ret = (float)$agg['total_ret'];
    $period_groups[$pkey] = [
        'label'         => $plabel,
        'year'          => $y,
        'deaths'        => (int)$agg['deaths'],
        'beneficiaries' => (int)$agg['beneficiaries'],
        'returned'      => (int)$agg['returned'],
        'kafan'         => (int)$agg['kafan'],
        'exp'           => $exp,
        'ret'           => $ret,
    ];
    $period_grand['deaths']        += (int)$agg['deaths'];
    $period_grand['beneficiaries'] += (int)$agg['beneficiaries'];
    $period_grand['returned']      += (int)$agg['returned'];
    $period_grand['kafan']         += (int)$agg['kafan'];
    $period_grand['exp']           += $exp;
    $period_grand['ret']           += $ret;
}
$period_grand['net'] = $period_grand['exp'] - $period_grand['ret'];


$can_edit = has_permission('funeral_edit') && $current_year !== 'overall';

$org_name_ur = 'تنظیم اولاد حضرت حاجی بہادرؒ، کوہاٹ';
$org_name_en = 'TANZEEM-E-AULAAD HAZRAT HAJI BAHADAR, KOHAT';
try {
    $s_org = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('org_name','org_name_en')");
    foreach ($s_org->fetchAll(PDO::FETCH_ASSOC) as $s_row) {
        if ($s_row['setting_key'] === 'org_name' && trim((string)$s_row['setting_value']) !== '') {
            $org_name_ur = trim($s_row['setting_value']);
        }
        if ($s_row['setting_key'] === 'org_name_en' && trim((string)$s_row['setting_value']) !== '') {
            $org_name_en = strtoupper(trim($s_row['setting_value']));
        }
    }
} catch (Exception $e) {}

$year_counts = [];
foreach ($records as $__rec) {
    $__ry = (string)($__rec['year'] ?? '');
    if ($__ry !== '') {
        $year_counts[$__ry] = ($year_counts[$__ry] ?? 0) + 1;
    }
}
ksort($year_counts);
$overall_year_keys = array_keys($year_counts);
if ($current_year === 'overall') {
    if (count($overall_year_keys) > 1) {
        $report_period_label = reset($overall_year_keys) . ' - ' . end($overall_year_keys) . ' OVERALL';
    } elseif (count($overall_year_keys) === 1) {
        $report_period_label = reset($overall_year_keys) . ' OVERALL';
    } else {
        $report_period_label = 'OVERALL';
    }
} else {
    $report_period_label = (string)$current_year;
}

$months_ur = [
    1 => 'جنوری', 2 => 'فروری', 3 => 'مارچ', 4 => 'اپریل',
    5 => 'مئی', 6 => 'جون', 7 => 'جولائی', 8 => 'اگست',
    9 => 'ستمبر', 10 => 'اکتوبر', 11 => 'نومبر', 12 => 'دسمبر'
];

$is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
$scheme = $is_https ? 'https' : 'http';
$host_header = $_SERVER['HTTP_HOST'] ?? 'localhost';
$request_uri = $_SERVER['REQUEST_URI'] ?? '/tanzeem/funeral_record.php';
$current_page_url = $scheme . '://' . $host_header . $request_uri;

include 'header.php';
?>

<style>
/* =============================================
   SCREEN: Wide table with horizontal scroll
   PRINT:  Compact, single 8.5x11 landscape page
   ============================================= */

/* Enable sticky behavior by removing overflow clipping from layout parents */
.main-wrapper,
.content-wrapper,
.container,
.funeral-wrapper {
    overflow: visible !important;
    overflow-x: visible !important;
}

.header-action-card {
    position: -webkit-sticky !important;
    position: sticky !important;
    top: 0 !important;
    z-index: 1030 !important;
    background: #ffffff !important;
    padding: 12px 18px !important;
    margin-bottom: 15px !important;
    border-radius: 8px !important;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12) !important;
    transform: none !important;
    transition: none !important;
}

.header-action-card:hover {
    transform: none !important;
}

.header-action-card .btn {
    padding: 5px 12px !important;
    font-size: 0.88rem !important;
    border-radius: 5px !important;
}

.kpi-card {
    padding: 10px 14px !important;
    border-radius: 8px !important;
    margin-bottom: 0 !important;
}

.kpi-title {
    font-size: 0.92rem;
    font-weight: 600;
}

.kpi-amount {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    font-variant-numeric: tabular-nums;
    font-weight: 700;
    font-size: 1.30rem;
    line-height: 1.2;
    margin-top: 4px;
    margin-bottom: 2px;
}

.kpi-subtitle {
    font-size: 0.76rem;
    opacity: 0.8;
}

/* ── TABLE WRAPPER: horizontal scroll + vertical scroll with FIXED HEADER ── */
.table-scroll-wrapper {
    overflow: auto;
    max-height: calc(100vh - 210px);
    min-height: 420px;
    -webkit-overflow-scrolling: touch;
    width: 100%;
    border-radius: 6px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    position: relative;
}

/* ── SCREEN TABLE: wide, comfortable columns with FIXED STICKY HEADER ── */
.custom-table {
    min-width: 1400px;   /* force wide — scroll kicks in */
    width: 100%;
    margin-bottom: 0;
    border-collapse: separate;
    border-spacing: 0;
    border: none;
    border-radius: 0;
}

.custom-table thead {
    position: -webkit-sticky;
    position: sticky;
    top: 0;
    z-index: 30;
}

.custom-table thead th {
    position: -webkit-sticky !important;
    position: sticky !important;
    top: 0 !important;
    z-index: 30 !important;
    background-color: #1e293b !important;
    color: #ffffff !important;
    font-size: 0.92rem;
    font-weight: 700;
    padding: 10px 8px;
    border: 1px solid #334155 !important;
    border-top: none !important;
    vertical-align: middle;
    text-align: center;
    white-space: nowrap;
    box-shadow: 0 2px 5px rgba(0, 0, 0, 0.25) !important;
}

.custom-table thead th:hover {
    background-color: #0f172a !important;
}

.custom-table tbody td {
    padding: 7px 6px;
    font-size: 0.93rem;
    border-bottom: 1px solid #e2e8f0;
    border-left: 1px solid #f1f5f9;
    vertical-align: middle;
    text-align: center;
    white-space: nowrap;
}

.custom-table tbody tr:nth-child(even) {
    background-color: #f8fafc;
}

.custom-table tbody tr:hover {
    background-color: #eef2ff;
    transition: background 0.15s ease;
}

.custom-table tfoot td {
    position: -webkit-sticky !important;
    position: sticky !important;
    bottom: 0 !important;
    z-index: 25 !important;
    background-color: #0f172a !important;
    color: #ffffff !important;
    font-weight: bold;
    padding: 9px 6px;
    border: 1px solid #1e293b;
    vertical-align: middle;
    white-space: nowrap;
    box-shadow: 0 -2px 5px rgba(0, 0, 0, 0.2) !important;
}

/* ── Floating Selection Action Bar when checkboxes are checked ── */
.floating-selection-bar {
    position: fixed;
    bottom: 24px;
    left: 50%;
    transform: translateX(-50%);
    z-index: 1060;
    background: #0f172a;
    color: #ffffff;
    border: 2px solid #3b82f6;
    border-radius: 50px;
    padding: 8px 18px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.45);
    transition: all 0.3s ease;
    max-width: 95vw;
}

.floating-selection-bar .btn {
    border-radius: 30px;
    font-size: 0.84rem;
    padding: 6px 14px;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.25);
}

.pulse-btn {
    animation: pulseGlow 1.8s infinite;
}

@keyframes pulseGlow {
    0% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0.7); }
    70% { box-shadow: 0 0 0 10px rgba(220, 38, 38, 0); }
    100% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0); }
}

.btn-pulse {
    animation: greenPulse 1.8s infinite;
}

@keyframes greenPulse {
    0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(22, 163, 74, 0.7); }
    50% { transform: scale(1.04); box-shadow: 0 0 0 8px rgba(22, 163, 74, 0); }
    100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(22, 163, 74, 0); }
}

.table-input {
    width: 100% !important;
    min-width: 80px;
    padding: 2px 5px !important;
    border: 1px solid transparent !important;
    background: transparent !important;
    font-size: 0.92rem !important;
    border-radius: 4px;
}

.table-input:focus {
    background: #ffffff !important;
    border-color: #3b82f6 !important;
    box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
}

#recordTable tbody tr.receipt-row td:nth-child(2) {
    width: 30px;
    min-width: 28px;
    max-width: 34px;
    padding: 4px 2px;
    font-size: 0.78rem;
}

#recordTable tbody tr.receipt-row td:nth-child(3) {
    min-width: 260px;
    padding: 5px 8px;
}

#recordTable tbody tr.receipt-row td:nth-child(3) .table-input {
    font-size: 1.05rem !important;
    font-weight: 700 !important;
    letter-spacing: 0.1px;
}

.urdu-font {
    font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', serif;
}

.print-only-thead-banner,
.print-only-summary-header {
    display: none;
}

tr.year-group-heading td.year-group-cell {
    background: linear-gradient(90deg, #ecfdf5 0%, #f8fafc 100%) !important;
    color: #065f46 !important;
    font-weight: 800;
    font-size: 0.98rem;
    text-align: center !important;
    padding: 7px 10px !important;
    border-top: 2px solid #0f766e !important;
    border-bottom: 2px solid #0f766e !important;
    letter-spacing: 0.2px;
}

/* Shared Signature & Print Footer Layout */
.funeral-signatures-grid {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 24px;
    width: 100%;
}

.funeral-sig-item {
    flex: 1 1 0;
    text-align: center;
}

.funeral-sig-space {
    height: 44px;
    border-bottom: 2px solid #000000;
    margin: 0 auto 8px auto;
    width: 92%;
}

.funeral-sig-name {
    font-size: 16px;
    font-weight: 800;
    color: #000000;
    line-height: 1.35;
}

.funeral-print-footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 8px 16px;
    margin-top: 22px;
    padding-top: 8px;
    border-top: 1.5px solid #334155;
    font-size: 12px;
    font-family: Arial, sans-serif;
    font-weight: 600;
    color: #334155;
    direction: ltr;
    word-break: break-all;
}

/* =============================================
   RESPONSIVE DESIGN (Desktop vs Mobile & Tablets)
   ============================================= */
@media (min-width: 992px) {
    .header-main-container {
        display: flex;
        justify-content: space-between;
        align-items: center;
        width: 100%;
        gap: 12px;
    }
    .header-top-brand {
        display: flex;
        align-items: center;
        gap: 10px;
        flex: 0 0 auto;
    }
    .header-controls-container {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .header-view-switchers,
    .header-action-buttons {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
}

@media (max-width: 991.98px) {
    .header-action-card {
        padding: 10px 12px !important;
        margin-bottom: 12px !important;
        top: 0 !important;
        z-index: 1000 !important;
    }

    .header-main-container {
        display: flex;
        flex-direction: column;
        gap: 8px;
        width: 100%;
    }

    .header-top-brand {
        width: 100%;
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-bottom: 1px solid #f1f5f9;
        padding-bottom: 6px;
    }

    .header-title {
        font-size: 1.05rem !important;
        line-height: 1.2;
    }

    .header-dash-btn {
        padding: 4px 10px !important;
        font-size: 0.78rem !important;
        white-space: nowrap;
        flex-shrink: 0;
    }

    .header-controls-container {
        display: flex;
        flex-direction: column;
        gap: 6px;
        width: 100%;
    }

    /* 50% / 50% row for primary view switcher */
    .header-view-switchers {
        display: flex;
        width: 100%;
        gap: 6px;
    }

    .header-view-switchers .btn {
        flex: 1 1 50%;
        text-align: center;
        justify-content: center;
        padding: 7px 4px !important;
        font-size: 0.82rem !important;
        font-weight: 700;
        white-space: nowrap;
        border-radius: 6px !important;
    }

    /* 33.3% row for quick action buttons */
    .header-action-buttons {
        display: flex;
        width: 100%;
        gap: 6px;
    }

    .header-action-buttons .btn {
        flex: 1 1 33.33%;
        text-align: center;
        justify-content: center;
        padding: 7px 2px !important;
        font-size: 0.78rem !important;
        font-weight: 600;
        white-space: nowrap;
        border-radius: 6px !important;
    }

    /* KPI Cards in clean 2x2 grid */
    .kpi-card {
        padding: 8px 10px !important;
        border-radius: 8px !important;
    }
    .kpi-title {
        font-size: 0.74rem !important;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        display: block;
    }
    .kpi-amount {
        font-size: 1.10rem !important;
        margin: 2px 0 !important;
        font-weight: 800 !important;
    }
    .kpi-amount .fs-6 {
        font-size: 0.8rem !important;
    }
    .kpi-subtitle {
        font-size: 0.68rem !important;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        display: block;
    }

    /* Year Navigation horizontal scroll */
    .funeral-year-scroll-wrapper {
        width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: none;
        padding-bottom: 3px;
    }
    .funeral-year-scroll-wrapper::-webkit-scrollbar {
        display: none;
    }
    .funeral-year-pills {
        flex-wrap: nowrap !important;
        width: max-content;
    }
    .funeral-year-pills .nav-link {
        font-size: 0.82rem !important;
        padding: 5px 12px !important;
        white-space: nowrap;
    }
    .funeral-month-filter {
        width: 100% !important;
        justify-content: space-between;
        background: #ffffff;
        padding: 6px 10px;
        border-radius: 6px;
        border: 1px solid #e2e8f0;
    }
    .funeral-month-filter select {
        flex-grow: 1;
        max-width: 200px;
    }

    /* Table Scroll Prompt */
    .funeral-scroll-hint {
        background: #f1f5f9;
        border: 1px dashed #cbd5e1;
        border-radius: 6px;
        padding: 6px 10px;
        font-size: 0.76rem;
        color: #475569;
        text-align: center;
        margin-bottom: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    /* Summary View & Signatures */
    .urdu-summary-box {
        padding: 12px !important;
    }
    .urdu-summary-box h3 {
        font-size: 1.25rem !important;
    }
    .urdu-summary-box .header-logo {
        height: 36px !important;
    }
    .urdu-summary-box table {
        font-size: 0.90rem !important;
    }
    .urdu-summary-box table td, .urdu-summary-box table th {
        padding: 4px 3px !important;
    }

    .funeral-signatures-grid {
        flex-wrap: wrap !important;
        gap: 16px 12px !important;
    }
    .funeral-sig-item {
        flex: 0 0 calc(50% - 6px) !important;
        text-align: center !important;
    }
    .funeral-sig-space {
        height: 34px !important;
    }
    .funeral-sig-name {
        font-size: 13.5px !important;
    }

    #receiptModal .modal-dialog {
        margin: 8px !important;
        max-width: calc(100% - 16px) !important;
    }
    #receiptModal .modal-body {
        padding: 8px !important;
    }
    .summary-receipt-page {
        padding: 8px 10px !important;
    }
    .summary-receipt-page table {
        display: block;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        white-space: nowrap;
    }
}

/* =============================================
   PRINT  —  Landscape Mode (Legal 13in × 8.5in / A4)
   Clean White Background · Large Title · Remarks Visible · Summary on Next Page
   ============================================= */
@media print {

    @page {
        size: 13in 8.5in;
        margin: 9mm 12mm;
    }

    /* Force pure white background on everything & remove extra margins */
    *, html, body, div, table, thead, tbody, tr, th, td, .card, .card-body, .funeral-wrapper {
        background: #ffffff !important;
        background-color: #ffffff !important;
        color: #000000 !important;
        box-shadow: none !important;
        text-shadow: none !important;
    }

    html, body {
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        font-family: Arial, 'Noto Nastaliq Urdu', sans-serif !important;
        font-size: 8.5pt !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    /* Hide Screen-Only UI Elements */
    .no-print,
    .mobile-toggle,
    .sidebar,
    .sidebar-overlay,
    .navbar,
    .alert,
    .nav,
    nav,
    .btn,
    .kpi-card,
    .row.g-2.mb-3,
    .header-action-card,
    .modal,
    tfoot,
    tr.bg-light {
        display: none !important;
    }

    .funeral-wrapper,
    .card,
    .card-body,
    .content-wrapper,
    .main-wrapper,
    .container,
    .container-fluid {
        margin: 0 !important;
        padding: 0 !important;
        border: none !important;
        width: 100% !important;
        max-width: 100% !important;
    }

    .table-scroll-wrapper {
        overflow: visible !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    /* Print Header: repeat cleanly inside thead on every printed records page */
    .report-print-header {
        display: none !important;
    }

    .print-only-thead-banner {
        display: table-row !important;
    }

    .print-only-summary-header {
        display: block !important;
        margin: 0 0 10px 0 !important;
        padding: 4px 0 6px 0 !important;
        border-bottom: 2px solid #000000 !important;
        width: 100% !important;
    }

    .print-banner-cell {
        border: none !important;
        border-bottom: 2px solid #000000 !important;
        background: #ffffff !important;
        padding: 0 0 8px 0 !important;
        text-align: center !important;
    }

    .header-logo { height: 64px !important; width: auto !important; }
    
    .report-org-title {
        font-size: 20pt !important;
        font-weight: 800 !important;
        line-height: 1.25 !important;
        margin: 0 !important;
        color: #000000 !important;
    }

    .report-org-en-title {
        font-family: 'Times New Roman', Georgia, serif !important;
        font-size: 13pt !important;
        font-weight: 800 !important;
        letter-spacing: 0.5px !important;
        margin: 2px 0 0 0 !important;
        color: #000000 !important;
    }

    .report-doc-title {
        font-size: 12.5pt !important;
        font-weight: 800 !important;
        text-decoration: underline !important;
        margin: 3px 0 0 0 !important;
        color: #000000 !important;
    }

    .report-date-box {
        font-size: 10.5pt !important;
        font-weight: 800 !important;
        color: #000000 !important;
    }

    /* Records Table with crisp dark black border & 100% width fit - EXACTLY like summaryTable */
    #recordTable,
    .custom-table {
        min-width: unset !important;
        width: 100% !important;
        table-layout: fixed !important;
        border-collapse: collapse !important;
        border: none !important;
        font-size: 8.5pt !important;
        margin: 0 0 15px 0 !important;
        background: #ffffff !important;
        box-sizing: border-box !important;
    }

    #recordTable th,
    #recordTable td,
    .custom-table th,
    .custom-table td {
        border: 1px solid #000000 !important;
        box-sizing: border-box !important;
    }

    #recordTable thead,
    .custom-table thead {
        display: table-header-group !important;
    }

    #recordTable thead tr.record-col-headers th,
    .custom-table thead tr.record-col-headers th {
        font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', Arial, sans-serif !important;
        background-color: #ffffff !important;
        color: #000000 !important;
        font-weight: 800 !important;
        font-size: 10.5pt !important;
        padding: 5px 2px !important;
        border: 1px solid #000000 !important;
        border-top: 2.5px solid #000000 !important;
        border-bottom: 2px solid #000000 !important;
        text-align: center !important;
        vertical-align: middle !important;
        white-space: normal !important;
        line-height: 1.25 !important;
        box-sizing: border-box !important;
    }

    /* Proportional Column Widths (Sum = 100%) */
    #recordTable thead tr.record-col-headers th:nth-child(1)  { display: none !important; } /* Checkbox */
    #recordTable thead tr.record-col-headers th:nth-child(2)  { width: 2.5% !important; padding: 4px 1px !important; } /* # (Compact) */
    #recordTable thead tr.record-col-headers th:nth-child(3)  { width: 23% !important; }    /* Name (Large & Clear) */
    #recordTable thead tr.record-col-headers th:nth-child(4)  { width: 7.5% !important; }   /* Date */
    #recordTable thead tr.record-col-headers th:nth-child(5)  { width: 8.5% !important; }   /* Place */
    #recordTable thead tr.record-col-headers th:nth-child(6)  { width: 4% !important; }     /* Kafan */
    #recordTable thead tr.record-col-headers th:nth-child(7)  { width: 6% !important; }     /* Digging */
    #recordTable thead tr.record-col-headers th:nth-child(8)  { width: 6% !important; }     /* Tea */
    #recordTable thead tr.record-col-headers th:nth-child(9)  { width: 6% !important; }     /* Truck */
    #recordTable thead tr.record-col-headers th:nth-child(10) { width: 4.5% !important; }   /* Other */
    #recordTable thead tr.record-col-headers th:nth-child(11) { width: 6.5% !important; }   /* Total */
    #recordTable thead tr.record-col-headers th:nth-child(12) { width: 6% !important; }     /* Returned */
    #recordTable thead tr.record-col-headers th:nth-child(13) { width: 6% !important; }     /* Balance */
    #recordTable thead tr.record-col-headers th:nth-child(14),
    #recordTable thead tr.record-col-headers th.col-remarks { width: 13.5% !important; }    /* Remarks */
    #recordTable thead tr.record-col-headers th:nth-child(15),
    #recordTable thead tr.record-col-headers th.no-print { display: none !important; }      /* Action */

    #recordTable tbody tr,
    .custom-table tbody tr {
        page-break-inside: avoid !important;
        page-break-after: auto !important;
    }

    #recordTable tbody tr.year-group-heading {
        page-break-after: avoid !important;
        break-after: avoid !important;
    }

    #recordTable tbody tr.year-group-heading td.year-group-cell {
        background: #f1f5f9 !important;
        color: #000000 !important;
        font-size: 9.5pt !important;
        font-weight: 800 !important;
        text-align: center !important;
        padding: 4px 8px !important;
        border: 1.5px solid #000000 !important;
        border-left: 2.5px solid #000000 !important;
        border-right: 2.5px solid #000000 !important;
    }

    #recordTable tbody tr.receipt-row td {
        font-size: 8.5pt !important;
        padding: 4px 2px !important;
        border: 1px solid #000000 !important;
        text-align: center !important;
        color: #000000 !important;
        background: #ffffff !important;
        vertical-align: middle !important;
        word-break: break-word !important;
        overflow: hidden !important;
        box-sizing: border-box !important;
    }

    #recordTable tbody tr.receipt-row td:nth-child(1) {
        display: none !important; /* Checkbox column */
    }

    #recordTable tbody tr.receipt-row td:nth-child(2) {
        text-align: center !important; /* Serial # */
        font-size: 7.8pt !important;
        padding: 3px 1px !important;
    }

    #recordTable tbody tr.receipt-row td:nth-child(3) {
        text-align: left !important;
        font-weight: 800 !important; /* Name */
        font-size: 9.8pt !important;
        padding: 4px 4px !important;
    }

    #recordTable tbody tr.receipt-row td:nth-child(14),
    #recordTable tbody tr.receipt-row td.col-remarks {
        text-align: left !important;
        font-size: 8pt !important; /* Remarks */
    }

    #recordTable tbody tr.receipt-row td:nth-child(15),
    #recordTable tbody tr.receipt-row td:last-child {
        display: none !important; /* Action column */
    }

    /* =========================================================
       EXPLICIT DARK OUTER BORDERS (Strictly placed at end of CSS)
       ========================================================= */

    /* Leftmost Visible Column (Column 2: #) - Dark Border */
    #recordTable thead tr.record-col-headers th:nth-child(2),
    #recordTable tbody tr.receipt-row td:nth-child(2) {
        border-left: 2.5px solid #000000 !important;
    }

    /* Rightmost Visible Column (Column 14: Remarks) - Dark Border */
    #recordTable thead tr.record-col-headers th:nth-child(14),
    #recordTable tbody tr.receipt-row td:nth-child(14),
    #recordTable thead tr.record-col-headers th.col-remarks,
    #recordTable tbody tr.receipt-row td.col-remarks {
        border-right: 2.5px solid #000000 !important;
    }

    /* Topmost Table Border (Column Headers Row) */
    #recordTable thead tr.record-col-headers th {
        border-top: 2.5px solid #000000 !important;
    }

    /* Bottommost Row - Dark Border */
    #recordTable tbody tr.last-record-row td,
    #recordTable tbody tr.receipt-row:last-of-type td {
        border-bottom: 2.5px solid #000000 !important;
    }

    /* Print Inputs as Clean Text */
    .table-input,
    input.table-input,
    textarea.table-input {
        border: none !important;
        outline: none !important;
        background: transparent !important;
        padding: 0 !important;
        font-size: 8.5pt !important;
        font-family: inherit !important;
        width: 100% !important;
        min-width: unset !important;
        height: auto !important;
        resize: none !important;
        box-shadow: none !important;
        color: #000000 !important;
        text-align: center !important;
    }

    .custom-table tbody td:nth-child(3) .table-input {
        text-align: left !important;
        font-weight: 800 !important;
        font-size: 9.8pt !important;
    }

    .custom-table tbody td:nth-child(14) textarea.table-input,
    .custom-table tbody td.col-remarks textarea.table-input {
        text-align: left !important;
        white-space: normal !important;
    }

    /* Bottom Summary Box (English) - FORCED ON NEXT PAGE */
    .funeral-summary-box {
        display: block !important;
        page-break-before: always !important;
        break-before: page !important;
        page-break-inside: avoid !important;
        margin-top: 15px !important;
        border: 2px solid #000000 !important;
        padding: 10px 12px !important;
        background: #ffffff !important;
        border-radius: 0 !important;
    }

    .funeral-summary-box h6 {
        font-size: 12pt !important;
        font-weight: 800 !important;
        margin-bottom: 8px !important;
        color: #000000 !important;
    }

    #summaryTable {
        width: 100% !important;
        border-collapse: collapse !important;
        border: 2px solid #000000 !important;
        font-size: 9.5pt !important;
        background: #ffffff !important;
    }

    #summaryTable th, #summaryTable td {
        border: 1px solid #000000 !important;
        padding: 6px 6px !important;
        font-size: 9.5pt !important;
        text-align: center !important;
        background: #ffffff !important;
        color: #000000 !important;
    }

    #summaryTable thead th {
        background-color: #ffffff !important;
        font-weight: 800 !important;
        border-bottom: 2px solid #000000 !important;
    }

    #summaryTable .table-warning td,
    #summaryTable .table-warning {
        background-color: #ffffff !important;
        font-weight: 800 !important;
    }

    /* Signatures Section */
    .signatures-section {
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        margin-top: 32px !important;
        padding-top: 14px !important;
        border-top: 2px solid #000000 !important;
    }

    .funeral-signatures-grid {
        display: flex !important;
        flex-wrap: nowrap !important;
        justify-content: space-between !important;
        align-items: flex-end !important;
        gap: 28px !important;
        width: 100% !important;
    }

    .funeral-sig-item {
        flex: 1 1 0 !important;
        text-align: center !important;
    }

    .funeral-sig-space {
        height: 46px !important;
        border-bottom: 2px solid #000000 !important;
        margin: 0 auto 8px auto !important;
        width: 94% !important;
    }

    .funeral-sig-name {
        font-size: 13.5pt !important;
        font-weight: 800 !important;
        color: #000000 !important;
        line-height: 1.35 !important;
    }

    .urdu-summary-box .funeral-sig-name {
        font-size: 15pt !important;
    }

    .funeral-print-footer {
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        flex-wrap: nowrap !important;
        gap: 16px !important;
        margin-top: 22px !important;
        padding-top: 8px !important;
        border-top: 1.5px solid #000000 !important;
        font-size: 9.5pt !important;
        font-family: Arial, sans-serif !important;
        font-weight: 600 !important;
        color: #000000 !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        direction: ltr !important;
    }

    /* Urdu Summary View */
    .urdu-summary-box {
        page-break-inside: auto !important;
        margin: 0 !important;
        padding: 0 !important;
        background: #ffffff !important;
    }

    .urdu-summary-box table {
        border: 2px solid #000000 !important;
        width: 100% !important;
        font-size: 11.5pt !important;
        page-break-inside: avoid !important;
        margin-bottom: 14px !important;
        background: #ffffff !important;
    }

    .urdu-summary-box th,
    .urdu-summary-box td {
        border: 1px solid #000000 !important;
        padding: 5px 6px !important;
        font-size: 11.5pt !important;
        text-align: center !important;
        background: #ffffff !important;
        color: #000000 !important;
    }

    .urdu-summary-box thead th {
        background-color: #ffffff !important;
        font-weight: 800 !important;
    }
}
</style>

<div class="funeral-wrapper">
    
    <!-- Top Action Header -->
    <div class="card header-action-card border-0 shadow-sm no-print" dir="rtl">
        <div class="header-main-container">
            <!-- Row 1 (Mobile & Desktop): Title & Dashboard Navigation -->
            <div class="header-top-brand">
                <div class="d-inline-flex align-items-center gap-2">
                    <i class="fas fa-praying-hands text-success fs-4"></i>
                    <div>
                        <h4 class="mb-0 fw-bold text-dark header-title">تجہیز و تکفین فنڈ ریکارڈ</h4>
                        <span class="text-muted header-subtitle d-none d-sm-inline" style="font-family: Arial, sans-serif;">(Funeral Records)</span>
                    </div>
                </div>
                <a href="dashboard.php" class="btn btn-outline-secondary btn-sm header-dash-btn">
                    <i class="fas fa-arrow-right me-1"></i> ڈیش بورڈ
                </a>
            </div>

            <!-- Controls (View Switcher + Quick Actions) -->
            <div class="header-controls-container">
                <!-- Primary View Switcher (50% each on mobile) -->
                <div class="header-view-switchers">
                    <button type="button" class="btn <?php echo $current_view === 'records' ? 'btn-success' : 'btn-outline-success'; ?>" onclick="switchView('records')">
                        <i class="fas fa-list me-1"></i> تفصیلی اندراجات<span class="d-none d-lg-inline"> (Records Table)</span>
                    </button>
                    <button type="button" class="btn <?php echo $current_view === 'summary' ? 'btn-primary' : 'btn-outline-primary'; ?>" onclick="switchView('summary')">
                        <i class="fas fa-chart-pie me-1"></i> سالانہ خلاصہ<span class="d-none d-lg-inline"> (Yearly Summary)</span>
                    </button>
                </div>

                <!-- Secondary Action Buttons (33.3% each on mobile) -->
                <div class="header-action-buttons flex-wrap">
                    <button type="button" onclick="downloadSelectedPDFDirect()" class="btn btn-outline-danger d-none pulse-btn btn-direct-pdf" id="btnDirectPdfHeader">
                        <i class="fas fa-file-pdf me-1"></i> منتخب رسید PDF
                    </button>
                    <?php if ($current_view === 'records'): ?>
                    <button type="button" onclick="downloadFullReportPDF(this)" class="btn btn-danger" id="btnFullReportPdf">
                        <i class="fas fa-file-download me-1"></i> ڈاؤنلوڈ PDF<span class="d-none d-lg-inline"> (Download PDF)</span>
                    </button>
                    <?php endif; ?>
                    <button type="button" onclick="printSelectedReceipt()" class="btn btn-success" id="btnReceipt">
                        <i class="fas fa-receipt me-1"></i> رسید پرنٹ<span class="d-none d-lg-inline"> (Print Receipt)</span>
                    </button>
                    <button type="button" onclick="downloadPDF()" class="btn btn-warning">
                        <i class="fas fa-print me-1"></i> پرنٹ / PDF<span class="d-none d-lg-inline"> (Save as PDF)</span>
                    </button>
                    <a href="funeral_record.php?year=<?php echo urlencode($current_year); ?>&download_csv=1" class="btn btn-outline-dark">
                        <i class="fas fa-file-excel me-1"></i> ایکسل<span class="d-none d-lg-inline"> ڈاؤنلوڈ</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Compact Summary KPI Cards (RTL Layout, 2x2 grid on mobile) -->
    <div class="row g-2 mb-3 no-print" dir="rtl">
        <div class="col-6 col-lg-3">
            <div class="card kpi-card border-0 shadow-sm text-white h-100" style="background: linear-gradient(135deg, #059669 0%, #10b981 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">اموات کی کل تعداد</span>
                    <i class="fas fa-users opacity-75"></i>
                </div>
                <div class="kpi-amount"><?php echo $kpi_deaths; ?> <span class="fs-6 fw-normal">اموات</span></div>
                <small class="kpi-subtitle">مستفیدین: <?php echo $kpi_beneficiaries; ?> | کفن: <?php echo $kpi_kafan; ?></small>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card kpi-card border-0 shadow-sm text-white h-100" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">کل اخراجات</span>
                    <i class="fas fa-money-bill-wave opacity-75"></i>
                </div>
                <div class="kpi-amount">Rs <?php echo number_format($kpi_expenses, 0); ?></div>
                <small class="kpi-subtitle">قبر، ٹرک، چائے و دیگر</small>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card kpi-card border-0 shadow-sm text-white h-100" style="background: linear-gradient(135deg, #d97706 0%, #f59e0b 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">واپس شدہ امداد</span>
                    <i class="fas fa-undo opacity-75"></i>
                </div>
                <div class="kpi-amount">Rs <?php echo number_format($kpi_returned, 0); ?></div>
                <small class="kpi-subtitle">لواحقین کی طرف سے واپسی</small>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card kpi-card border-0 shadow-sm text-white h-100" style="background: linear-gradient(135deg, #0f172a 0%, #334155 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">خالص خرچ (Net Cost)</span>
                    <i class="fas fa-calculator text-warning opacity-75"></i>
                </div>
                <div class="kpi-amount text-warning">Rs <?php echo number_format($kpi_net, 0); ?></div>
                <small class="kpi-subtitle">تنظیم کا خالص خرچ</small>
            </div>
        </div>
    </div>

    <!-- TABS BAR FOR YEARS (Only in Records View, Smooth Swipe on Mobile) -->
    <div class="no-print mb-3 funeral-year-bar d-flex flex-wrap justify-content-between align-items-center gap-2" dir="rtl">
        <div class="funeral-year-scroll-wrapper">
            <ul class="nav nav-pills gap-1 funeral-year-pills">
                <li class="nav-item">
                    <a class="nav-link px-3 py-1 fw-bold <?php echo ($current_year === 'overall') ? 'active bg-success text-white' : 'text-dark bg-light'; ?>" href="funeral_record.php?year=overall&view=<?php echo $current_view; ?>">
                        <i class="fas fa-globe me-1"></i> تمام سال (Overall)
                    </a>
                </li>
                <?php foreach ($all_years as $y): ?>
                <li class="nav-item">
                    <a class="nav-link px-3 py-1 fw-bold <?php echo ($current_year == $y) ? 'active bg-success text-white' : 'text-dark bg-light'; ?>" href="funeral_record.php?year=<?php echo $y; ?>&view=<?php echo $current_view; ?>">
                        <?php echo $y; ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <?php if($current_view === 'records'): ?>
        <div class="d-flex align-items-center gap-2 funeral-month-filter">
            <label class="small fw-bold text-muted text-nowrap">ماہانہ فلٹر:</label>
            <select id="monthFilter" class="form-select form-select-sm" style="width: 140px;" onchange="filterByMonth()">
                <option value="">تمام مہینے (All)</option>
                <?php for($m=1;$m<=12;$m++): ?>
                    <option value="<?php echo str_pad($m, 2, '0', STR_PAD_LEFT); ?>"><?php echo htmlspecialchars($months_ur[$m] ?? (string)$m); ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <?php endif; ?>
    </div>

    <!-- ==================== VIEW 1: RECORDS TABLE ==================== -->
    <?php if($current_view === 'records'): ?>
    <form method="POST">
        <div class="card p-3 mb-4 shadow-sm border-0">
            <!-- PRINT REPORT HEADER (Screen View) -->
            <div class="report-print-header text-center mb-2">
                <div class="d-flex justify-content-between align-items-center pb-2 border-bottom border-dark border-2">
                    <img src="logo.jpeg" alt="Logo" style="height: 70px;" class="header-logo">
                    <div class="text-center flex-grow-1 px-2">
                        <h3 class="fw-bold mb-0 urdu-font report-org-title"><?php echo htmlspecialchars($org_name_ur); ?></h3>
                        <div class="fw-bold text-uppercase report-org-en-title" style="font-family: 'Times New Roman', serif; font-size: 1.05rem; letter-spacing: 0.4px; color: #1e293b;"><?php echo htmlspecialchars($org_name_en); ?></div>
                        <h5 class="fw-bold mb-0 mt-1 report-doc-title text-decoration-underline" style="font-family: 'Times New Roman', serif;">
                            DETAILS OF FUND FOR FUNERAL AND BURIAL PROCESS (<?php echo htmlspecialchars($report_period_label); ?><span id="printMonthLabel"></span>)
                        </h5>
                    </div>
                    <div class="text-end fw-bold report-date-box" style="min-width: 145px;">
                        <span>تاریخ (Date): <?php echo date('d/m/Y'); ?></span>
                    </div>
                </div>
            </div>

            <!-- Mobile Table Hint & Quick Actions -->
            <div class="d-md-none funeral-scroll-hint no-print" dir="rtl">
                <i class="fas fa-arrows-alt-h text-primary me-1"></i> جدول دیکھنے اور اندراج کیلئے دائیں بائیں اسکرول کریں (Swipe)
            </div>

            <?php if($can_edit): ?>
            <div class="d-flex d-md-none justify-content-between align-items-center gap-2 mb-2 no-print" dir="rtl">
                <button type="button" class="btn btn-sm btn-success flex-fill" onclick="addRecordRow()"><i class="fas fa-plus me-1"></i> نیا رو (+ Add)</button>
                <button type="submit" name="save_funeral" class="btn btn-sm btn-primary flex-fill"><i class="fas fa-save me-1"></i> محفوظ کریں (Save)</button>
            </div>
            <?php endif; ?>

            <!-- RECORDS TABLE (horizontal scroll on screen, fits single page on print) -->
            <div class="table-scroll-wrapper">
                <table class="table table-bordered custom-table text-center align-middle" id="recordTable">
                    <thead>
                        <tr class="print-only-thead-banner">
                            <th class="no-print"></th>
                            <th colspan="13" class="print-banner-cell">
                                <div class="d-flex justify-content-between align-items-center" dir="ltr">
                                    <img src="logo.jpeg" alt="Logo" class="header-logo">
                                    <div class="text-center flex-grow-1 px-2">
                                        <div class="urdu-font report-org-title"><?php echo htmlspecialchars($org_name_ur); ?></div>
                                        <div class="report-org-en-title"><?php echo htmlspecialchars($org_name_en); ?></div>
                                        <div class="report-doc-title">DETAILS OF FUND FOR FUNERAL AND BURIAL PROCESS (<?php echo htmlspecialchars($report_period_label); ?><span class="print-month-label-mirror"></span>)</div>
                                    </div>
                                    <div class="text-end report-date-box" style="min-width: 135px;">Date: <?php echo date('d/m/Y'); ?></div>
                                </div>
                            </th>
                            <th class="no-print"></th>
                        </tr>
                        <tr class="record-col-headers">
                            <th style="min-width:32px;" class="no-print">
                                <input type="checkbox" id="checkAll" title="سب منتخب کریں" onchange="toggleAllReceipt(this)" style="width:16px;height:16px;cursor:pointer;">
                            </th>
                            <th style="width:30px; min-width:28px; max-width:34px; padding:6px 2px;">#</th>
                            <th style="min-width:260px;">Deceased Name (نام مرحوم)</th>
                            <th style="min-width:120px;">تاریخ وفات</th>
                            <th style="min-width:130px;">مقام (Place)</th>
                            <th style="min-width:75px;">کفن (Kit)</th>
                            <th style="min-width:110px;">قبر کھدائی</th>
                            <th style="min-width:110px;">چائے و شربت</th>
                            <th style="min-width:110px;">شہزور ٹرک</th>
                            <th style="min-width:90px;">بھوسہ / دیگر</th>
                            <th style="min-width:110px; background:#334155; color:#fde047;">کل رقم</th>
                            <th style="min-width:100px;">واپس شدہ</th>
                            <th style="min-width:100px;">بقایا رقم</th>
                            <th style="min-width:150px;" class="col-remarks">تفصیل (Remarks)</th>
                            <th style="min-width:85px;" class="no-print">ایکشن</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $rowCount = 0;
                        $prevYearHeading = null;
                        $last_idx = !empty($records) ? array_key_last($records) : null;
                        foreach($records as $idx => $rec): 
                            $rowCount++;
                            $rec_year = (string)($rec['year'] ?? '');
                            if ($current_year === 'overall' && $rec_year !== $prevYearHeading):
                                $prevYearHeading = $rec_year;
                        ?>
                        <tr class="year-group-heading" data-year-group="<?php echo htmlspecialchars($rec_year); ?>">
                            <td class="no-print"></td>
                            <td colspan="13" class="year-group-cell">
                                Year <?php echo htmlspecialchars($rec_year); ?> Records — سال <?php echo htmlspecialchars($rec_year); ?> کے تجہیز و تکفین ریکارڈز (کل اندراجات: <?php echo $year_counts[$rec_year] ?? 0; ?>)
                            </td>
                            <td class="no-print"></td>
                        </tr>
                        <?php endif;
                            $s_name = htmlspecialchars((string)($rec['name'] ?? ''));
                            $s_death_date = trim((string)($rec['death_date'] ?? ''));
                            $s_place = htmlspecialchars((string)($rec['place'] ?? ''));
                            $s_kafan = htmlspecialchars((string)($rec['kafan_kit'] ?? ''));
                            $s_remarks = htmlspecialchars((string)($rec['remarks'] ?? ''));
                            $ro = $can_edit ? '' : 'readonly';
                            
                            $formatted_date = '-';
                            if (!empty($s_death_date) && $s_death_date !== '0000-00-00') {
                                $ts = strtotime($s_death_date);
                                if ($ts && $ts > 0) {
                                    $formatted_date = date('d/m/Y', $ts);
                                }
                            }

                            $total_orig = floatval($rec['digging']) + floatval($rec['tea']) + floatval($rec['truck']) + floatval($rec['other']);
                            $total_ret = floatval($rec['ret_digging']) + floatval($rec['ret_tea']) + floatval($rec['ret_truck']) + floatval($rec['ret_other']);
                            if (isset($rec['is_returned']) && $rec['is_returned'] && $total_ret == 0) {
                                $total_ret = $total_orig;
                            }
                            $row_rem = max(0, $total_orig - $total_ret);
                            $is_last_rec = ($idx === $last_idx);
                        ?>
                        <tr class="receipt-row <?php echo $is_last_rec ? 'last-record-row' : ''; ?>"
                            data-id="<?php echo $rec['id']; ?>"
                            data-year="<?php echo htmlspecialchars($rec_year); ?>"
                            data-name="<?php echo htmlspecialchars($rec['name'], ENT_QUOTES); ?>"
                            data-date="<?php echo $formatted_date; ?>"
                            data-place="<?php echo htmlspecialchars($rec['place'] ?? '', ENT_QUOTES); ?>"
                            data-kafan="<?php echo htmlspecialchars($rec['kafan_kit'] ?? '', ENT_QUOTES); ?>"
                            data-digging="<?php echo floatval($rec['digging']); ?>"
                            data-tea="<?php echo floatval($rec['tea']); ?>"
                            data-truck="<?php echo floatval($rec['truck']); ?>"
                            data-other="<?php echo floatval($rec['other']); ?>"
                            data-total="<?php echo $total_orig; ?>"
                            data-returned="<?php echo $total_ret; ?>"
                            data-remaining="<?php echo $row_rem; ?>"
                            data-remarks="<?php echo htmlspecialchars($rec['remarks'] ?? '', ENT_QUOTES); ?>"
                        >
                            <td class="no-print" style="vertical-align:middle;">
                                <input type="checkbox" class="receipt-chk" style="width:16px;height:16px;cursor:pointer;">
                            </td>
                            <td class="fw-bold text-muted"><?php echo $rowCount; ?></td>
                            <td class="text-start">
                                <?php if($can_edit): ?>
                                <input type="hidden" name="records[<?php echo $idx; ?>][id]" value="<?php echo $rec['id']; ?>">
                                <?php endif; ?>
                                <input type="text" name="records[<?php echo $idx; ?>][name]" value="<?php echo $s_name; ?>" class="table-input fw-bold text-dark" <?php echo $ro; ?>>
                            </td>
                            <td>
                                <span class="d-none d-print-inline print-date-val"><?php echo $formatted_date; ?></span>
                                <input type="date" name="records[<?php echo $idx; ?>][death_date]" value="<?php echo $s_death_date; ?>" class="table-input text-center font-monospace d-print-none" <?php echo $ro; ?>>
                            </td>
                            <td><input type="text" name="records[<?php echo $idx; ?>][place]" value="<?php echo $s_place; ?>" class="table-input text-center" <?php echo $ro; ?>></td>
                            <td><input type="text" name="records[<?php echo $idx; ?>][kafan_kit]" value="<?php echo $s_kafan; ?>" class="table-input text-center" <?php echo $ro; ?>></td>
                            <td><input type="number" step="0.01" name="records[<?php echo $idx; ?>][digging]" value="<?php echo $rec['digging']; ?>" class="table-input text-center font-monospace amt-field" data-col="digging" <?php echo $ro; ?>></td>
                            <td><input type="number" step="0.01" name="records[<?php echo $idx; ?>][tea]" value="<?php echo $rec['tea']; ?>" class="table-input text-center font-monospace amt-field" data-col="tea" <?php echo $ro; ?>></td>
                            <td><input type="number" step="0.01" name="records[<?php echo $idx; ?>][truck]" value="<?php echo $rec['truck']; ?>" class="table-input text-center font-monospace amt-field" data-col="truck" <?php echo $ro; ?>></td>
                            <td><input type="number" step="0.01" name="records[<?php echo $idx; ?>][other]" value="<?php echo $rec['other']; ?>" class="table-input text-center font-monospace amt-field" data-col="other" <?php echo $ro; ?>></td>
                            <td class="font-monospace fw-bold text-dark"><input type="text" class="table-input text-center fw-bold total-field font-monospace" readonly tabindex="-1"></td>
                            <td class="font-monospace fw-bold"><?php echo $total_ret > 0 ? number_format($total_ret, 0) : '-'; ?></td>
                            <td class="font-monospace fw-bold"><?php echo $row_rem > 0 ? number_format($row_rem, 0) : '-'; ?></td>
                            <td class="col-remarks"><textarea name="records[<?php echo $idx; ?>][remarks]" class="table-input small" rows="1" <?php echo $ro; ?>><?php echo $s_remarks; ?></textarea></td>
                            <td class="no-print">
                                <?php if($can_edit): ?>
                                    <?php if ($total_orig > 0 && $row_rem > 0): ?>
                                        <button type="button" class="btn btn-sm btn-outline-warning p-1" title="رقم واپسی (Return Amount)" onclick="openReturnModal(<?php echo $rec['id']; ?>, <?php echo floatval($rec['digging']); ?>, <?php echo floatval($rec['tea']); ?>, <?php echo floatval($rec['truck']); ?>, <?php echo floatval($rec['other']); ?>, <?php echo floatval($rec['ret_digging']); ?>, <?php echo floatval($rec['ret_tea']); ?>, <?php echo floatval($rec['ret_truck']); ?>, <?php echo floatval($rec['ret_other']); ?>)">
                                            <i class="fas fa-undo"></i>
                                        </button>
                                    <?php elseif ($total_orig > 0 && $row_rem == 0): ?>
                                        <span class="badge bg-success small"><i class="fas fa-check"></i> واپس</span>
                                    <?php endif; ?>
                                    <a href="funeral_record.php?delete_id=<?php echo $rec['id']; ?>&year=<?php echo $current_year; ?>" class="btn btn-sm btn-outline-danger p-1" title="حذف" onclick="return confirm('کیا آپ واقعی یہ ریکارڈ حذف کرنا چاہتے ہیں؟')"><i class="fas fa-trash"></i></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <?php if($can_edit): 
                            $newIdx = 9000;
                        ?>
                        <tr class="bg-light no-print">
                            <td class="no-print" style="vertical-align:middle;"></td>
                            <td class="fw-bold text-success">+</td>
                            <td><input type="text" name="records[<?php echo $newIdx; ?>][name]" placeholder="نیا نام درج کریں..." class="table-input"></td>
                            <td><input type="date" name="records[<?php echo $newIdx; ?>][death_date]" value="<?php echo date('Y-m-d'); ?>" class="table-input text-center"></td>
                            <td><input type="text" name="records[<?php echo $newIdx; ?>][place]" placeholder="مقام" class="table-input text-center"></td>
                            <td><input type="text" name="records[<?php echo $newIdx; ?>][kafan_kit]" placeholder="-" class="table-input text-center"></td>
                            <td><input type="number" step="0.01" name="records[<?php echo $newIdx; ?>][digging]" class="table-input text-center amt-field" data-col="digging"></td>
                            <td><input type="number" step="0.01" name="records[<?php echo $newIdx; ?>][tea]" class="table-input text-center amt-field" data-col="tea"></td>
                            <td><input type="number" step="0.01" name="records[<?php echo $newIdx; ?>][truck]" class="table-input text-center amt-field" data-col="truck"></td>
                            <td><input type="number" step="0.01" name="records[<?php echo $newIdx; ?>][other]" class="table-input text-center amt-field" data-col="other"></td>
                            <td><input type="text" class="table-input text-center fw-bold total-field font-monospace" readonly tabindex="-1"></td>
                            <td class="text-muted">-</td>
                            <td class="text-muted">-</td>
                            <td class="col-remarks"><textarea name="records[<?php echo $newIdx; ?>][remarks]" placeholder="تفصیل..." class="table-input small" rows="1"></textarea></td>
                            <td class="no-print"></td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot class="no-print">
                        <tr>
                            <td colspan="15" class="text-start p-2">
                                <?php if($can_edit): ?>
                                <button type="button" class="btn btn-sm btn-success" onclick="addRecordRow()"><i class="fas fa-plus me-1"></i> نیا رو شامل کریں (+ Add Row)</button>
                                <button type="submit" name="save_funeral" class="btn btn-sm btn-primary ms-2"><i class="fas fa-save me-1"></i> تمام ڈیٹا محفوظ کریں (Save All Data)</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- SUMMARY FOOTER BOX (English) -->
            <div class="mt-4 border p-3 rounded bg-light funeral-summary-box">
                <div class="print-only-summary-header" dir="ltr">
                    <div class="d-flex justify-content-between align-items-center">
                        <img src="logo.jpeg" alt="Logo" class="header-logo">
                        <div class="text-center flex-grow-1 px-2">
                            <div class="urdu-font report-org-title"><?php echo htmlspecialchars($org_name_ur); ?></div>
                            <div class="report-org-en-title"><?php echo htmlspecialchars($org_name_en); ?></div>
                        </div>
                        <div class="text-end report-date-box" style="min-width: 135px;">Date: <?php echo date('d/m/Y'); ?></div>
                    </div>
                </div>
                <h6 class="fw-bold mb-2 text-dark text-decoration-underline">Summary of Funeral and Burial (<?php echo htmlspecialchars($report_period_label); ?><span class="print-month-label-mirror"></span>) :</h6>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm text-center align-middle mb-0 bg-white" id="summaryTable">
                        <thead class="table-secondary fw-bold small">
                            <tr>
                                <th>Category</th>
                                <th>No. of Death</th>
                                <th>Kafan Kit</th>
                                <th>Grave Digging</th>
                                <th>Tea & Juice</th>
                                <th>Shazor Truck</th>
                                <th>Other (دیگر)</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="fw-bold">
                                <td class="text-start">Total Amount</td>
                                <td id="sum_death">0</td>
                                <td id="sum_kit">0</td>
                                <td id="sum_digging" class="font-monospace">Rs. 0</td>
                                <td id="sum_tea" class="font-monospace">Rs. 0</td>
                                <td id="sum_truck" class="font-monospace">Rs. 0</td>
                                <td id="sum_other" class="font-monospace">Rs. 0</td>
                                <td id="sum_grand_total" class="font-monospace text-primary">Rs. 0</td>
                            </tr>
                            <tr class="fw-bold text-success">
                                <td class="text-start">Returned Amount</td>
                                <td>-</td>
                                <td>-</td>
                                <?php $ret_ro = $can_edit ? '' : 'readonly'; ?>
                                <td><input type="number" step="0.01" name="ret_digging" value="<?php echo (float)($summary['ret_digging'] ?? 0); ?>" class="table-input text-center fw-bold text-success font-monospace" id="ret_digging" <?php echo $ret_ro; ?>></td>
                                <td><input type="number" step="0.01" name="ret_tea" value="<?php echo (float)($summary['ret_tea'] ?? 0); ?>" class="table-input text-center fw-bold text-success font-monospace" id="ret_tea" <?php echo $ret_ro; ?>></td>
                                <td><input type="number" step="0.01" name="ret_truck" value="<?php echo (float)($summary['ret_truck'] ?? 0); ?>" class="table-input text-center fw-bold text-success font-monospace" id="ret_truck" <?php echo $ret_ro; ?>></td>
                                <td><input type="number" step="0.01" name="ret_other" value="<?php echo (float)($summary['ret_other'] ?? 0); ?>" class="table-input text-center fw-bold text-success font-monospace" id="ret_other" <?php echo $ret_ro; ?>></td>
                                <td id="ret_total" class="font-monospace text-success">Rs. 0</td>
                            </tr>
                            <tr class="fw-bold table-warning text-dark fs-6">
                                <td class="text-start">Total Net Expense</td>
                                <td id="fin_death">0</td>
                                <td id="fin_kit">0</td>
                                <td id="fin_digging" class="font-monospace">Rs. 0</td>
                                <td id="fin_tea" class="font-monospace">Rs. 0</td>
                                <td id="fin_truck" class="font-monospace">Rs. 0</td>
                                <td id="fin_other" class="font-monospace">Rs. 0</td>
                                <td id="fin_total" class="font-monospace text-danger">Rs. 0</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- SIGNATURES SECTION -->
            <div class="mt-4 pt-3 signatures-section" dir="ltr">
                <div class="funeral-signatures-grid" style="font-family: Arial, sans-serif;">
                    <div class="funeral-sig-item">
                        <div class="funeral-sig-space"></div>
                        <div class="funeral-sig-name">Fawad Hussain</div>
                    </div>
                    <div class="funeral-sig-item">
                        <div class="funeral-sig-space"></div>
                        <div class="funeral-sig-name">Syed Haris Shah</div>
                    </div>
                    <div class="funeral-sig-item">
                        <div class="funeral-sig-space"></div>
                        <div class="funeral-sig-name">M Kamil Shah</div>
                    </div>
                    <div class="funeral-sig-item">
                        <div class="funeral-sig-space"></div>
                        <div class="funeral-sig-name">Syed Afiat Hussain Shah</div>
                    </div>
                </div>
            </div>

            <!-- FOOTER WITH URL -->
            <div class="funeral-print-footer" dir="ltr">
                <span>Tanzeem Funeral &amp; Burial Records (<?php echo htmlspecialchars($current_year === 'overall' ? 'Overall' : $current_year); ?>)</span>
                <span>URL: <?php echo htmlspecialchars($current_page_url, ENT_QUOTES, 'UTF-8'); ?></span>
                <span>Printed: <?php echo date('d/m/Y'); ?></span>
            </div>
        </div>
    </form>
    <?php endif; ?>

    <!-- ==================== VIEW 2: URDU YEARLY & PERIODICAL SUMMARY ==================== -->
    <?php if($current_view === 'summary'): ?>
    <div class="card p-4 mb-4 shadow-sm border-0 urdu-summary-box" dir="rtl">
        
        <!-- HEADER EXACTLY AS REQUESTED -->
        <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-4">
            <div class="fw-bold fs-6">
                <strong>تاریخ (Date):</strong> <?php echo date('d/m/Y'); ?>
            </div>
            <div class="text-center">
                <h3 class="fw-bold mb-0 urdu-font" style="font-size: 1.8rem;">"فوتگی کی مکمل تفصیل"</h3>
                <small class="text-muted">تجہیز و تکفین فنڈ کے سالانہ و ششماہی خلاصہ جات</small>
            </div>
            <div style="min-width: 100px;">
                <img src="logo.jpeg" alt="Logo" style="height: 50px;" class="header-logo no-print">
            </div>
        </div>

        <?php 
        $period_sr = 0;
        foreach($period_groups as $pkey => $pg): 
            $period_sr++;
        ?>
        <!-- Individual Period Section -->
        <div class="mb-4">
            <h5 class="fw-bold mb-2 urdu-font text-dark text-start" style="font-size: 1.35rem; padding-right: 5px;">
                <?php echo $pg['label']; ?>
            </h5>
            <div class="table-responsive">
                <table class="table table-bordered text-center align-middle mb-0" style="border: 2px solid #000; font-size: 1.15rem;">
                    <thead style="background-color: #f8fafc; border-bottom: 2px solid #000;">
                        <tr>
                            <th style="width: 15%; font-weight: bold;">شمار</th>
                            <th style="width: 25%; font-weight: bold;">اموات کی تعداد۔</th>
                            <th style="width: 20%; font-weight: bold;">مستفیدین</th>
                            <th style="width: 20%; font-weight: bold;">واپس کی گئی امداد</th>
                            <th style="width: 20%; font-weight: bold;">"مستفیدین کفن"</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr style="font-size: 1.25rem; font-weight: 600;">
                            <td><?php echo $period_sr; ?></td>
                            <td><?php echo $pg['deaths']; ?></td>
                            <td><?php echo $pg['beneficiaries']; ?></td>
                            <td><?php echo $pg['returned']; ?></td>
                            <td><?php echo $pg['kafan']; ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- GRAND TOTAL TABLE -->
        <div class="mt-4">
            <div class="table-responsive">
                <table class="table table-bordered text-center align-middle mb-0" style="border: 2.5px solid #000; background: #fffbe6; font-size: 1.25rem;">
                    <tbody>
                        <tr class="fw-bold" style="font-size: 1.35rem; border-top: 2px solid #000;">
                            <td style="width: 15%; background: #fef08a;">ٹوٹل</td>
                            <td style="width: 25%;"><?php echo $period_grand['deaths']; ?></td>
                            <td style="width: 20%;"><?php echo $period_grand['beneficiaries']; ?></td>
                            <td style="width: 20%;"><?php echo $period_grand['returned']; ?></td>
                            <td style="width: 20%;"><?php echo $period_grand['kafan']; ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Financial Breakdown in Summary -->
        <div class="mt-4 pt-3 border-top">
            <div class="row g-2 text-center" dir="rtl">
                <div class="col-md-4">
                    <div class="p-2 border rounded bg-light">
                        <small class="text-muted d-block">کل فنڈ اخراجات (Total Expenses)</small>
                        <strong class="text-dark fs-5 font-monospace">Rs <?php echo number_format($period_grand['exp'], 0); ?>/-</strong>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-2 border rounded bg-light">
                        <small class="text-muted d-block">واپس شدہ رقم (Total Returned)</small>
                        <strong class="text-success fs-5 font-monospace">Rs <?php echo number_format($period_grand['ret'], 0); ?>/-</strong>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-2 border rounded bg-light">
                        <small class="text-muted d-block">خالص تنظیمی خرچ (Net Cost)</small>
                        <strong class="text-danger fs-5 font-monospace">Rs <?php echo number_format($period_grand['net'], 0); ?>/-</strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- SIGNATURES SECTION FOR SUMMARY -->
        <div class="mt-5 pt-3 signatures-section" dir="rtl">
            <div class="funeral-signatures-grid urdu-font">
                <div class="funeral-sig-item">
                    <div class="funeral-sig-space"></div>
                    <div class="funeral-sig-name">سید فواد حسین شاہ</div>
                </div>
                <div class="funeral-sig-item">
                    <div class="funeral-sig-space"></div>
                    <div class="funeral-sig-name">سید حارث شاہ</div>
                </div>
                <div class="funeral-sig-item">
                    <div class="funeral-sig-space"></div>
                    <div class="funeral-sig-name">محمد کامل شاہ</div>
                </div>
                <div class="funeral-sig-item">
                    <div class="funeral-sig-space"></div>
                    <div class="funeral-sig-name">سید عافیت حسین شاہ</div>
                </div>
            </div>
        </div>

        <!-- FOOTER WITH URL -->
        <div class="funeral-print-footer" dir="ltr">
            <span>Tanzeem Funeral Summary</span>
            <span>URL: <?php echo htmlspecialchars($current_page_url, ENT_QUOTES, 'UTF-8'); ?></span>
            <span>Printed: <?php echo date('d/m/Y'); ?></span>
        </div>

    </div>
    <?php endif; ?>

</div>

<!-- ======================== FLOATING SELECTION ACTION BAR ======================== -->
<div id="selectedFloatingBar" class="floating-selection-bar no-print shadow-lg" style="display: none;" dir="rtl">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-2 py-1">
        <div class="d-flex align-items-center gap-2 text-white">
            <span class="badge bg-warning text-dark fs-6 px-2" id="selectedCountBadge">0</span>
            <span class="fw-bold small">ریکارڈ منتخب شدہ</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-danger btn-sm fw-bold pulse-btn btn-direct-pdf" onclick="downloadSelectedPDFDirect()">
                <i class="fas fa-file-pdf me-1"></i> ڈاؤنلوڈ PDF ڈائریکٹ
            </button>
            <button type="button" class="btn btn-success btn-sm fw-bold" onclick="printSelectedReceipt()">
                <i class="fas fa-receipt me-1"></i> رسید پرنٹ
            </button>
            <button type="button" class="btn btn-outline-light btn-sm rounded-circle px-2" onclick="clearAllSelections()" title="انتخاب ختم کریں">
                <i class="fas fa-times"></i>
            </button>
        </div>
    </div>
</div>

<!-- Return Amount Modal -->
<div class="modal fade" id="returnModal" tabindex="-1" aria-labelledby="returnModalLabel" aria-hidden="true" dir="rtl">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content shadow border-0">
      <div class="modal-header bg-success text-white py-2">
        <h6 class="modal-title fw-bold" id="returnModalLabel"><i class="fas fa-undo me-1"></i> رقم واپسی درج کریں (Return Amount)</h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form id="returnForm" method="GET">
        <div class="modal-body p-3">
          <input type="hidden" name="return_id" id="modal_return_id">
          <input type="hidden" name="year" value="<?php echo $current_year; ?>">
          <input type="hidden" name="view" value="<?php echo $current_view; ?>">
          
          <p class="text-muted small mb-3">
            لواحقین کی طرف سے واپس کی جانے والی رقم درج کریں تاکہ یہ خلاصہ میں شامل ہو جائے۔
          </p>
          
          <div class="row g-2">
              <div class="col-6 mb-2">
                <label class="form-label small fw-bold">قبر کھدائی (Max: <span id="max_digging_label">0</span>)</label>
                <input type="number" step="0.01" min="0" name="digging" id="modal_digging" class="form-control form-control-sm font-monospace" required>
              </div>
              <div class="col-6 mb-2">
                <label class="form-label small fw-bold">چائے و شربت (Max: <span id="max_tea_label">0</span>)</label>
                <input type="number" step="0.01" min="0" name="tea" id="modal_tea" class="form-control form-control-sm font-monospace" required>
              </div>
              <div class="col-6 mb-2">
                <label class="form-label small fw-bold">شہزور ٹرک (Max: <span id="max_truck_label">0</span>)</label>
                <input type="number" step="0.01" min="0" name="truck" id="modal_truck" class="form-control form-control-sm font-monospace" required>
              </div>
              <div class="col-6 mb-2">
                <label class="form-label small fw-bold">دیگر (Max: <span id="max_other_label">0</span>)</label>
                <input type="number" step="0.01" min="0" name="other" id="modal_other" class="form-control form-control-sm font-monospace" required>
              </div>
          </div>
        </div>
        <div class="modal-footer bg-light d-flex justify-content-between py-2">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">منسوخ</button>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-warning btn-sm fw-bold" onclick="setFullReturn()">مکمل واپسی (Full Return)</button>
            <button type="submit" class="btn btn-success btn-sm fw-bold">محفوظ کریں</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ======================== FUNERAL RECEIPT MODAL ======================== -->
<div class="modal fade" id="receiptModal" tabindex="-1" aria-hidden="true" dir="rtl">
  <div class="modal-dialog modal-dialog-centered" style="max-width: 820px;">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header bg-success text-white py-2 px-3">
        <h6 class="modal-title fw-bold" style="font-family:'Jameel Noori Nastaleeq','Noto Nastaliq Urdu',serif; font-size: 17px;"><i class="fas fa-file-invoice-dollar me-2"></i>تجہیز و تکفین فنڈ — اخراجات سمری بل / رسید واؤچر</h6>
        <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-3" id="receiptPreviewBody" style="max-height: 78vh; overflow-y: auto; background: #f8f9fa;">
        <!-- Filled by JS -->
      </div>
      <div class="modal-footer py-2 gap-2 bg-light">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">بند کریں</button>
        <button type="button" class="btn btn-danger btn-sm fw-bold btn-direct-pdf" onclick="downloadSelectedPDFDirect()">
          <i class="fas fa-file-pdf me-1"></i> ڈائریکٹ PDF ڈاؤنلوڈ
        </button>
        <button type="button" class="btn btn-success btn-sm fw-bold" onclick="printReceiptDirect()">
          <i class="fas fa-print me-1"></i> پرنٹ / PDF محفوظ کریں
        </button>
      </div>
    </div>
  </div>
</div>

<!-- html2pdf Library for 1-Click Direct PDF Download -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

<script>
function switchView(viewName) {
    window.location.href = 'funeral_record.php?year=<?php echo $current_year; ?>&view=' + viewName;
}

/* -------- Receipt & Selection Helpers -------- */
function toggleAllReceipt(master) {
    document.querySelectorAll('.receipt-chk').forEach(chk => {
        const tr = chk.closest('tr');
        if (tr && tr.style.display !== 'none' && !tr.classList.contains('bg-light')) {
            chk.checked = master.checked;
        } else if (!master.checked) {
            chk.checked = false;
        }
    });
    onReceiptSelectionChange();
}

function onReceiptSelectionChange() {
    const selected = document.querySelectorAll('.receipt-chk:checked');
    const count = selected.length;
    
    const floatingBar = document.getElementById('selectedFloatingBar');
    const badge = document.getElementById('selectedCountBadge');
    const headerBtn = document.getElementById('btnDirectPdfHeader');
    const receiptBtn = document.getElementById('btnReceipt');

    if (badge) badge.innerText = count;

    if (count > 0) {
        if (floatingBar) {
            floatingBar.style.display = 'block';
        }
        if (headerBtn) {
            headerBtn.classList.remove('d-none');
            headerBtn.innerHTML = `<i class="fas fa-file-pdf me-1"></i> ڈاؤنلوڈ PDF ڈائریکٹ (${count})`;
        }
        if (receiptBtn) {
            receiptBtn.classList.add('btn-pulse');
        }
    } else {
        if (floatingBar) {
            floatingBar.style.display = 'none';
        }
        if (headerBtn) {
            headerBtn.classList.add('d-none');
        }
        if (receiptBtn) {
            receiptBtn.classList.remove('btn-pulse');
        }
        const checkAll = document.getElementById('checkAll');
        if (checkAll) checkAll.checked = false;
    }
}

function clearAllSelections() {
    document.querySelectorAll('.receipt-chk').forEach(chk => chk.checked = false);
    const checkAll = document.getElementById('checkAll');
    if (checkAll) checkAll.checked = false;
    onReceiptSelectionChange();
}

document.addEventListener('change', function(e) {
    if (e.target && e.target.classList.contains('receipt-chk')) {
        onReceiptSelectionChange();
    }
});

function fmt(n) {
    const v = parseFloat(n) || 0;
    return v > 0 ? 'Rs. ' + v.toLocaleString('en-PK', {maximumFractionDigits:0}) : '—';
}

function buildReceiptHTML(rows) {
    const today = new Date().toLocaleDateString('en-GB').split('/').join('/');
    const orgName = '<?php echo addslashes(htmlspecialchars($org_name_ur ?? "تنظیم اولاد حضرت حاجی بہادرؒ، کوہاٹ")); ?>';
    const orgEn  = '<?php echo addslashes($org_name_en ?? "Tanzeem Aulad-e-Hazrat Haji Bahadur (R.A)"); ?>';

    let totalDigging = 0;
    let totalTea = 0;
    let totalTruck = 0;
    let totalOther = 0;
    let totalOrig = 0;
    let totalRet = 0;
    let totalRem = 0;

    let trs = '';

    rows.forEach((row, idx) => {
        const d = row.dataset;
        const digging  = parseFloat(d.digging) || 0;
        const tea      = parseFloat(d.tea) || 0;
        const truck    = parseFloat(d.truck) || 0;
        const other    = parseFloat(d.other) || 0;
        const total    = parseFloat(d.total) || 0;
        const returned = parseFloat(d.returned) || 0;
        const remaining= parseFloat(d.remaining) || 0;

        totalDigging += digging;
        totalTea     += tea;
        totalTruck   += truck;
        totalOther   += other;
        totalOrig    += total;
        totalRet     += returned;
        totalRem     += remaining;

        trs += `
        <tr style="border-bottom: 1px solid #000;">
            <td style="padding: 6px 2px; font-weight: 700; font-size: 10.5px; text-align: center; border: 1px solid #000;">${idx + 1}</td>
            <td style="padding: 6px 6px; font-weight: 800; font-size: 14.5px; text-align: right; border: 1px solid #000; color: #000;">${d.name}</td>
            <td style="padding: 6px 3px; font-family: Arial, sans-serif; font-size: 11px; text-align: center; border: 1px solid #000; direction: ltr;">${d.date || '—'}</td>
            <td style="padding: 6px 4px; font-size: 11.5px; text-align: center; border: 1px solid #000;">${d.place || '—'}</td>
            <td style="padding: 6px 3px; font-size: 11.5px; text-align: center; border: 1px solid #000;">${d.kafan || '—'}</td>
            <td style="padding: 6px 3px; font-family: Arial, sans-serif; text-align: center; border: 1px solid #000;">${digging > 0 ? digging.toLocaleString('en-PK') : '-'}</td>
            <td style="padding: 6px 3px; font-family: Arial, sans-serif; text-align: center; border: 1px solid #000;">${tea > 0 ? tea.toLocaleString('en-PK') : '-'}</td>
            <td style="padding: 6px 3px; font-family: Arial, sans-serif; text-align: center; border: 1px solid #000;">${truck > 0 ? truck.toLocaleString('en-PK') : '-'}</td>
            <td style="padding: 6px 3px; font-family: Arial, sans-serif; text-align: center; border: 1px solid #000;">${other > 0 ? other.toLocaleString('en-PK') : '-'}</td>
            <td style="padding: 6px 4px; font-family: Arial, sans-serif; font-weight: 800; text-align: center; border: 1px solid #000; background: #f0fdf4; color: #0f5132;">${total > 0 ? total.toLocaleString('en-PK') : '0'}</td>
        </tr>`;
    });

    const singlePageSummary = `
    <div class="summary-receipt-page" style="width: 100%; box-sizing: border-box; background: #ffffff; border: 2px solid #0f172a; border-radius: 4px; padding: 16px 18px; font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', Arial, sans-serif; direction: rtl;">
        
        <!-- Header -->
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px;">
            <img src="logo.jpeg" alt="Logo" style="height: 52px; width: 52px; border-radius: 50%; object-fit: contain; border: 1px solid #cbd5e1;">
            <div style="text-align: center; flex-grow: 1; padding: 0 12px;">
                <div style="font-size: 21px; font-weight: 800; color: #0f172a; line-height: 1.2;">${orgName}</div>
                <div style="font-family: Arial, sans-serif; font-size: 10px; font-weight: 700; color: #475569; letter-spacing: 0.8px; text-transform: uppercase; direction: ltr; margin-top: 2px;">${orgEn}</div>
                <div style="display: inline-block; background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 20px; padding: 2px 16px; font-size: 13.5px; font-weight: 800; margin-top: 4px; color: #0f172a;">
                    تجہیز و تکفین فنڈ — اخراجات سمری بل رسید
                </div>
            </div>
            <div style="text-align: left; font-size: 11px; font-family: Arial, sans-serif; min-width: 110px; direction: ltr; font-weight: 700; color: #0f172a; line-height: 1.5; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 4px 8px;">
                <div><span style="color:#64748b;">Date:</span> ${today}</div>
                <div><span style="color:#64748b;">Total Deaths:</span> ${rows.length}</div>
            </div>
        </div>

        <!-- Single Page Summary Table (A4 Fixed Width 100%) -->
        <table style="width: 100%; border-collapse: collapse; font-size: 11px; border: 2px solid #0f172a; margin-bottom: 12px; table-layout: fixed;">
            <thead>
                <tr style="background: #1e293b; color: #ffffff; text-align: center;">
                    <th style="padding: 6px 1px; width: 3%; border: 1px solid #000; vertical-align: middle; font-size: 10.5px; font-weight: 800;">#</th>
                    <th style="padding: 6px 6px; width: 29%; border: 1px solid #000; vertical-align: middle; text-align: right; font-size: 13px; font-weight: 800;">نام مرحوم</th>
                    <th style="padding: 6px 2px; width: 12%; border: 1px solid #000; vertical-align: middle; font-size: 11.5px; font-weight: 800;">تاریخ وفات</th>
                    <th style="padding: 6px 3px; width: 10%; border: 1px solid #000; vertical-align: middle; font-size: 11.5px; font-weight: 800;">مقام</th>
                    <th style="padding: 6px 2px; width: 7%; border: 1px solid #000; vertical-align: middle; font-size: 11.5px; font-weight: 800;">کفن</th>
                    <th style="padding: 6px 2px; width: 7%; border: 1px solid #000; vertical-align: middle; font-size: 11.5px; font-weight: 800;">کھدائی</th>
                    <th style="padding: 6px 2px; width: 7%; border: 1px solid #000; vertical-align: middle; font-size: 11.5px; font-weight: 800;">چائے</th>
                    <th style="padding: 6px 2px; width: 7%; border: 1px solid #000; vertical-align: middle; font-size: 11.5px; font-weight: 800;">ٹرک</th>
                    <th style="padding: 6px 2px; width: 6%; border: 1px solid #000; vertical-align: middle; font-size: 11.5px; font-weight: 800;">دیگر</th>
                    <th style="padding: 6px 3px; width: 12%; border: 1px solid #000; background: #0f172a; vertical-align: middle; font-size: 12px; font-weight: 800; color: #fde047;">کل خرچ</th>
                </tr>
            </thead>
            <tbody>
                ${trs}
            </tbody>
            <tfoot>
                <tr style="background: #e2e8f0; font-weight: 800; font-size: 11.5px; border-top: 2px solid #000; page-break-inside: avoid;">
                    <td colspan="5" style="padding: 6px 8px; text-align: center; border: 1px solid #000; font-size: 12.5px; font-weight: 800;">
                        میزان / کل رقم
                    </td>
                    <td style="padding: 6px 2px; text-align: center; font-family: Arial, sans-serif; border: 1px solid #000;">${totalDigging > 0 ? totalDigging.toLocaleString('en-PK') : '0'}</td>
                    <td style="padding: 6px 2px; text-align: center; font-family: Arial, sans-serif; border: 1px solid #000;">${totalTea > 0 ? totalTea.toLocaleString('en-PK') : '0'}</td>
                    <td style="padding: 6px 2px; text-align: center; font-family: Arial, sans-serif; border: 1px solid #000;">${totalTruck > 0 ? totalTruck.toLocaleString('en-PK') : '0'}</td>
                    <td style="padding: 6px 2px; text-align: center; font-family: Arial, sans-serif; border: 1px solid #000;">${totalOther > 0 ? totalOther.toLocaleString('en-PK') : '0'}</td>
                    <td style="padding: 6px 3px; text-align: center; font-family: Arial, sans-serif; font-size: 12.5px; border: 1px solid #000; background: #166534; color: #ffffff; font-weight: 900;">
                        Rs. ${totalOrig.toLocaleString('en-PK')}
                    </td>
                </tr>
            </tfoot>
        </table>

        <!-- Total Highlights Box -->
        <div style="background: #f8fafc; border: 1.5px solid #0f172a; border-radius: 4px; padding: 8px 14px; margin-bottom: 14px; page-break-inside: avoid;">
            <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12.5px; font-weight: 800;">
                <div>
                    <span>کل تعداد اموات: <strong>${rows.length}</strong></span>
                    ${totalRet > 0 ? `<span style="margin-right: 18px; color: #15803d;">واپس شدہ امداد: <strong>Rs. ${totalRet.toLocaleString('en-PK')}</strong></span>` : ''}
                </div>
                <div style="font-size: 13px; color: #166534;">
                    <span>کل قابل ادائیگی رقم: </span>
                    <span style="font-family: Arial, sans-serif; font-weight: 900; background: #166534; color: #fff; padding: 3px 12px; border-radius: 4px; direction: ltr; display: inline-block;">
                        Rs. ${totalRem > 0 ? totalRem.toLocaleString('en-PK') : totalOrig.toLocaleString('en-PK')}
                    </span>
                </div>
            </div>
        </div>

        <!-- Signatures Section -->
        <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-top: 32px; padding-top: 8px; font-size: 17px; font-weight: 800; color: #000; page-break-inside: avoid;">
            <div style="text-align: center; width: 45%;">
                <div style="border-bottom: 2px solid #000; width: 90%; margin: 0 auto 8px auto; height: 38px;"></div>
                <div>دستخط پیش کنندہ / نگران فنڈ</div>
                <div style="font-family: Arial, sans-serif; font-size: 12px; font-weight: 700; color: #334155; direction: ltr; margin-top: 2px;">(Prepared By)</div>
            </div>
            <div style="text-align: center; width: 45%;">
                <div style="border-bottom: 2px solid #000; width: 90%; margin: 0 auto 8px auto; height: 38px;"></div>
                <div>دستخط خازن / صدر تنظیم</div>
                <div style="font-family: Arial, sans-serif; font-size: 12px; font-weight: 700; color: #334155; direction: ltr; margin-top: 2px;">(Verified & Paid By)</div>
            </div>
        </div>

        <!-- Footer Note with Page URL -->
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 6px; font-size: 10.5px; color: #334155; margin-top: 18px; font-family: Arial, sans-serif; border-top: 1px dashed #94a3b8; padding-top: 6px; direction: ltr; page-break-inside: avoid;">
            <span>* Funeral Expense Summary Voucher — Tanzeem System</span>
            <span style="word-break: break-all;">URL: ${String(window.location.href).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')}</span>
        </div>
    </div>`;

    return `<div id="receiptContent" style="width: 100%;">${singlePageSummary}</div>`;
}

function printSelectedReceipt() {
    const selected = [];
    document.querySelectorAll('.receipt-row').forEach(tr => {
        const chk = tr.querySelector('.receipt-chk');
        if (chk && chk.checked) selected.push(tr);
    });

    if (selected.length === 0) {
        alert('براہ کرم کم از کم ایک ریکارڈ منتخب کریں۔\n(Please select at least one record)');
        return;
    }

    document.getElementById('receiptPreviewBody').innerHTML = buildReceiptHTML(selected);
    const modal = new bootstrap.Modal(document.getElementById('receiptModal'));
    modal.show();
}

function printReceiptDirect() {
    let receiptContent = document.getElementById('receiptContent');
    if (!receiptContent) {
        const selected = [];
        document.querySelectorAll('.receipt-row').forEach(tr => {
            const chk = tr.querySelector('.receipt-chk');
            if (chk && chk.checked) selected.push(tr);
        });
        if (selected.length === 0) {
            alert('براہ کرم کم از کم ایک ریکارڈ منتخب کریں۔\n(Please select at least one record)');
            return;
        }
        document.getElementById('receiptPreviewBody').innerHTML = buildReceiptHTML(selected);
        receiptContent = document.getElementById('receiptContent');
    }

    const todayStr = new Date().toLocaleDateString('en-GB').split('/').join('_');
    const docTitle = 'تجہیز_و_تکفین_سمری_بل_' + todayStr;

    const win = window.open('', '_blank', 'width=800,height=900');
    win.document.write(`<!DOCTYPE html><html lang="ur" dir="rtl"><head><title>${docTitle}</title>
    <link href="https://cdn.jsdelivr.net/npm/jameel-noori@1.1.2/jameel-noori.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&display=swap" rel="stylesheet">
    <style>
        @page {
            size: A4 portrait;
            margin: 8mm 10mm;
        }
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        body {
            margin: 0;
            padding: 10px;
            font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', Arial, sans-serif;
            background: #ffffff;
            direction: rtl;
        }
        .summary-receipt-page {
            width: 100% !important;
            max-width: 100% !important;
            min-width: 0 !important;
        }
        @media print {
            body { padding: 0 !important; }
            .summary-receipt-page { border: 2px solid #000000 !important; }
        }
    </style></head><body>`);
    win.document.write(receiptContent.innerHTML);
    win.document.write(`</body></html>`);
    win.document.close();
    win.focus();
    setTimeout(() => { win.print(); }, 700);
}

/* 1-Click Direct Download PDF of Selected Records (Full A4 without truncation) */
function downloadSelectedPDFDirect() {
    const selected = [];
    document.querySelectorAll('.receipt-row').forEach(tr => {
        const chk = tr.querySelector('.receipt-chk');
        if (chk && chk.checked) selected.push(tr);
    });

    if (selected.length === 0) {
        alert('براہ کرم کم از کم ایک ریکارڈ منتخب کریں۔\n(Please select at least one record)');
        return;
    }

    const receiptHTML = buildReceiptHTML(selected);

    // Visual button loading state
    const actionBtns = document.querySelectorAll('.btn-direct-pdf');
    actionBtns.forEach(btn => {
        btn.dataset.origHtml = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> PDF تیار ہو رہا ہے...';
        btn.disabled = true;
    });

    const yr = '<?php echo $current_year === 'overall' ? 'OVERALL' : $current_year; ?>';
    const todayStr = new Date().toLocaleDateString('en-GB').split('/').join('_');
    const pdfFileName = 'Funeral_Receipt_' + yr + '_' + todayStr + '.pdf';

    // Mount container at 0,0 behind viewport (avoids coordinate displacement in html2canvas)
    const container = document.createElement('div');
    container.id = 'directPdfWrapper';
    container.style.position = 'fixed';
    container.style.left = '0';
    container.style.top = '0';
    container.style.width = '780px';
    container.style.background = '#ffffff';
    container.style.padding = '0';
    container.style.margin = '0';
    container.style.zIndex = '-99999';
    container.style.visibility = 'visible';
    container.style.opacity = '1';
    container.innerHTML = receiptHTML;
    document.body.appendChild(container);

    const targetEl = container.querySelector('#receiptContent') || container;

    function resetBtns() {
        if (container && container.parentNode) {
            container.parentNode.removeChild(container);
        }
        actionBtns.forEach(btn => {
            btn.innerHTML = btn.dataset.origHtml || '<i class="fas fa-file-pdf me-1"></i> ڈاؤنلوڈ PDF ڈائریکٹ';
            btn.disabled = false;
        });
    }

    setTimeout(() => {
        if (typeof html2pdf !== 'undefined') {
            const opt = {
                margin: [8, 8, 8, 8],
                filename: pdfFileName,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: {
                    scale: 2,
                    useCORS: true,
                    letterRendering: true,
                    logging: false,
                    backgroundColor: '#ffffff'
                },
                jsPDF: {
                    unit: 'mm',
                    format: 'a4',
                    orientation: 'portrait'
                },
                pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
            };

            html2pdf().set(opt).from(targetEl).save().then(() => {
                resetBtns();
            }).catch(err => {
                console.error('html2pdf download error:', err);
                resetBtns();
                printReceiptDirect();
            });
        } else {
            resetBtns();
            printReceiptDirect();
        }
    }, 200);
}

/* Full Report Direct PDF Download (Landscape Legal Multi-Page matching uploaded PDF) */
function escapeReportHtml(str) {
    return String(str == null ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function downloadFullReportPDF(triggerBtn) {
    const visibleRows = [];
    const checkedBoxes = document.querySelectorAll('#recordTable tbody tr.receipt-row .receipt-chk:checked');
    const useCheckedOnly = checkedBoxes.length > 0;

    document.querySelectorAll('#recordTable tbody tr.receipt-row').forEach(tr => {
        if (tr.style.display === 'none') return;
        const chk = tr.querySelector('.receipt-chk');
        if (useCheckedOnly && (!chk || !chk.checked)) return;

        const nameInp = tr.querySelector('input[name*="[name]"]');
        const nameVal = (nameInp ? nameInp.value : (tr.dataset.name || '')).trim();
        if (!nameVal) return;

        const dateTextEl = tr.querySelector('.print-date-val');
        const dateInp = tr.querySelector('input[type="date"]');
        let dateStr = dateTextEl ? dateTextEl.textContent.trim() : '';
        if ((!dateStr || dateStr === '-') && dateInp && dateInp.value && dateInp.value !== '0000-00-00') {
            dateStr = dateInp.value.split('-').reverse().join('/');
        }
        const placeVal = (tr.querySelector('input[name*="[place]"]')?.value || tr.dataset.place || '-').trim();
        const kafanVal = (tr.querySelector('input[name*="[kafan_kit]"]')?.value || tr.dataset.kafan || '').trim();
        const diggingVal = parseFloat(tr.querySelector('[data-col="digging"]')?.value || tr.dataset.digging || 0) || 0;
        const teaVal = parseFloat(tr.querySelector('[data-col="tea"]')?.value || tr.dataset.tea || 0) || 0;
        const truckVal = parseFloat(tr.querySelector('[data-col="truck"]')?.value || tr.dataset.truck || 0) || 0;
        const otherVal = parseFloat(tr.querySelector('[data-col="other"]')?.value || tr.dataset.other || 0) || 0;
        const totalVal = diggingVal + teaVal + truckVal + otherVal;
        const retVal = parseFloat(tr.dataset.returned || 0) || 0;
        const remVal = Math.max(0, totalVal - retVal);
        const remarksVal = (tr.querySelector('textarea[name*="[remarks]"]')?.value || tr.dataset.remarks || '').trim();

        visibleRows.push({
            year: tr.dataset.year || '',
            name: nameVal,
            date: dateStr || '-',
            place: placeVal || '-',
            kafan: kafanVal || '-',
            digging: diggingVal,
            tea: teaVal,
            truck: truckVal,
            other: otherVal,
            total: totalVal,
            returned: retVal,
            remaining: remVal,
            remarks: remarksVal
        });
    });

    if (visibleRows.length === 0) {
        alert('پرنٹ / ڈاؤنلوڈ کرنے کے لیے کوئی ریکارڈ موجود نہیں ہے۔');
        return;
    }

    const origHtml = triggerBtn ? triggerBtn.innerHTML : '';
    if (triggerBtn) {
        triggerBtn.disabled = true;
        triggerBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> PDF بن رہا ہے...';
    }

    const periodLabel = <?php echo json_encode($report_period_label); ?> + (document.getElementById('printMonthLabel')?.textContent || '');
    const orgUr = <?php echo json_encode($org_name_ur); ?>;
    const orgEn = <?php echo json_encode($org_name_en); ?>;
    const isOverallMode = <?php echo $current_year === 'overall' ? 'true' : 'false'; ?>;
    const pageUrl = escapeReportHtml(window.location.href);
    const todayStr = '<?php echo date('d/m/Y'); ?>';

    function bannerHtml(subTitle) {
        return `
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #000; padding-bottom:6px; margin-bottom:8px; direction:ltr;">
            <img src="logo.jpeg" alt="Logo" style="height:56px; width:auto;">
            <div style="text-align:center; flex:1; padding:0 12px;">
                <div style="font-family:'Jameel Noori Nastaleeq','Noto Nastaliq Urdu',serif; font-size:21px; font-weight:800; color:#000; line-height:1.25;">${escapeReportHtml(orgUr)}</div>
                <div style="font-family:'Times New Roman',serif; font-size:15px; font-weight:800; letter-spacing:0.4px; color:#000;">${escapeReportHtml(orgEn)}</div>
                ${subTitle ? `<div style="font-family:'Times New Roman',serif; font-size:15px; font-weight:800; text-decoration:underline; margin-top:2px; color:#000;">${escapeReportHtml(subTitle)}</div>` : ''}
            </div>
            <div style="min-width:120px; text-align:right; font-family:Arial,sans-serif; font-size:11.5px; font-weight:700; color:#000;">Date: ${todayStr}</div>
        </div>`;
    }

    // Chunk rows cleanly across Landscape Legal pages so no row gets sliced across page edges
    const pages = [];
    const maxWeightPerPage = 12;
    let currentChunk = [];
    let currentWeight = 0;
    let lastYearInStream = null;
    const yearCounts = {};
    visibleRows.forEach(r => { if (r.year) yearCounts[r.year] = (yearCounts[r.year] || 0) + 1; });

    visibleRows.forEach((row, index) => {
        const needsYearHeader = isOverallMode && row.year && row.year !== lastYearInStream;
        const rowExtraWeight = (row.remarks.length > 48 ? 0.4 : 0) + (row.name.length > 34 ? 0.35 : 0);
        const addedWeight = 1 + (needsYearHeader ? 0.8 : 0) + rowExtraWeight;
        if (currentChunk.length > 0 && currentWeight + addedWeight > maxWeightPerPage) {
            pages.push(currentChunk);
            currentChunk = [];
            currentWeight = 0;
        }
        if (needsYearHeader) {
            lastYearInStream = row.year;
            currentChunk.push({ isGroupHeader: true, year: row.year, count: yearCounts[row.year] || 0 });
            currentWeight += 0.8;
        }
        currentChunk.push({ isGroupHeader: false, sno: index + 1, row: row });
        currentWeight += 1 + rowExtraWeight;
    });
    if (currentChunk.length > 0) pages.push(currentChunk);

    let pagesHtml = '';
    const totalPdfPages = pages.length + 1;
    const tableHeadCols = `
        <tr style="background:#f8fafc; color:#000; font-weight:800; font-size:11px; text-align:center;">
            <th style="width:2.5%; border:1.5px solid #000; padding:4px 1px; font-size:10px;">S.#</th>
            <th style="width:23%; border:1.5px solid #000; padding:5px 5px; font-size:12px;">Deceased Name<br>نام مرحوم</th>
            <th style="width:7.5%; border:1.5px solid #000; padding:5px 2px;">Date<br>تاریخ وفات</th>
            <th style="width:8.5%; border:1.5px solid #000; padding:5px 3px;">Place<br>مقام</th>
            <th style="width:4%; border:1.5px solid #000; padding:5px 2px;">Kafan<br>کفن</th>
            <th style="width:6%; border:1.5px solid #000; padding:5px 2px;">Digging<br>قبر کھدائی</th>
            <th style="width:6%; border:1.5px solid #000; padding:5px 2px;">Tea/Juice<br>چائے و شربت</th>
            <th style="width:6%; border:1.5px solid #000; padding:5px 2px;">Shazar<br>شہزور ٹرک</th>
            <th style="width:4.5%; border:1.5px solid #000; padding:5px 2px;">Other<br>بھوسہ/دیگر</th>
            <th style="width:6.5%; border:1.5px solid #000; padding:5px 2px;">Total<br>کل رقم</th>
            <th style="width:6%; border:1.5px solid #000; padding:5px 2px;">Returned<br>واپس شدہ</th>
            <th style="width:6%; border:1.5px solid #000; padding:5px 2px;">Balance<br>بقایا</th>
            <th style="width:13.5%; border:1.5px solid #000; padding:5px 4px;">Remarks<br>تفصیل</th>
        </tr>`;

    pages.forEach((chunk, pIdx) => {
        let tbodyHtml = '';
        chunk.forEach(item => {
            if (item.isGroupHeader) {
                tbodyHtml += `
                <tr>
                    <td colspan="13" style="border:1.5px solid #000; background:#e2e8f0; color:#000; font-weight:800; font-size:11.5px; text-align:center; padding:4px 8px;">
                        Year ${escapeReportHtml(item.year)} Records — سال ${escapeReportHtml(item.year)} کے ریکارڈز (Total: ${item.count})
                    </td>
                </tr>`;
            } else {
                const r = item.row;
                tbodyHtml += `
                <tr style="font-size:10.5px; color:#000; background:#fff;">
                    <td style="border:1px solid #000; padding:3px 1px; text-align:center; font-weight:700; font-size:9.5px;">${item.sno}</td>
                    <td style="border:1px solid #000; padding:4px 6px; text-align:left; font-weight:800; font-size:12px;">${escapeReportHtml(r.name)}</td>
                    <td style="border:1px solid #000; padding:4px 2px; text-align:center; white-space:nowrap;">${escapeReportHtml(r.date)}</td>
                    <td style="border:1px solid #000; padding:4px 3px; text-align:center;">${escapeReportHtml(r.place)}</td>
                    <td style="border:1px solid #000; padding:4px 2px; text-align:center;">${escapeReportHtml(r.kafan)}</td>
                    <td style="border:1px solid #000; padding:4px 2px; text-align:center;">${r.digging > 0 ? r.digging.toLocaleString('en-PK') : '-'}</td>
                    <td style="border:1px solid #000; padding:4px 2px; text-align:center;">${r.tea > 0 ? r.tea.toLocaleString('en-PK') : '-'}</td>
                    <td style="border:1px solid #000; padding:4px 2px; text-align:center;">${r.truck > 0 ? r.truck.toLocaleString('en-PK') : '-'}</td>
                    <td style="border:1px solid #000; padding:4px 2px; text-align:center;">${r.other > 0 ? r.other.toLocaleString('en-PK') : '-'}</td>
                    <td style="border:1px solid #000; padding:4px 2px; text-align:center; font-weight:700;">${r.total > 0 ? r.total.toLocaleString('en-PK') + '/-' : '0'}</td>
                    <td style="border:1px solid #000; padding:4px 2px; text-align:center;">${r.returned > 0 ? r.returned.toLocaleString('en-PK') : '-'}</td>
                    <td style="border:1px solid #000; padding:4px 2px; text-align:center; font-weight:700;">${r.remaining > 0 ? r.remaining.toLocaleString('en-PK') : '-'}</td>
                    <td style="border:1px solid #000; padding:4px 4px; text-align:left; font-size:10px;">${escapeReportHtml(r.remarks)}</td>
                </tr>`;
            }
        });

        pagesHtml += `
        <div style="width:1130px; min-height:690px; background:#fff; padding:8px 10px; box-sizing:border-box; display:flex; flex-direction:column; justify-content:space-between; page-break-after:always; direction:ltr;">
            <div>
                ${bannerHtml('Details of Fund for Funeral and Burial Process (' + periodLabel + ')')}
                <table style="width:100%; border-collapse:collapse; border:2px solid #000; table-layout:fixed; font-family:Arial,'Noto Nastaliq Urdu',sans-serif;">
                    <thead>${tableHeadCols}</thead>
                    <tbody>${tbodyHtml}</tbody>
                </table>
            </div>
            <div style="display:flex; justify-content:space-between; font-family:Arial,sans-serif; font-size:10px; color:#334155; border-top:1px solid #94a3b8; padding-top:4px; margin-top:8px;">
                <span>URL: ${pageUrl}</span>
                <span>Page ${pIdx + 1} of ${totalPdfPages}</span>
            </div>
        </div>`;
    });

    const sumDeath = document.getElementById('sum_death')?.innerText || visibleRows.length;
    const sumKit = document.getElementById('sum_kit')?.innerText || '0';
    const sumDigging = document.getElementById('sum_digging')?.innerText || 'Rs. 0';
    const sumTea = document.getElementById('sum_tea')?.innerText || 'Rs. 0';
    const sumTruck = document.getElementById('sum_truck')?.innerText || 'Rs. 0';
    const sumOther = document.getElementById('sum_other')?.innerText || 'Rs. 0';
    const sumGrand = document.getElementById('sum_grand_total')?.innerText || 'Rs. 0';

    const rDigging = parseFloat(document.getElementById('ret_digging')?.value || 0) || 0;
    const rTea = parseFloat(document.getElementById('ret_tea')?.value || 0) || 0;
    const rTruck = parseFloat(document.getElementById('ret_truck')?.value || 0) || 0;
    const rOther = parseFloat(document.getElementById('ret_other')?.value || 0) || 0;
    const rTotal = document.getElementById('ret_total')?.innerText || ('Rs. ' + (rDigging + rTea + rTruck + rOther).toLocaleString());

    const fDeath = document.getElementById('fin_death')?.innerText || sumDeath;
    const fKit = document.getElementById('fin_kit')?.innerText || sumKit;
    const fDigging = document.getElementById('fin_digging')?.innerText || 'Rs. 0';
    const fTea = document.getElementById('fin_tea')?.innerText || 'Rs. 0';
    const fTruck = document.getElementById('fin_truck')?.innerText || 'Rs. 0';
    const fOther = document.getElementById('fin_other')?.innerText || 'Rs. 0';
    const fTotal = document.getElementById('fin_total')?.innerText || 'Rs. 0';

    pagesHtml += `
    <div style="width:1130px; min-height:690px; background:#fff; padding:8px 10px; box-sizing:border-box; display:flex; flex-direction:column; justify-content:space-between; direction:ltr;">
        <div>
            ${bannerHtml('')}
            <h4 style="font-family:Arial,sans-serif; font-size:18px; font-weight:800; text-decoration:underline; margin:16px 0 12px 0; color:#000;">
                Summary of Funeral and Burial (${escapeReportHtml(periodLabel)}) :
            </h4>
            <table style="width:100%; border-collapse:collapse; border:2px solid #000; font-family:'Noto Nastaliq Urdu',Arial,sans-serif; font-size:13px; text-align:center;">
                <thead>
                    <tr style="background:#f1f5f9; font-weight:800; color:#000;">
                        <th style="border:1.5px solid #000; padding:8px; text-align:left;">Category</th>
                        <th style="border:1.5px solid #000; padding:8px;">No. of Death</th>
                        <th style="border:1.5px solid #000; padding:8px;">Kafan Kit</th>
                        <th style="border:1.5px solid #000; padding:8px;">Grave Digging</th>
                        <th style="border:1.5px solid #000; padding:8px;">Tea &amp; Juice</th>
                        <th style="border:1.5px solid #000; padding:8px;">Shazor Truck</th>
                        <th style="border:1.5px solid #000; padding:8px;">بھوسہ / Other</th>
                        <th style="border:1.5px solid #000; padding:8px;">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr style="font-weight:700; color:#000;">
                        <td style="border:1px solid #000; padding:8px; text-align:left;">Total Amount</td>
                        <td style="border:1px solid #000; padding:8px;">${escapeReportHtml(sumDeath)}</td>
                        <td style="border:1px solid #000; padding:8px;">${escapeReportHtml(sumKit)}</td>
                        <td style="border:1px solid #000; padding:8px;">${escapeReportHtml(sumDigging)}</td>
                        <td style="border:1px solid #000; padding:8px;">${escapeReportHtml(sumTea)}</td>
                        <td style="border:1px solid #000; padding:8px;">${escapeReportHtml(sumTruck)}</td>
                        <td style="border:1px solid #000; padding:8px;">${escapeReportHtml(sumOther)}</td>
                        <td style="border:1px solid #000; padding:8px;">${escapeReportHtml(sumGrand)}</td>
                    </tr>
                    <tr style="font-weight:700; color:#15803d;">
                        <td style="border:1px solid #000; padding:8px; text-align:left;">Returned Amount</td>
                        <td style="border:1px solid #000; padding:8px;">-</td>
                        <td style="border:1px solid #000; padding:8px;">-</td>
                        <td style="border:1px solid #000; padding:8px;">Rs. ${rDigging.toLocaleString()}</td>
                        <td style="border:1px solid #000; padding:8px;">Rs. ${rTea.toLocaleString()}</td>
                        <td style="border:1px solid #000; padding:8px;">Rs. ${rTruck.toLocaleString()}</td>
                        <td style="border:1px solid #000; padding:8px;">Rs. ${rOther.toLocaleString()}</td>
                        <td style="border:1px solid #000; padding:8px;">${escapeReportHtml(rTotal)}</td>
                    </tr>
                    <tr style="font-weight:800; color:#000; background:#fef9c3; font-size:14px;">
                        <td style="border:1.5px solid #000; padding:9px; text-align:left;">Total Net Expense</td>
                        <td style="border:1.5px solid #000; padding:9px;">${escapeReportHtml(fDeath)}</td>
                        <td style="border:1.5px solid #000; padding:9px;">${escapeReportHtml(fKit)}</td>
                        <td style="border:1.5px solid #000; padding:9px;">${escapeReportHtml(fDigging)}</td>
                        <td style="border:1.5px solid #000; padding:9px;">${escapeReportHtml(fTea)}</td>
                        <td style="border:1.5px solid #000; padding:9px;">${escapeReportHtml(fTruck)}</td>
                        <td style="border:1.5px solid #000; padding:9px;">${escapeReportHtml(fOther)}</td>
                        <td style="border:1.5px solid #000; padding:9px;">${escapeReportHtml(fTotal)}</td>
                    </tr>
                </tbody>
            </table>

            <!-- Large 4 Signatures -->
            <div style="display:flex; justify-content:space-between; align-items:flex-end; gap:26px; margin-top:46px; padding-top:14px; border-top:2px solid #000; font-family:Arial,sans-serif;">
                <div style="flex:1; text-align:center;">
                    <div style="height:46px; border-bottom:2px solid #000; width:92%; margin:0 auto 8px auto;"></div>
                    <div style="font-size:16px; font-weight:800; color:#000;">Fawad Hussain</div>
                </div>
                <div style="flex:1; text-align:center;">
                    <div style="height:46px; border-bottom:2px solid #000; width:92%; margin:0 auto 8px auto;"></div>
                    <div style="font-size:16px; font-weight:800; color:#000;">Syed Haris Shah</div>
                </div>
                <div style="flex:1; text-align:center;">
                    <div style="height:46px; border-bottom:2px solid #000; width:92%; margin:0 auto 8px auto;"></div>
                    <div style="font-size:16px; font-weight:800; color:#000;">M Kamil Shah</div>
                </div>
                <div style="flex:1; text-align:center;">
                    <div style="height:46px; border-bottom:2px solid #000; width:92%; margin:0 auto 8px auto;"></div>
                    <div style="font-size:16px; font-weight:800; color:#000;">Syed Afiat Hussain Shah</div>
                </div>
            </div>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; border-top:1.5px solid #000; padding-top:6px; margin-top:18px; font-family:Arial,sans-serif; font-size:11px; font-weight:600; color:#000;">
            <span>Tanzeem Funeral &amp; Burial Records (${escapeReportHtml(periodLabel)})</span>
            <span>URL: ${pageUrl}</span>
            <span>Page ${totalPdfPages} of ${totalPdfPages} | Printed: ${todayStr}</span>
        </div>
    </div>`;

    const holder = document.createElement('div');
    holder.style.cssText = 'position:absolute;left:0;top:0;width:1130px;background:#fff;z-index:-99999;pointer-events:none;';
    holder.innerHTML = pagesHtml;
    document.body.appendChild(holder);

    const safeFilePeriod = periodLabel.replace(/[^a-zA-Z0-9_-]+/g, '_');
    const outFileName = 'DETAILS_OF_FUND_FOR_FUNERAL_AND_BURIAL_PROCESS_(' + safeFilePeriod + ')_' + todayStr.replace(/\//g, '-') + '.pdf';

    function doneExport() {
        if (holder && holder.parentNode) holder.parentNode.removeChild(holder);
        if (triggerBtn) {
            triggerBtn.disabled = false;
            triggerBtn.innerHTML = origHtml;
        }
    }

    setTimeout(() => {
        if (typeof html2pdf !== 'undefined') {
            html2pdf().set({
                margin: [5, 7, 5, 7],
                filename: outFileName,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true, letterRendering: true, logging: false, backgroundColor: '#ffffff', scrollX: 0, scrollY: 0, windowWidth: 1160 },
                jsPDF: { unit: 'mm', format: [330.2, 215.9], orientation: 'landscape' },
                pagebreak: { mode: ['css', 'legacy'] }
            }).from(holder).save().then(doneExport).catch(err => {
                console.error('Full report PDF export failed:', err);
                doneExport();
                downloadPDF();
            });
        } else {
            doneExport();
            downloadPDF();
        }
    }, 200);
}

/* Save as PDF with Automated Heading & Date Range */
function downloadPDF() {
    const checkedBoxes = document.querySelectorAll('#recordTable tbody tr .receipt-chk:checked');
    const hasSelection = checkedBoxes.length > 0;
    const hiddenUncheckedRows = [];
    const hiddenYearHeadings = [];

    if (hasSelection) {
        const checkedYears = {};
        document.querySelectorAll('#recordTable tbody tr.receipt-row').forEach(tr => {
            const chk = tr.querySelector('.receipt-chk');
            if (chk && !chk.checked && tr.style.display !== 'none') {
                tr.style.display = 'none';
                hiddenUncheckedRows.push(tr);
            } else if (chk && chk.checked && tr.style.display !== 'none' && tr.dataset.year) {
                checkedYears[tr.dataset.year] = true;
            }
        });
        document.querySelectorAll('#recordTable tbody tr.year-group-heading').forEach(tr => {
            const yg = tr.getAttribute('data-year-group');
            if (tr.style.display !== 'none' && !checkedYears[yg]) {
                tr.style.display = 'none';
                hiddenYearHeadings.push(tr);
            }
        });
    }

    let minD = null, maxD = null;
    document.querySelectorAll('#recordTable tbody tr').forEach(tr => {
        if (tr.style.display === 'none' || tr.classList.contains('bg-light')) return;
        const dateInp = tr.querySelector('input[type="date"]');
        let dStr = dateInp ? dateInp.value.trim() : '';
        if (dStr && dStr !== '0000-00-00') {
            if (!minD || dStr < minD) minD = dStr;
            if (!maxD || dStr > maxD) maxD = dStr;
        }
    });

    const yr = <?php echo json_encode($report_period_label); ?>;
    let fromStr = minD ? minD.split('-').reverse().join('-') : 'Start';
    let toStr = maxD ? maxD.split('-').reverse().join('-') : '<?php echo date('d-m-Y'); ?>';

    const pdfFileName = "DETAILS_OF_FUND_FOR_FUNERAL_AND_BURIAL_PROCESS_(" + yr.replace(/\s+/g, '_') + ")_From_" + fromStr + "_To_" + toStr;

    // Set document title so browser "Save as PDF" immediately uses this exact filename
    const origTitle = document.title;
    document.title = pdfFileName;

    let restored = false;
    function restoreAfterPrint() {
        if (restored) return;
        restored = true;
        if (hiddenUncheckedRows.length > 0) {
            hiddenUncheckedRows.forEach(tr => tr.style.display = '');
        }
        if (hiddenYearHeadings.length > 0) {
            hiddenYearHeadings.forEach(tr => tr.style.display = '');
        }
        document.title = origTitle;
        window.removeEventListener('afterprint', restoreAfterPrint);
    }
    window.addEventListener('afterprint', restoreAfterPrint);

    printLandscape();

    // Safety fallback only if browser doesn't fire afterprint
    setTimeout(restoreAfterPrint, 60000);
}

/* Force Landscape before print */
function printLandscape() {
    // Inject or update a <style id="force-landscape"> with the correct @page
    let styleEl = document.getElementById('force-landscape');
    if (!styleEl) {
        styleEl = document.createElement('style');
        styleEl.id = 'force-landscape';
        document.head.appendChild(styleEl);
    }
    styleEl.textContent = `
        @page {
            size: 13in 8.5in !important;
            margin: 9mm 12mm !important;
        }
    `;
    window.print();
}

function filterByMonth() {
    const monthFilter = document.getElementById('monthFilter');
    if (!monthFilter) return;
    const selectedMonth = monthFilter.value;
    const monthLabelEl = document.getElementById('printMonthLabel');
    const selectedText = selectedMonth ? (' - ' + monthFilter.options[monthFilter.selectedIndex].text) : '';
    if (monthLabelEl) monthLabelEl.textContent = selectedText;
    document.querySelectorAll('.print-month-label-mirror').forEach(el => { el.textContent = selectedText; });

    const visibleYears = {};
    document.querySelectorAll('#recordTable tbody tr').forEach(tr => {
        const dateInput = tr.querySelector('input[type="date"]');
        if (dateInput) {
            const dateVal = dateInput.value;
            const nameInp = tr.querySelector('input[name*="[name]"]');
            const nameVal = nameInp ? nameInp.value.trim() : '';
            const isRecord = nameVal !== '';

            if (isRecord) {
                const show = (selectedMonth === "") || (dateVal.substring(5, 7) === selectedMonth);
                tr.style.display = show ? "" : "none";
                if (show && tr.dataset.year) visibleYears[tr.dataset.year] = true;
            } else {
                tr.style.display = (selectedMonth === "") ? "" : "none";
            }
        }
    });

    document.querySelectorAll('#recordTable tbody tr.year-group-heading').forEach(tr => {
        const yg = tr.getAttribute('data-year-group');
        tr.style.display = (selectedMonth === "" || visibleYears[yg]) ? "" : "none";
    });

    updateTotals();
}

function updateTotals() {
    let totals = { digging: 0, tea: 0, truck: 0, other: 0, row_total: 0 };
    let count_death = 0; 
    let count_kit = 0; 

    document.querySelectorAll('#recordTable tbody tr').forEach(tr => {
        if (tr.style.display === 'none') return;
        
        const diggingInp = tr.querySelector('[data-col="digging"]');
        const teaInp = tr.querySelector('[data-col="tea"]');
        const truckInp = tr.querySelector('[data-col="truck"]');
        const otherInp = tr.querySelector('[data-col="other"]');
        
        if (!diggingInp) return;
        
        const digging = parseFloat(diggingInp.value) || 0;
        const tea = parseFloat(teaInp.value) || 0;
        const truck = parseFloat(truckInp.value) || 0;
        const other = parseFloat(otherInp.value) || 0;

        const rowSum = digging + tea + truck + other;
        
        const totalFld = tr.querySelector('.total-field');
        if (totalFld) {
            totalFld.value = rowSum > 0 ? rowSum : '';
        }

        totals.digging += digging;
        totals.tea += tea;
        totals.truck += truck;
        totals.other += other;
        totals.row_total += rowSum;

        const nameInp = tr.querySelector('input[name*="[name]"]');
        if(nameInp && nameInp.value.trim() !== '') {
            count_death++;
        }
        
        const kitInp = tr.querySelector('input[name*="[kafan_kit]"]');
        if (kitInp) {
            const kitVal = kitInp.value.toLowerCase().trim();
            if(kitVal !== '' && kitVal !== '-' && kitVal !== '0' && kitVal !== 'no') {
                count_kit++;
            }
        }
    });

    const sumDeath = document.getElementById('sum_death');
    if (sumDeath) sumDeath.innerText = count_death;
    const sumKit = document.getElementById('sum_kit');
    if (sumKit) sumKit.innerText = count_kit;
    
    if (document.getElementById('sum_digging')) document.getElementById('sum_digging').innerText = "Rs. " + totals.digging.toLocaleString();
    if (document.getElementById('sum_tea')) document.getElementById('sum_tea').innerText = "Rs. " + totals.tea.toLocaleString();
    if (document.getElementById('sum_truck')) document.getElementById('sum_truck').innerText = "Rs. " + totals.truck.toLocaleString();
    if (document.getElementById('sum_other')) document.getElementById('sum_other').innerText = "Rs. " + totals.other.toLocaleString();
    if (document.getElementById('sum_grand_total')) document.getElementById('sum_grand_total').innerText = "Rs. " + totals.row_total.toLocaleString();

    const ret_digging = parseFloat(document.getElementById('ret_digging') ? document.getElementById('ret_digging').value : 0) || 0;
    const ret_tea = parseFloat(document.getElementById('ret_tea') ? document.getElementById('ret_tea').value : 0) || 0;
    const ret_truck = parseFloat(document.getElementById('ret_truck') ? document.getElementById('ret_truck').value : 0) || 0;
    const ret_other = parseFloat(document.getElementById('ret_other') ? document.getElementById('ret_other').value : 0) || 0;
    
    const ret_total = ret_digging + ret_tea + ret_truck + ret_other;
    if (document.getElementById('ret_total')) document.getElementById('ret_total').innerText = "Rs. " + ret_total.toLocaleString();

    if (document.getElementById('fin_death')) document.getElementById('fin_death').innerText = count_death;
    if (document.getElementById('fin_kit')) document.getElementById('fin_kit').innerText = count_kit; 
    
    if (document.getElementById('fin_digging')) document.getElementById('fin_digging').innerText = "Rs. " + (totals.digging - ret_digging).toLocaleString();
    if (document.getElementById('fin_tea')) document.getElementById('fin_tea').innerText = "Rs. " + (totals.tea - ret_tea).toLocaleString();
    if (document.getElementById('fin_truck')) document.getElementById('fin_truck').innerText = "Rs. " + (totals.truck - ret_truck).toLocaleString();
    if (document.getElementById('fin_other')) document.getElementById('fin_other').innerText = "Rs. " + (totals.other - ret_other).toLocaleString();
    if (document.getElementById('fin_total')) document.getElementById('fin_total').innerText = "Rs. " + (totals.row_total - ret_total).toLocaleString();
}

function addRecordRow() {
    const tbody = document.querySelector('#recordTable tbody');
    const rowCount = document.querySelectorAll('#recordTable tbody tr.receipt-row').length + 1;
    const tr = document.createElement('tr');
    const uniqueIdx = Date.now();
    tr.className = 'receipt-row';
    tr.innerHTML = `
        <td class="no-print" style="vertical-align:middle;">
            <input type="checkbox" class="receipt-chk" style="width:16px;height:16px;cursor:pointer;">
        </td>
        <td class="fw-bold text-muted">${rowCount}</td>
        <td class="text-start"><input type="text" name="records[new_${uniqueIdx}][name]" class="table-input fw-bold text-dark" placeholder="نام درج کریں..."></td>
        <td><input type="date" name="records[new_${uniqueIdx}][death_date]" value="<?php echo date('Y-m-d'); ?>" class="table-input text-center font-monospace"></td>
        <td><input type="text" name="records[new_${uniqueIdx}][place]" class="table-input text-center" placeholder="مقام"></td>
        <td><input type="text" name="records[new_${uniqueIdx}][kafan_kit]" class="table-input text-center" placeholder="-"></td>
        <td><input type="number" step="0.01" name="records[new_${uniqueIdx}][digging]" class="table-input text-center font-monospace amt-field" data-col="digging"></td>
        <td><input type="number" step="0.01" name="records[new_${uniqueIdx}][tea]" class="table-input text-center font-monospace amt-field" data-col="tea"></td>
        <td><input type="number" step="0.01" name="records[new_${uniqueIdx}][truck]" class="table-input text-center font-monospace amt-field" data-col="truck"></td>
        <td><input type="number" step="0.01" name="records[new_${uniqueIdx}][other]" class="table-input text-center font-monospace amt-field" data-col="other"></td>
        <td class="font-monospace fw-bold text-dark bg-warning bg-opacity-10"><input type="text" class="table-input text-center fw-bold total-field font-monospace" readonly tabindex="-1"></td>
        <td class="text-muted">-</td>
        <td class="text-muted">-</td>
        <td class="col-remarks"><textarea name="records[new_${uniqueIdx}][remarks]" class="table-input small" rows="1" placeholder="تفصیل..."></textarea></td>
        <td class="no-print"></td>
    `;
    const quickRow = tbody.querySelector('tr.bg-light');
    if (quickRow) {
        tbody.insertBefore(tr, quickRow);
    } else {
        tbody.appendChild(tr);
    }
    
    tr.querySelectorAll('input').forEach(inp => {
        inp.addEventListener('input', updateTotals);
    });
}

document.querySelectorAll('input').forEach(inp => {
    inp.addEventListener('input', updateTotals);
});

window.addEventListener('DOMContentLoaded', () => {
    updateTotals();
});

let originalAmounts = { digging: 0, tea: 0, truck: 0, other: 0 };

function openReturnModal(id, digging, tea, truck, other, ret_digging = 0, ret_tea = 0, ret_truck = 0, ret_other = 0) {
    const rem_digging = Math.max(0, digging - ret_digging);
    const rem_tea = Math.max(0, tea - ret_tea);
    const rem_truck = Math.max(0, truck - ret_truck);
    const rem_other = Math.max(0, other - ret_other);

    originalAmounts = { digging: rem_digging, tea: rem_tea, truck: rem_truck, other: rem_other };
    
    document.getElementById('modal_return_id').value = id;
    
    document.getElementById('modal_digging').value = rem_digging;
    document.getElementById('modal_tea').value = rem_tea;
    document.getElementById('modal_truck').value = rem_truck;
    document.getElementById('modal_other').value = rem_other;
    
    document.getElementById('max_digging_label').innerText = rem_digging;
    document.getElementById('max_tea_label').innerText = rem_tea;
    document.getElementById('max_truck_label').innerText = rem_truck;
    document.getElementById('max_other_label').innerText = rem_other;
    
    document.getElementById('modal_digging').max = rem_digging;
    document.getElementById('modal_tea').max = rem_tea;
    document.getElementById('modal_truck').max = rem_truck;
    document.getElementById('modal_other').max = rem_other;
    
    const returnModal = new bootstrap.Modal(document.getElementById('returnModal'));
    returnModal.show();
}

function setFullReturn() {
    document.getElementById('modal_digging').value = originalAmounts.digging;
    document.getElementById('modal_tea').value = originalAmounts.tea;
    document.getElementById('modal_truck').value = originalAmounts.truck;
    document.getElementById('modal_other').value = originalAmounts.other;
    
    document.getElementById('returnForm').submit();
}
</script>

<?php include 'footer.php'; ?>
