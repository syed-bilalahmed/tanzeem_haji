<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('ledger')) { die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view or edit the ledger.</div>"); }
$GLOBALS['screen_preview_mode'] = isset($_GET['print']);

// Default to current month/year
$month = isset($_GET['month']) ? str_pad($_GET['month'], 2, '0', STR_PAD_LEFT) : date('m');
$year = isset($_GET['year']) ? $_GET['year'] : date('Y');
$selected_month_label = date('F', mktime(0, 0, 0, intval($month), 10));

// Carry forward logic cascading starting from January 2025
tanzeem_cascade_carry_over($pdo, $month, $year);


// Fixed Lists
$fixed_income_sources = [
    "تندور کا کرایہ", "دوکاندار جان محمد", "دوکاندار واجد", "دوکاندار ملنگ شاد", 
    "اسلم خاکروب", "دربار صندوق", "مسجد اندرون صندوق", "مسجد بیرون صندوق"
];
$fixed_expense_sources = [
    "مسجد بجلی بل", "دربار گیس بل", "مسجد امام وظیفہ", "مسجد خا دم وظیفہ", "گدی نشین وظیفہ"
];

// Helper to clean amount (handle dashes and blanks)
function clean_amt($val) {
    if (empty($val) || $val == '-') return 0;
    $val = str_replace(',', '', $val);
    if (!is_numeric($val)) return 0;
    return $val;
}

// Move the current ledger month to another month without changing ledger calculations.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['move_month'])) {
    if (!has_permission('ledger_edit')) { die("Access Denied to Move Ledger."); }
    $target_month = intval($_POST['target_month'] ?? 0);
    $target_year = intval($_POST['target_year'] ?? 0);
    if ($target_month < 1 || $target_month > 12 || $target_year < 2024) { die("Invalid target month."); }
    if ((int)$month === $target_month && (int)$year === $target_year) { die("Source and target month cannot be the same."); }

    try {
        $pdo->beginTransaction();
        $source_start = sprintf('%04d-%02d-01', $year, $month);
        $source_end = date('Y-m-d', strtotime($source_start . ' +1 month'));
        $target_start = sprintf('%04d-%02d-01', $target_year, $target_month);
        $target_end = date('Y-m-d', strtotime($target_start . ' +1 month'));
        $target_count = $pdo->prepare("SELECT
            (SELECT COUNT(*) FROM incomes WHERE income_date >= ? AND income_date < ? AND COALESCE(category, '') <> 'Carry Over') +
            (SELECT COUNT(*) FROM expenses WHERE expense_date >= ? AND expense_date < ?)");
        $target_count->execute([$target_start, $target_end, $target_start, $target_end]);
        $has_existing = ((int)$target_count->fetchColumn() > 0);
        $allow_merge = !empty($_POST['allow_merge']);
        if ($has_existing && !$allow_merge) {
            $pdo->rollBack();
            header('Location: monthly_sheet.php?month=' . $month . '&year=' . $year . '&error=target_has_data');
            exit;
        }
        $month_difference = ($target_year - (int)$year) * 12 + ($target_month - (int)$month);
        $pdo->prepare("UPDATE incomes SET income_date = DATE_ADD(income_date, INTERVAL ? MONTH) WHERE income_date >= ? AND income_date < ? AND COALESCE(category, '') <> 'Carry Over'")->execute([$month_difference, $source_start, $source_end]);
        $pdo->prepare("UPDATE expenses SET expense_date = DATE_ADD(expense_date, INTERVAL ? MONTH) WHERE expense_date >= ? AND expense_date < ?")->execute([$month_difference, $source_start, $source_end]);
        $pdo->prepare("DELETE FROM incomes WHERE income_date >= ? AND income_date < ? AND category = 'Carry Over'")->execute([$source_start, $source_end]);
        $pdo->commit();

        tanzeem_cascade_carry_over($pdo, 12, max((int)$year, (int)$target_year), true, false);

        header('Location: monthly_sheet.php?month=' . str_pad($target_month, 2, '0', STR_PAD_LEFT) . '&year=' . $target_year . '&moved=1');
        exit;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        header('Location: monthly_sheet.php?month=' . $month . '&year=' . $year . '&error=transfer_failed');
        exit;
    }
}

include 'header.php';

if (isset($_GET['print'])) {
    echo "<script>tanzeemAutoPrintIfRequested();</script>";
}

// Handle Deletion
if (isset($_GET['delete_action']) && $_GET['delete_action'] === 'delete') {
    if (!has_permission('ledger_edit')) { die("Access Denied to Edit Ledger."); }
    $del_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    $type = isset($_GET['type']) ? $_GET['type'] : '';
    if ($del_id > 0 && ($type === 'income' || $type === 'expense')) {
        $table = ($type === 'income') ? 'incomes' : 'expenses';
        $stmt = $pdo->prepare("DELETE FROM $table WHERE id = ?");
        $stmt->execute([$del_id]);
        tanzeem_cascade_carry_over($pdo, 12, max((int)$year, (int)date('Y')), true, false);
    }
    echo "<script>window.location.href='monthly_sheet.php?month=$month&year=$year';</script>";
    exit;
}

// Handle Saving
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(!has_permission('ledger_edit')) { die("Access Denied to Edit Ledger."); }
    
    $redirect_month = $month;
    $redirect_year = $year;
    
    // Save Incomes
    if (isset($_POST['income'])) {
        foreach ($_POST['income'] as $row_data) {
            $row_id = isset($row_data['id']) ? $row_data['id'] : null;
            $title = $row_data['title'];
            if (empty($title)) continue; // Skip empty rows

            $date = $row_data['date'] ?: "$year-$month-01";
            $cash = clean_amt($row_data['cash']);
            $dargah = clean_amt($row_data['dargah']);
            $qabristan = clean_amt($row_data['qabristan']);
            $masjid = clean_amt($row_data['masjid']);
            $urs = clean_amt($row_data['urs']);
            $is_fixed = in_array($title, $fixed_income_sources) ? 1 : 0;

            if ($date) {
                $d_parts = explode('-', $date);
                if (count($d_parts) === 3) {
                    $r_y = $d_parts[0];
                    $r_m = $d_parts[1];
                    if ($r_y !== $year || $r_m !== $month) {
                        $redirect_month = $r_m;
                        $redirect_year = $r_y;
                    }
                }
            }

            if ($row_id) {
                $check_cat = $pdo->prepare("SELECT category, title FROM incomes WHERE id = ?");
                $check_cat->execute([$row_id]);
                $cat_row = $check_cat->fetch();
                if ($cat_row && ($cat_row['category'] === 'Carry Over' || mb_strpos($cat_row['title'], 'بقایا') !== false || stripos($cat_row['title'], 'Carry Over') !== false || stripos($cat_row['title'], 'Starting Balance') !== false)) {
                    continue;
                }
                $stmt = $pdo->prepare("UPDATE incomes SET income_date = ?, title = ?, amount = ?, dargah_fund = ?, qabristan_fund = ?, masjid_fund = ?, urs_fund = ?, is_fixed = ? WHERE id = ?");
                $stmt->execute([$date, $title, $cash, $dargah, $qabristan, $masjid, $urs, $is_fixed, $row_id]);
            } elseif ($cash > 0 || $dargah > 0 || $qabristan > 0 || $masjid > 0 || $urs > 0) {
                $stmt = $pdo->prepare("INSERT INTO incomes (income_date, title, amount, dargah_fund, qabristan_fund, masjid_fund, urs_fund, is_fixed, category) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Monthly Sheet')");
                $stmt->execute([$date, $title, $cash, $dargah, $qabristan, $masjid, $urs, $is_fixed]);
            }
        }
    }

    // Save Expenses
    if (isset($_POST['expense'])) {
        foreach ($_POST['expense'] as $row_data) {
            $row_id = isset($row_data['id']) ? $row_data['id'] : null;
            $title = $row_data['title'];
            if (empty($title)) continue;

            $date = $row_data['date'] ?: "$year-$month-01";
            $cash = clean_amt($row_data['cash']);
            $dargah = clean_amt($row_data['dargah']);
            $qabristan = clean_amt($row_data['qabristan']);
            $masjid = clean_amt($row_data['masjid']);
            $urs = clean_amt($row_data['urs']);
            $is_fixed = in_array($title, $fixed_expense_sources) ? 1 : 0;
            $cat = in_array($title, $fixed_expense_sources) ? 'Fixed' : 'Monthly Sheet';

            if ($date) {
                $d_parts = explode('-', $date);
                if (count($d_parts) === 3) {
                    $r_y = $d_parts[0];
                    $r_m = $d_parts[1];
                    if ($r_y !== $year || $r_m !== $month) {
                        $redirect_month = $r_m;
                        $redirect_year = $r_y;
                    }
                }
            }

            if ($row_id) {
                $stmt = $pdo->prepare("UPDATE expenses SET expense_date = ?, title = ?, amount = ?, dargah_fund = ?, qabristan_fund = ?, masjid_fund = ?, urs_fund = ?, is_fixed = ? WHERE id = ?");
                $stmt->execute([$date, $title, $cash, $dargah, $qabristan, $masjid, $urs, $is_fixed, $row_id]);
            } elseif ($cash > 0 || $dargah > 0 || $qabristan > 0 || $masjid > 0 || $urs > 0) {
                $stmt = $pdo->prepare("INSERT INTO expenses (expense_date, title, amount, dargah_fund, qabristan_fund, masjid_fund, urs_fund, is_fixed, category) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$date, $title, $cash, $dargah, $qabristan, $masjid, $urs, $is_fixed, $cat]);
            }
        }
    }

    // Save Manual Summary Adjustments
    foreach (['income', 'expense', 'fresh_income'] as $type) {
        if (isset($_POST['manual_'.$type])) {
            $m_data = $_POST['manual_'.$type];
            $m_id = $m_data['id'] ?? null;
            $m_cash = clean_amt($m_data['cash']);
            $m_dargah = clean_amt($m_data['dargah']);
            $m_qabristan = clean_amt($m_data['qabristan']);
            $m_masjid = clean_amt($m_data['masjid']);
            $m_urs = clean_amt($m_data['urs']);
            
            if ($type === 'fresh_income') {
                $table = 'incomes';
                $cat = 'Manual Fresh Summary';
                $title = 'Manual Fresh Summary';
                $date_col = 'income_date';
            } else {
                $table = $type.'s'; // incomes / expenses
                $cat = 'Manual Summary';
                $title = 'Manual Adjustment';
                $date_col = ($type == 'income') ? 'income_date' : 'expense_date';
            }

            $m_date = $m_data['date'] ?: "$year-$month-01";

            if ($m_date) {
                $d_parts = explode('-', $m_date);
                if (count($d_parts) === 3) {
                    $r_y = $d_parts[0];
                    $r_m = $d_parts[1];
                    if ($r_y !== $year || $r_m !== $month) {
                        $redirect_month = $r_m;
                        $redirect_year = $r_y;
                    }
                }
            }

            $has_manual_override = ($m_cash > 0 || $m_dargah > 0 || $m_qabristan > 0 || $m_masjid > 0 || $m_urs > 0);

            if ($m_id) {
                if ($has_manual_override) {
                    $sql = "UPDATE $table SET $date_col=?, amount=?, dargah_fund=?, qabristan_fund=?, masjid_fund=?, urs_fund=? WHERE id=?";
                    $pdo->prepare($sql)->execute([$m_date, $m_cash, $m_dargah, $m_qabristan, $m_masjid, $m_urs, $m_id]);
                } else {
                    $sql = "DELETE FROM $table WHERE id=?";
                    $pdo->prepare($sql)->execute([$m_id]);
                }
            } elseif ($has_manual_override) {
                $sql = "INSERT INTO $table ($date_col, title, amount, dargah_fund, qabristan_fund, masjid_fund, urs_fund, category, is_fixed) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)";
                $pdo->prepare($sql)->execute([$m_date, $title, $m_cash, $m_dargah, $m_qabristan, $m_masjid, $m_urs, $cat]);
            }
        }
    }

    tanzeem_cascade_carry_over($pdo, 12, max((int)$redirect_year, (int)date('Y')), true, false);
    echo "<script>alert('محفوظ ہو گیا'); window.location.href='monthly_sheet.php?month=$redirect_month&year=$redirect_year';</script>";
    exit;
}

// Data Fetching - Sort by Date (Fixed entries still at top if preferred, but user asked for Ascending Order)
// To comply with "ascending order automatically" after save, we sort primarily by date.
$income_data = $pdo->prepare("SELECT * FROM incomes WHERE MONTH(income_date) = ? AND YEAR(income_date) = ? AND category NOT IN ('Manual Summary', 'Manual Fresh Summary') ORDER BY income_date ASC, id ASC");
$income_data->execute([$month, $year]);
$raw_incomes = $income_data->fetchAll();

// Deduplicate any extra Carry Over rows for the current month view
$all_incomes = [];
$seen_carry = false;
foreach ($raw_incomes as $r_inc) {
    $is_c = ($r_inc['category'] ?? '') === 'Carry Over' || (isset($r_inc['title']) && (mb_strpos($r_inc['title'], 'بقایا') !== false || stripos($r_inc['title'], 'Carry Over') !== false || stripos($r_inc['title'], 'Starting Balance') !== false));
    if ($is_c) {
        if ($seen_carry) {
            if (!empty($r_inc['id'])) {
                $del_ex = $pdo->prepare("DELETE FROM incomes WHERE id = ?");
                $del_ex->execute([$r_inc['id']]);
            }
            continue;
        }
        $seen_carry = true;
    }
    $all_incomes[] = $r_inc;
}

$expense_data = $pdo->prepare("SELECT * FROM expenses WHERE MONTH(expense_date) = ? AND YEAR(expense_date) = ? AND category NOT IN ('Manual Summary', 'Manual Fresh Summary') ORDER BY expense_date ASC, id ASC");
$expense_data->execute([$month, $year]);
$all_expenses = $expense_data->fetchAll();

// Fetch Manual Summary Data
$man_inc_stmt = $pdo->prepare("SELECT * FROM incomes WHERE MONTH(income_date) = ? AND YEAR(income_date) = ? AND category = 'Manual Summary' LIMIT 1");
$man_inc_stmt->execute([$month, $year]);
$manual_inc = $man_inc_stmt->fetch() ?: [];

$man_fresh_inc_stmt = $pdo->prepare("SELECT * FROM incomes WHERE MONTH(income_date) = ? AND YEAR(income_date) = ? AND category = 'Manual Fresh Summary' LIMIT 1");
$man_fresh_inc_stmt->execute([$month, $year]);
$manual_fresh_inc = $man_fresh_inc_stmt->fetch() ?: [];

$man_exp_stmt = $pdo->prepare("SELECT * FROM expenses WHERE MONTH(expense_date) = ? AND YEAR(expense_date) = ? AND category = 'Manual Summary' LIMIT 1");
$man_exp_stmt->execute([$month, $year]);
$manual_exp = $man_exp_stmt->fetch() ?: [];

// Prepare Unified Income List (Existing + Missing Fixed)
$income_list = $all_incomes;
$existing_inc_titles = array_column($all_incomes, 'title');
foreach ($fixed_income_sources as $src) {
    if (!in_array($src, $existing_inc_titles)) {
        $income_list[] = [
            'id' => null,
            'income_date' => "$year-$month-01",
            'title' => $src,
            'amount' => 0,
            'dargah_fund' => 0,
            'qabristan_fund' => 0,
            'masjid_fund' => 0,
            'urs_fund' => 0,
            'is_fixed' => 1,
            'category' => ''
        ];
    }
}
usort($income_list, function($a, $b) {
    if($a['income_date'] == $b['income_date']) return ($a['id']??999) - ($b['id']??999);
    return strcmp($a['income_date'], $b['income_date']);
});

// Prepare Unified Expense List (Existing + Missing Fixed)
$expense_list = $all_expenses;
$existing_exp_titles = array_column($all_expenses, 'title');
foreach ($fixed_expense_sources as $src) {
    if (!in_array($src, $existing_exp_titles)) {
        $expense_list[] = [
            'id' => null,
            'expense_date' => "$year-$month-01",
            'title' => $src,
            'amount' => 0,
            'dargah_fund' => 0,
            'qabristan_fund' => 0,
            'masjid_fund' => 0,
            'urs_fund' => 0,
            'is_fixed' => 1,
            'category' => ''
        ];
    }
}
usort($expense_list, function($a, $b) {
    if($a['expense_date'] == $b['expense_date']) return ($a['id']??999) - ($b['id']??999);
    return strcmp($a['expense_date'], $b['expense_date']);
});

$sum_inc = ['cash'=>0,'dargah'=>0,'qabristan'=>0,'masjid'=>0,'urs'=>0];
$sum_exp = ['cash'=>0,'dargah'=>0,'qabristan'=>0,'masjid'=>0,'urs'=>0];
?>

<style>
    @import url('https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&display=swap');
    
    /* Enable sticky table headers: remove overflow clipping from layout parents */
    .main-wrapper,
    .content-wrapper,
    .container,
    .table-responsive {
        overflow: visible !important;
        overflow-x: visible !important;
    }
    
    .card {
        padding: 30px !important;
        transform: none !important;
        transition: none !important;
        overflow: visible !important;
    }
    
    .card:hover {
        transform: none !important;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08) !important;
    }

    /* body font handled by style.css */
    .container { max-width: 95% !important; transition: all 0.3s ease; }
    
    .ledger-table { border: 2px solid #000 !important; width: 100%; margin-bottom: 5px; margin-top: 5px; }
    
    /* Fixed / Sticky Header */
    .ledger-table thead {
        position: -webkit-sticky;
        position: sticky;
        top: 0;
        z-index: 90;
    }

    .ledger-table thead th {
        position: -webkit-sticky !important;
        position: sticky !important;
        top: 0 !important;
        z-index: 90 !important;
        background-color: #343a40 !important;
        color: #fff !important;
        border: 1px solid #222 !important;
        padding: 12px 8px !important;
        font-size: 17px;
        text-align: center;
        background-clip: padding-box;
        box-shadow: inset 0 1px 0 #222, inset 0 -2px 0 #111, 0 3px 6px rgba(0, 0, 0, 0.22) !important;
    }

    /* Distinct thematic colors for each table header */
    #income_table thead th {
        background-color: #198754 !important; /* Green for Income */
        border-color: #0f5132 !important;
    }

    #expense_table thead th {
        background-color: #dc3545 !important; /* Red for Expense */
        border-color: #842029 !important;
    }

    #summary_table thead th {
        background-color: #0d6efd !important; /* Blue for Summary */
        border-color: #084298 !important;
    }

    .ledger-table td { border: 1px solid #222 !important; padding: 8px 8px !important; vertical-align: middle; font-size: 17px; }
    .amt-input { border: none; background: transparent; text-align: center; width: 100%; font-weight: bold; outline: none; font-size: 17px; }
    .amt-input:focus { background: #fff8e1; }
    .ledger-table input[type="date"] {
        border: 1px solid #ced4da !important;
        background-color: #ffffff !important;
        border-radius: 4px !important;
        padding: 5px 8px !important;
        font-size: 14px !important;
        font-weight: normal !important;
        cursor: pointer !important;
        display: inline-block !important;
        width: 145px !important;
        text-align: center !important;
    }
    .total-row td { background-color: #f8f9fa !important; border-top: 3px double #000 !important; font-weight: bold; font-size: 18px; }
    .grand-total-row td { background-color: #e3f2fd !important; border: 2px solid #1976d2 !important; font-weight: bold; font-size: 20px; color: #1565c0 !important; }
    
    .report-header h1 { font-size: 32px !important; }
    .report-header h3 { font-size: 24px !important; padding: 8px 60px !important; }
    
    .print-only-header { display: none; }
    .print-only { display: none; }
    .page-break { display: none; }
    .page-counter { display: none; }
    .signature-row { display: none; }
    .print-footer { display: none; }

    .signature-box { border-top: 1px solid #000; text-align: center; width: 170px; font-size: 10pt; line-height: 1.3; padding-top: 2px; }

    .screen-preview-mode .sidebar,
    .screen-preview-mode .mobile-toggle,
    .screen-preview-mode .sidebar-overlay,
    .screen-preview-mode .no-print,
    .screen-preview-mode #transfer_panel,
    .screen-preview-mode .alert {
        display: none !important;
    }

    .screen-preview-mode .content-wrapper {
        margin-left: 0 !important;
        width: 100% !important;
        padding: 10px !important;
        zoom: 1 !important;
    }

    .screen-preview-mode tr.data-row.empty-row {
        display: none !important;
    }

    .screen-preview-mode #summary_table input::placeholder {
        color: #111 !important;
        opacity: 1 !important;
    }
    .screen-preview-mode #summary_table input.text-success::placeholder {
        color: #198754 !important;
    }
    .screen-preview-mode #summary_table input.text-danger::placeholder {
        color: #dc3545 !important;
    }
    
    @media print { 
        * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        .no-print { display: none !important; } 
        .print-only-header { display: block !important; }
        .print-only { display: block !important; }
        
        .ledger-print-page {
            position: relative;
            height: 244mm;
            box-sizing: border-box;
            page-break-after: always;
            break-after: page;
            padding-bottom: 28mm;
        }
        .ledger-print-page:last-child,
        .ledger-print-page.last-print-page {
            page-break-after: avoid !important;
            break-after: avoid !important;
        }
        .print-footer {
            display: block !important;
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            width: 100%;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        .signature-row { display: flex !important; justify-content: space-between; align-items: flex-end; direction: ltr !important; gap: 24px; margin-top: 0 !important; margin-bottom: 10px !important; page-break-inside: avoid !important; break-inside: avoid !important; }
        .page-break { display: block !important; break-before: page !important; page-break-before: always !important; height: 0; margin: 0 !important; }
        
        .new-page {
            page-break-before: always !important;
            break-before: page !important;
        }
        
        .page-counter { 
            display: block !important;
            width: 100% !important;
            text-align: center !important;
            font-size: 10pt;
            font-weight: 700;
            margin: 2mm 0 0 0 !important;
            padding: 0 !important;
            page-break-inside: avoid;
            direction: ltr !important;
            unicode-bidi: isolate !important;
            letter-spacing: 0.3px;
            font-family: Arial, sans-serif !important;
        }
        
        @page { 
            size: A4 portrait; 
            margin: 10mm 12mm !important;
        }
        
        html, body { margin: 0 !important; padding: 0 !important; width: 100% !important; background: #fff !important; font-size: 11pt; }
        .main-wrapper, .content-wrapper, .container, .card:not(.no-print), form { 
            display: block !important; width: 100% !important; max-width: none !important; 
            margin: 0 !important; padding: 0 !important; border: none !important; box-shadow: none !important; 
            background: #fff !important;
            overflow: visible !important;
        }
        .table-responsive { overflow: visible !important; display: block !important; width: 100% !important; margin: 0 !important; background: #fff !important; }
        
        .report-header { margin-top: 15px !important; margin-bottom: 0px !important; width: 100% !important; padding: 5px 60px 0px 60px !important; border-bottom: none !important; position: relative; box-sizing: border-box !important; page-break-inside: avoid !important; break-inside: avoid !important; background: #fff !important; }
        .report-header img { width: 50px !important; height: 50px !important; right: 0px !important; top: 0px !important; position: absolute !important; }
        .report-header h1 { font-size: 20pt !important; margin: 4px 0 0 !important; font-weight: bold !important; line-height: 1.2 !important; text-align: center !important; }
        .report-header h3 { font-size: 14pt !important; margin: 2px 0 !important; padding: 2px 20px !important; border: 1.5px solid #000 !important; display: inline-block !important; border-radius: 4px !important; background: #f8f9fa !important; white-space: nowrap !important; }
        .report-header .header-subtitle-dynamic { font-size: 12pt !important; margin-top: 1px !important; padding-top: 1px !important; white-space: nowrap !important; }
        .ledger-table { width: 100% !important; border: 2px solid #000 !important; border-collapse: collapse !important; border-spacing: 0 !important; margin: 3px 0 !important; page-break-inside: auto !important; break-inside: auto !important; }
        .ledger-table tr { page-break-inside: avoid !important; break-inside: avoid !important; }
        .ledger-table th, .ledger-table td { border: 1px solid #000 !important; padding: 2px 2px !important; font-size: 13px !important; text-align: center !important; line-height: 1.2 !important; }
        .ledger-table th,
        .ledger-table thead th,
        #income_table thead th,
        #expense_table thead th,
        #summary_table thead th {
            position: static !important;
            box-shadow: none !important;
            background-color: #f0f0f0 !important;
            color: #000 !important;
            font-weight: bold !important;
            font-size: 15px !important;
            text-transform: uppercase;
            border: 1px solid #000 !important;
        }
        
        .amt-input { width: 100% !important; border: none !important; background: transparent !important; font-size: 13px !important; font-weight: bold !important; text-align: center !important; }
        select, input[type="date"], input[type="text"] { border: none !important; appearance: none !important; background: transparent !important; font-size: 13px !important; }
        
        /* Hide date picker indicators on print */
        input[type="date"]::-webkit-calendar-picker-indicator,
        input[type="date"]::-webkit-inner-spin-button,
        input[type="date"]::-webkit-clear-button {
            display: none !important;
            -webkit-appearance: none !important;
        }

        .signature-box { 
            font-size: 12pt !important; 
            page-break-inside: avoid !important; 
            break-inside: avoid !important; 
        }
        
        tr.data-row.empty-row { display: none !important; }
        #summary_table input::placeholder { color: #111 !important; opacity: 1 !important; }
        #summary_table input.text-success::placeholder { color: #198754 !important; }
        #summary_table input.text-danger::placeholder { color: #dc3545 !important; }
        .grand-total-row td { background-color: #e3f2fd !important; font-size: 12pt !important; border: 2.5px solid #000 !important; }
        .print-only { border-top: none !important; }
        
        #income_table td:nth-child(2) input, 
        #expense_table td:nth-child(2) input,
        #summary_table td:nth-child(2),
        .total-row td:first-child,
        .grand-total-row td:first-child {
            font-size: 14px !important;
            font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', 'Segoe UI', sans-serif !important;
            line-height: 1.2 !important;
        }

        .no-print,
        #transfer_panel,
        .card.no-print,
        .alert,
        #transfer_panel * {
            display: none !important;
        }

        body { zoom: 1; }
    }
</style>

<div class="card" dir="rtl">
    <?php if (!empty($GLOBALS['screen_preview_mode'])): ?>
    <div class="d-flex justify-content-between align-items-center mb-3 p-2 bg-light rounded border no-print-preview" style="display:flex !important;" id="previewTopBar">
        <a href="history.php" onclick="return tanzeemGoBack('history.php', event)" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-right me-1"></i> واپس جائیں (Back)</a>
        <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary btn-sm"><i class="fas fa-print me-1"></i> پرنٹ کریں (Print)</button>
    </div>
    <style>@media print { #previewTopBar { display: none !important; } }</style>
    <?php endif; ?>

    <div class="no-print">
        <?php get_org_header("ماہانہ گوشوارہ (Monthly Account Sheet)", $selected_month_label); ?>
    </div>
    <?php if (isset($_GET['moved'])): ?><div class="alert alert-success no-print">منتخب مہینے کا ڈیٹا کامیابی سے منتقل ہو گیا۔</div><?php endif; ?>
    <?php if (isset($_GET['error']) && $_GET['error'] === 'target_has_data'): ?>
        <div class="alert alert-danger no-print">
            <i class="fas fa-exclamation-triangle me-1"></i> ہدف مہینے میں پہلے سے ڈیٹا موجود ہے۔ اگر آپ اس میں ڈیٹا شامل کرنا چاہتے ہیں تو منتقلی باکس میں <strong>"ڈیٹا شامل (Simple Add / Merge) کریں"</strong> کا چیک لگا کر منتقل کریں۔
        </div>
    <?php elseif (isset($_GET['error']) && $_GET['error'] === 'transfer_failed'): ?>
        <div class="alert alert-danger no-print">
            <i class="fas fa-exclamation-circle me-1"></i> ڈیٹا منتقلی میں خرابی پیش آگئی۔ برائے مہربانی دوبارہ کوشش کریں۔
        </div>
    <?php endif; ?>

    <!-- Month Selection & Control Toolbar -->
    <div class="d-flex justify-content-between align-items-center mb-4 no-print flex-wrap gap-3">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="history.php" onclick="return tanzeemGoBack('history.php', event)" class="btn btn-outline-secondary btn-sm tanzeem-back-btn"><i class="fas fa-arrow-right"></i> واپس (Back)</a>
            <h4 class="mb-0">ماہانہ اکاؤنٹ لیجر</h4>
        </div>
        <form class="form-inline d-flex gap-2">
            <select name="month" id="filter_month" class="form-control" onchange="this.form.submit()">
                <?php for ($m=1; $m<=12; $m++) { 
                    $mp = str_pad($m, 2, '0', STR_PAD_LEFT);
                    echo "<option value='$mp' ".($mp==$month?'selected':'').">".date('F', mktime(0, 0, 0, $m, 10))."</option>";
                } ?>
            </select>
            <select name="year" id="filter_year" class="form-control" onchange="this.form.submit()">
                <?php for ($y=2024; $y<=2050; $y++) echo "<option value='$y' ".($y==$year?'selected':'').">$y</option>"; ?>
            </select>
            <button type="submit" class="btn btn-dark">منتخب کریں</button>
        </form>

        <div class="d-flex align-items-center gap-3">
            <?php if (has_permission('ledger_edit')): ?>
            <div class="form-check form-switch bg-warning-subtle px-3 py-1 rounded border border-warning">
                <input class="form-check-input ms-0 me-2" type="checkbox" id="toggle_transfer_mode" onchange="toggleTransferBox(this)">
                <label class="form-check-label fw-bold text-dark cursor-pointer" for="toggle_transfer_mode">
                    <i class="fas fa-exchange-alt text-warning me-1"></i> مہینہ منتقلی (Transfer Mode)
                </label>
            </div>
            <?php endif; ?>

            <div class="form-check form-switch">
                 <input class="form-check-input" type="checkbox" id="show_fs" checked onchange="toggleFS()">
                 <label class="form-check-label fw-bold" for="show_fs">فنانس سیکرٹری دستخط (Show Finance Sec)</label>
            </div>
        </div>
    </div>

    <!-- Collapsible Month Transfer Panel (Only active when transfer mode checkbox is turned ON) -->
    <?php if (has_permission('ledger_edit')): ?>
    <div id="transfer_panel" class="card border border-warning shadow-sm p-3 mb-4 no-print bg-light" style="display: none;">
        <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
            <div class="fw-bold text-dark fs-6">
                <i class="fas fa-exchange-alt text-warning me-1"></i>
                مہینہ ڈیٹا منتقلی (Move / Transfer Month Data):
                <span class="text-primary"><?php echo $selected_month_label . ' ' . $year; ?></span>
            </div>
            <span class="badge bg-warning text-dark"><i class="fas fa-shield-alt me-1"></i> الگ موڈ: یہ صرف منتقلی کے لیے استعمال ہوگا</span>
        </div>
        <form method="POST" class="row g-3 align-items-end" onsubmit="return confirm('کیا آپ واقعی اس پورے مہینے کا ڈیٹا منتخب مہینے میں منتقل کرنا چاہتے ہیں؟');">
            <input type="hidden" name="move_month" value="1">
            <div class="col-md-3">
                <label class="form-label fw-bold small">ہدف مہینہ (Target Month):</label>
                <select name="target_month" class="form-select" required>
                    <?php for ($m=1; $m<=12; $m++): ?>
                        <option value="<?php echo $m; ?>" <?php echo $m === (int)$month ? 'disabled' : ''; ?>>
                            <?php echo date('F', mktime(0, 0, 0, $m, 10)); ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold small">ہدف سال (Target Year):</label>
                <input type="number" name="target_year" class="form-control" value="<?php echo $year; ?>" min="2024" max="2050" required>
            </div>
            <div class="col-md-4">
                <div class="form-check pt-3">
                    <input class="form-check-input" type="checkbox" name="allow_merge" value="1" id="allow_merge_check" checked>
                    <label class="form-check-label small fw-semibold text-dark" for="allow_merge_check">
                        اگر ہدف مہینے میں ڈیٹا موجود ہو تو اس میں شامل (Simple Add / Merge) کریں
                    </label>
                </div>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-warning w-100 fw-bold">
                    <i class="fas fa-arrow-left me-1"></i> اب ڈیٹا منتقل کریں
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <form method="POST" action="monthly_sheet.php?month=<?php echo $month; ?>&year=<?php echo $year; ?>">
        <div class="ledger-print-page">
            <!-- 1. INCOME TABLE -->
            <div class="print-only-header">
                <?php get_org_header("آمدن (Income) - " . $selected_month_label, ""); ?>
            </div>
            <h5 class="mb-1 no-print" style="border-right: 5px solid #198754; padding-right: 10px; font-size: 13px; font-weight: bold;">آمدن (Income)</h5>
            <div class="table-responsive">
                <table class="ledger-table" id="income_table">
                    <thead>
                        <tr>
                            <th width="10%">تاریخ</th>
                            <th>تفصیل آمدن</th>
                            <th width="12%">کیش (Cash)</th>
                            <th width="12%">درگاہ فنڈ</th>
                            <th width="12%">قبرستان فنڈ</th>
                            <th width="12%">مسجد فنڈ</th>
                            <th width="12%">عرس فنڈ</th>
                            <th width="4%" class="no-print">عمل</th>
                        </tr>
                    </thead>
                    <tbody id="income_body">
                        <?php 
                        $inc_idx = 0;
                        $fresh_inc = ['cash' => 0, 'dargah' => 0, 'qabristan' => 0, 'masjid' => 0, 'urs' => 0];
                        $carry_inc = ['cash' => 0, 'dargah' => 0, 'qabristan' => 0, 'masjid' => 0, 'urs' => 0];
                        foreach ($income_list as $v): 
                            $has_data = ($v['amount'] > 0 || $v['dargah_fund'] > 0 || $v['qabristan_fund'] > 0 || $v['masjid_fund'] > 0 || $v['urs_fund'] > 0);
                            $is_fixed_row = in_array($v['title'], $fixed_income_sources);
                            $is_carry_over = (isset($v['category']) && $v['category'] === 'Carry Over')
                                || (isset($v['title']) && (mb_strpos($v['title'], 'بقایا') !== false || stripos($v['title'], 'Carry Over') !== false || stripos($v['title'], 'Starting Balance') !== false));
                            foreach($sum_inc as $k=>$null) {
                                $val = ($k=='cash'?$v['amount']:$v[$k.'_fund']);
                                $sum_inc[$k] += $val;
                                if ($is_carry_over) {
                                    $carry_inc[$k] += $val;
                                } else {
                                    $fresh_inc[$k] += $val;
                                }
                            }
                        ?>
                        <tr class="data-row <?php echo (($v['is_fixed'] || $is_carry_over) && !$has_data) ? 'empty-row' : ''; ?> <?php echo $is_carry_over ? 'table-warning carry-over-row' : ''; ?>" <?php echo $is_carry_over ? 'style="background-color: #fff9c4 !important;"' : ''; ?>>
                            <td><input type="date" name="income[<?php echo $inc_idx; ?>][date]" value="<?php echo $v['income_date']; ?>" class="amt-input" style="font-weight:normal; font-size:small;" <?php echo $is_carry_over ? 'readonly tabindex="-1" onclick="return false;"' : ''; ?>>
                                <?php if($v['id']): ?><input type="hidden" name="income[<?php echo $inc_idx; ?>][id]" value="<?php echo $v['id']; ?>"><?php endif; ?>
                            </td>
                            <td><input type="text" name="income[<?php echo $inc_idx; ?>][title]" value="<?php echo htmlspecialchars($v['title']); ?>" class="amt-input text-end px-2" style="text-align:right !important; <?php echo ($is_fixed_row || $is_carry_over) ? 'font-weight:bold;' : ''; ?> <?php echo $is_carry_over ? 'color:#1565c0;' : ''; ?>" <?php echo $is_carry_over ? 'readonly tabindex="-1"' : ''; ?>></td>
                            <td><input type="text" name="income[<?php echo $inc_idx; ?>][cash]" class="amt-input inc-amt" data-col="cash" value="<?php echo $v['amount'] > 0 ? $v['amount'] : ''; ?>" style="<?php echo $is_carry_over ? 'font-weight:bold; color:#1565c0;' : ''; ?>" <?php echo $is_carry_over ? 'readonly tabindex="-1"' : ''; ?>></td>
                            <td><input type="text" name="income[<?php echo $inc_idx; ?>][dargah]" class="amt-input inc-amt" data-col="dargah" value="<?php echo $v['dargah_fund'] > 0 ? $v['dargah_fund'] : ''; ?>" style="<?php echo $is_carry_over ? 'font-weight:bold; color:#1565c0;' : ''; ?>" <?php echo $is_carry_over ? 'readonly tabindex="-1"' : ''; ?>></td>
                            <td><input type="text" name="income[<?php echo $inc_idx; ?>][qabristan]" class="amt-input inc-amt" data-col="qabristan" value="<?php echo $v['qabristan_fund'] > 0 ? $v['qabristan_fund'] : ''; ?>" style="<?php echo $is_carry_over ? 'font-weight:bold; color:#1565c0;' : ''; ?>" <?php echo $is_carry_over ? 'readonly tabindex="-1"' : ''; ?>></td>
                            <td><input type="text" name="income[<?php echo $inc_idx; ?>][masjid]" class="amt-input inc-amt" data-col="masjid" value="<?php echo $v['masjid_fund'] > 0 ? $v['masjid_fund'] : ''; ?>" style="<?php echo $is_carry_over ? 'font-weight:bold; color:#1565c0;' : ''; ?>" <?php echo $is_carry_over ? 'readonly tabindex="-1"' : ''; ?>></td>
                            <td><input type="text" name="income[<?php echo $inc_idx; ?>][urs]" class="amt-input inc-amt" data-col="urs" value="<?php echo $v['urs_fund'] > 0 ? $v['urs_fund'] : ''; ?>" style="<?php echo $is_carry_over ? 'font-weight:bold; color:#1565c0;' : ''; ?>" <?php echo $is_carry_over ? 'readonly tabindex="-1"' : ''; ?>></td>
                            <td class="no-print text-center">
                                <?php if (has_permission('ledger_edit') && !$is_carry_over): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" style="font-size: 11px;" onclick="deleteRow(this, 'income', <?php echo $v['id'] ?: 'null'; ?>)">
                                        حذف
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php $inc_idx++; endforeach;
                        // Fallback mirror row for legacy/summary-only months (e.g. 2024 & Jan-Nov 2025) so screen & print show actual totals
                        $itemized_fresh_total = $fresh_inc['cash'] + $fresh_inc['dargah'] + $fresh_inc['qabristan'] + $fresh_inc['masjid'] + $fresh_inc['urs'];
                        $man_fresh_disp = [
                            'cash' => (float)($manual_fresh_inc['amount'] ?? 0),
                            'dargah' => (float)($manual_fresh_inc['dargah_fund'] ?? 0),
                            'qabristan' => (float)($manual_fresh_inc['qabristan_fund'] ?? 0),
                            'masjid' => (float)($manual_fresh_inc['masjid_fund'] ?? 0),
                            'urs' => (float)($manual_fresh_inc['urs_fund'] ?? 0),
                        ];
                        $man_fresh_sum = array_sum($man_fresh_disp);
                        if ($man_fresh_sum <= 0 && !empty($manual_inc)) {
                            $man_fresh_disp = [
                                'cash' => max(0.0, (float)($manual_inc['amount'] ?? 0) - $carry_inc['cash']),
                                'dargah' => max(0.0, (float)($manual_inc['dargah_fund'] ?? 0) - $carry_inc['dargah']),
                                'qabristan' => max(0.0, (float)($manual_inc['qabristan_fund'] ?? 0) - $carry_inc['qabristan']),
                                'masjid' => max(0.0, (float)($manual_inc['masjid_fund'] ?? 0) - $carry_inc['masjid']),
                                'urs' => max(0.0, (float)($manual_inc['urs_fund'] ?? 0) - $carry_inc['urs']),
                            ];
                            $man_fresh_sum = array_sum($man_fresh_disp);
                        }
                        $disp_fresh_inc = ($itemized_fresh_total == 0 && $man_fresh_sum > 0) ? $man_fresh_disp : $fresh_inc;
                        $disp_sum_inc = ($itemized_fresh_total == 0 && $man_fresh_sum > 0)
                            ? [
                                'cash' => $disp_fresh_inc['cash'] + $carry_inc['cash'],
                                'dargah' => $disp_fresh_inc['dargah'] + $carry_inc['dargah'],
                                'qabristan' => $disp_fresh_inc['qabristan'] + $carry_inc['qabristan'],
                                'masjid' => $disp_fresh_inc['masjid'] + $carry_inc['masjid'],
                                'urs' => $disp_fresh_inc['urs'] + $carry_inc['urs'],
                            ]
                            : $sum_inc;
                        if ($itemized_fresh_total == 0 && $man_fresh_sum > 0):
                        ?>
                        <tr class="table-info manual-summary-mirror text-center" style="background-color: #e8f5e9 !important; font-weight: bold;">
                            <td>01/<?php echo str_pad($month, 2, '0', STR_PAD_LEFT); ?>/<?php echo $year; ?></td>
                            <td class="text-end px-2 text-success" style="text-align:right !important;">ماہانہ خالص آمدن خلاصہ (Saved Monthly Summary)</td>
                            <td class="text-success"><?php echo $disp_fresh_inc['cash'] > 0 ? number_format($disp_fresh_inc['cash']) : '-'; ?></td>
                            <td class="text-success"><?php echo $disp_fresh_inc['dargah'] > 0 ? number_format($disp_fresh_inc['dargah']) : '-'; ?></td>
                            <td class="text-success"><?php echo $disp_fresh_inc['qabristan'] > 0 ? number_format($disp_fresh_inc['qabristan']) : '-'; ?></td>
                            <td class="text-success"><?php echo $disp_fresh_inc['masjid'] > 0 ? number_format($disp_fresh_inc['masjid']) : '-'; ?></td>
                            <td class="text-success"><?php echo $disp_fresh_inc['urs'] > 0 ? number_format($disp_fresh_inc['urs']) : '-'; ?></td>
                            <td class="no-print text-center"><span class="badge bg-success-subtle text-success border border-success">خلاصہ</span></td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="no-print"><td colspan="8">
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="addRow('income')">+ آمدن درج کریں</button>
                            <?php if (has_permission('ledger_edit')): ?>
                            <a href="ai_income_scan.php?type=income&month=<?php echo $month; ?>&year=<?php echo $year; ?>" class="btn btn-sm btn-outline-primary ms-2"><i class="fas fa-camera-retro me-1"></i> AI رجسٹر تصویر سے اندراج</a>
                            <?php endif; ?>
                        </td></tr>
                        <tr class="text-center" style="background-color: #e8f5e9; font-weight: bold; color: #2e7d32;">
                            <td colspan="2">خالص آمدن اس ماہ (Fresh Income)</td>
                            <td id="fresh_inc_cash"><?php echo number_format($disp_fresh_inc['cash']); ?></td>
                            <td id="fresh_inc_dargah"><?php echo number_format($disp_fresh_inc['dargah']); ?></td>
                            <td id="fresh_inc_qabristan"><?php echo number_format($disp_fresh_inc['qabristan']); ?></td>
                            <td id="fresh_inc_masjid"><?php echo number_format($disp_fresh_inc['masjid']); ?></td>
                            <td id="fresh_inc_urs"><?php echo number_format($disp_fresh_inc['urs']); ?></td>
                            <td class="no-print"></td>
                        </tr>
                        <tr class="total-row text-center">
                            <td colspan="2">کل آمدن مع سابقہ بقایا (Total Income incl. Carry Over)</td>
                            <td id="tot_inc_cash"><?php echo number_format($disp_sum_inc['cash']); ?></td>
                            <td id="tot_inc_dargah"><?php echo number_format($disp_sum_inc['dargah']); ?></td>
                            <td id="tot_inc_qabristan"><?php echo number_format($disp_sum_inc['qabristan']); ?></td>
                            <td id="tot_inc_masjid"><?php echo number_format($disp_sum_inc['masjid']); ?></td>
                            <td id="tot_inc_urs"><?php echo number_format($disp_sum_inc['urs']); ?></td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="print-footer">
                <div class="signature-row print-only" style="page-break-after: avoid;">
                    <div class="signature-box fs-sig">فنانس سیکرٹری<br>Syed Afiat Hussain Shah</div>
                    <div class="signature-box">صدر تنظیم<br>Col Kamil Shah ( R )</div>
                </div>
                <div class="page-counter print-only">Page 1 of 3</div>
            </div>
        </div>

        <div class="ledger-print-page">
            <div class="print-only-header new-page">
                <?php get_org_header("اخراجات (Expenses) - " . $selected_month_label, ""); ?>
            </div>

        <!-- 2. EXPENSE TABLE -->
        <h5 class="mt-1 mb-1 no-print" style="border-right: 5px solid #dc3545; padding-right: 10px; font-size: 13px; font-weight: bold;">اخراجات (Expenses)</h5>
        <div class="table-responsive">
            <table class="ledger-table" id="expense_table">
                <thead>
                    <tr>
                        <th width="10%">تاریخ</th>
                        <th>تفصیل خرچہ</th>
                        <th width="12%">کیش (Cash)</th>
                        <th width="12%">درگاہ فنڈ</th>
                        <th width="12%">قبرستان فنڈ</th>
                        <th width="12%">مسجد فنڈ</th>
                        <th width="12%">عرس فنڈ</th>
                        <th width="4%" class="no-print">عمل</th>
                    </tr>
                </thead>
                <tbody id="expense_body">
                    <?php 
                    $exp_idx = 0;
                    foreach ($expense_list as $v): 
                        $has_data = ($v['amount'] > 0 || $v['dargah_fund'] > 0 || $v['qabristan_fund'] > 0 || $v['masjid_fund'] > 0 || $v['urs_fund'] > 0);
                        foreach($sum_exp as $k=>$null) $sum_exp[$k] += ($k=='cash'?$v['amount']:$v[$k.'_fund']);
                        $is_fixed_row = in_array($v['title'], $fixed_expense_sources);
                    ?>
                    <tr class="data-row <?php echo ($v['is_fixed'] && !$has_data) ? 'empty-row' : ''; ?>">
                        <td><input type="date" name="expense[<?php echo $exp_idx; ?>][date]" value="<?php echo $v['expense_date']; ?>" class="amt-input" style="font-weight:normal; font-size:small;">
                            <?php if($v['id']): ?><input type="hidden" name="expense[<?php echo $exp_idx; ?>][id]" value="<?php echo $v['id']; ?>"><?php endif; ?>
                        </td>
                        <td><input type="text" name="expense[<?php echo $exp_idx; ?>][title]" value="<?php echo htmlspecialchars($v['title']); ?>" class="amt-input text-end px-2" style="text-align:right !important; <?php echo $is_fixed_row ? 'font-weight:bold;' : ''; ?>"></td>
                        <td><input type="text" name="expense[<?php echo $exp_idx; ?>][cash]" class="amt-input exp-amt" data-col="cash" value="<?php echo $v['amount'] > 0 ? $v['amount'] : ''; ?>"></td>
                        <td><input type="text" name="expense[<?php echo $exp_idx; ?>][dargah]" class="amt-input exp-amt" data-col="dargah" value="<?php echo $v['dargah_fund'] > 0 ? $v['dargah_fund'] : ''; ?>"></td>
                        <td><input type="text" name="expense[<?php echo $exp_idx; ?>][qabristan]" class="amt-input exp-amt" data-col="qabristan" value="<?php echo $v['qabristan_fund'] > 0 ? $v['qabristan_fund'] : ''; ?>"></td>
                        <td><input type="text" name="expense[<?php echo $exp_idx; ?>][masjid]" class="amt-input exp-amt" data-col="masjid" value="<?php echo $v['masjid_fund'] > 0 ? $v['masjid_fund'] : ''; ?>"></td>
                        <td><input type="text" name="expense[<?php echo $exp_idx; ?>][urs]" class="amt-input exp-amt" data-col="urs" value="<?php echo $v['urs_fund'] > 0 ? $v['urs_fund'] : ''; ?>"></td>
                        <td class="no-print text-center">
                            <?php if (has_permission('ledger_edit')): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" style="font-size: 11px;" onclick="deleteRow(this, 'expense', <?php echo $v['id'] ?: 'null'; ?>)">
                                    حذف
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php $exp_idx++; endforeach;
                    $itemized_exp_total = $sum_exp['cash'] + $sum_exp['dargah'] + $sum_exp['qabristan'] + $sum_exp['masjid'] + $sum_exp['urs'];
                    $man_exp_disp = [
                        'cash' => (float)($manual_exp['amount'] ?? 0),
                        'dargah' => (float)($manual_exp['dargah_fund'] ?? 0),
                        'qabristan' => (float)($manual_exp['qabristan_fund'] ?? 0),
                        'masjid' => (float)($manual_exp['masjid_fund'] ?? 0),
                        'urs' => (float)($manual_exp['urs_fund'] ?? 0),
                    ];
                    $man_exp_sum = array_sum($man_exp_disp);
                    $disp_sum_exp = ($itemized_exp_total == 0 && $man_exp_sum > 0) ? $man_exp_disp : $sum_exp;
                    if ($itemized_exp_total == 0 && $man_exp_sum > 0):
                    ?>
                    <tr class="table-danger manual-summary-mirror text-center" style="background-color: #ffebee !important; font-weight: bold;">
                        <td>01/<?php echo str_pad($month, 2, '0', STR_PAD_LEFT); ?>/<?php echo $year; ?></td>
                        <td class="text-end px-2 text-danger" style="text-align:right !important;">ماہانہ اخراجات خلاصہ (Saved Monthly Expense Summary)</td>
                        <td class="text-danger"><?php echo $disp_sum_exp['cash'] > 0 ? number_format($disp_sum_exp['cash']) : '-'; ?></td>
                        <td class="text-danger"><?php echo $disp_sum_exp['dargah'] > 0 ? number_format($disp_sum_exp['dargah']) : '-'; ?></td>
                        <td class="text-danger"><?php echo $disp_sum_exp['qabristan'] > 0 ? number_format($disp_sum_exp['qabristan']) : '-'; ?></td>
                        <td class="text-danger"><?php echo $disp_sum_exp['masjid'] > 0 ? number_format($disp_sum_exp['masjid']) : '-'; ?></td>
                        <td class="text-danger"><?php echo $disp_sum_exp['urs'] > 0 ? number_format($disp_sum_exp['urs']) : '-'; ?></td>
                        <td class="no-print text-center"><span class="badge bg-danger-subtle text-danger border border-danger">خلاصہ</span></td>
                    </tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="no-print"><td colspan="8">
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="addRow('expense')">+ خرچہ درج کریں</button>
                        <?php if (has_permission('ledger_edit')): ?>
                        <a href="ai_income_scan.php?type=expense&month=<?php echo $month; ?>&year=<?php echo $year; ?>" class="btn btn-sm btn-outline-primary ms-2"><i class="fas fa-camera-retro me-1"></i> AI رجسٹر تصویر سے اندراج</a>
                        <?php endif; ?>
                    </td></tr>
                    <tr class="total-row text-center" style="color:#d32f2f;">
                        <td colspan="2">ٹوٹل اخراجات</td>
                        <td id="tot_exp_cash"><?php echo number_format($disp_sum_exp['cash']); ?></td>
                        <td id="tot_exp_dargah"><?php echo number_format($disp_sum_exp['dargah']); ?></td>
                        <td id="tot_exp_qabristan"><?php echo number_format($disp_sum_exp['qabristan']); ?></td>
                        <td id="tot_exp_masjid"><?php echo number_format($disp_sum_exp['masjid']); ?></td>
                        <td id="tot_exp_urs"><?php echo number_format($disp_sum_exp['urs']); ?></td>
                        <td class="no-print"></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="print-footer">
            <div class="signature-row print-only" style="page-break-after: avoid;">
                <div class="signature-box fs-sig">فنانس سیکرٹری<br>Syed Afiat Hussain Shah</div>
                <div class="signature-box">صدر تنظیم<br>Col Kamil Shah ( R )</div>
            </div>
            <div class="page-counter print-only">Page 2 of 3</div>
        </div>
    </div>

    <!-- summary calculations -->
    <div class="ledger-print-page last-print-page">
        <div class="print-only-header new-page">
            <?php get_org_header("خلاصہ (Summary) - " . $selected_month_label, ""); ?>
        </div>

        <h5 class="mt-1 mb-1 no-print" style="border-right: 5px solid #007bff; padding-right: 10px; font-size: 13px; font-weight: bold;">خلاصہ (Final Summary)</h5>
        <div class="table-responsive">
            <table class="ledger-table" id="summary_table">
                <thead>
                    <tr>
                        <th>تاریخ (Date)</th>
                        <th>تفصیل (Description)</th>
                        <th width="12%">کیش (Cash)</th>
                        <th width="12%">درگاہ فنڈ</th>
                        <th width="12%">قبرستان فنڈ</th>
                        <th width="12%">مسجد فنڈ</th>
                        <th width="12%">عرس فنڈ</th>
                    </tr>
                </thead>
                <tbody>
                    <!-- 1. Fresh Income Row (This Month Only) -->
                    <tr class="text-center" style="background-color:#e8f5e9;">
                        <td>01/<?php echo str_pad($month, 2, '0', STR_PAD_LEFT); ?>/<?php echo $year; ?>
                            <?php if (!empty($manual_fresh_inc['id'])): ?>
                                <input type="hidden" name="manual_fresh_income[id]" value="<?php echo $manual_fresh_inc['id']; ?>">
                            <?php endif; ?>
                            <input type="hidden" name="manual_fresh_income[date]" value="<?php echo "$year-$month-01"; ?>">
                        </td>
                        <td class="fw-bold text-success">خالص آمدن اس ماہ (Fresh Income)</td>
                        <td><input type="text" name="manual_fresh_income[cash]" id="summary_fresh_inc_cash" class="amt-input man-fresh-inc fw-bold text-success" data-col="cash" placeholder="<?php echo number_format($fresh_inc['cash']); ?>" value="<?php echo (($manual_fresh_inc['amount']??0) > 0) ? $manual_fresh_inc['amount'] : ''; ?>"></td>
                        <td><input type="text" name="manual_fresh_income[dargah]" id="summary_fresh_inc_dargah" class="amt-input man-fresh-inc fw-bold text-success" data-col="dargah" placeholder="<?php echo number_format($fresh_inc['dargah']); ?>" value="<?php echo (($manual_fresh_inc['dargah_fund']??0) > 0) ? $manual_fresh_inc['dargah_fund'] : ''; ?>"></td>
                        <td><input type="text" name="manual_fresh_income[qabristan]" id="summary_fresh_inc_qabristan" class="amt-input man-fresh-inc fw-bold text-success" data-col="qabristan" placeholder="<?php echo number_format($fresh_inc['qabristan']); ?>" value="<?php echo (($manual_fresh_inc['qabristan_fund']??0) > 0) ? $manual_fresh_inc['qabristan_fund'] : ''; ?>"></td>
                        <td><input type="text" name="manual_fresh_income[masjid]" id="summary_fresh_inc_masjid" class="amt-input man-fresh-inc fw-bold text-success" data-col="masjid" placeholder="<?php echo number_format($fresh_inc['masjid']); ?>" value="<?php echo (($manual_fresh_inc['masjid_fund']??0) > 0) ? $manual_fresh_inc['masjid_fund'] : ''; ?>"></td>
                        <td><input type="text" name="manual_fresh_income[urs]" id="summary_fresh_inc_urs" class="amt-input man-fresh-inc fw-bold text-success" data-col="urs" placeholder="<?php echo number_format($fresh_inc['urs']); ?>" value="<?php echo (($manual_fresh_inc['urs_fund']??0) > 0) ? $manual_fresh_inc['urs_fund'] : ''; ?>"></td>
                    </tr>

                    <!-- 2. Carry Over / Previous Month Balance Row -->
                    <tr class="text-center" style="background-color:#fff9c4; font-weight:bold;">
                        <td>01/<?php echo str_pad($month, 2, '0', STR_PAD_LEFT); ?>/<?php echo $year; ?></td>
                        <td class="fw-bold text-primary">سابقہ بقایا جات (Previous Month Balance)</td>
                        <td id="summary_carry_inc_cash" class="text-primary"><?php echo number_format($carry_inc['cash']); ?></td>
                        <td id="summary_carry_inc_dargah" class="text-primary"><?php echo number_format($carry_inc['dargah']); ?></td>
                        <td id="summary_carry_inc_qabristan" class="text-primary"><?php echo number_format($carry_inc['qabristan']); ?></td>
                        <td id="summary_carry_inc_masjid" class="text-primary"><?php echo number_format($carry_inc['masjid']); ?></td>
                        <td id="summary_carry_inc_urs" class="text-primary"><?php echo number_format($carry_inc['urs']); ?></td>
                    </tr>

                    <!-- 3. Total Income Row (Fresh + Carry Over) -->
                    <tr class="text-center" style="border-top:2px solid #000; background-color:#f1f8e9;">
                        <td>01/<?php echo str_pad($month, 2, '0', STR_PAD_LEFT); ?>/<?php echo $year; ?>
                            <?php if (!empty($manual_inc['id'])): ?>
                                <input type="hidden" name="manual_income[id]" value="<?php echo $manual_inc['id']; ?>">
                            <?php endif; ?>
                            <input type="hidden" name="manual_income[date]" value="<?php echo "$year-$month-01"; ?>">
                        </td>
                        <td class="fw-bold">کل آمدن مع سابقہ بقایا (Total Income = Fresh + Carry Over)</td>
                        <td><input type="text" name="manual_income[cash]" id="summary_inc_cash" class="amt-input man-inc fw-bold" data-col="cash" placeholder="<?php echo number_format(($manual_fresh_inc['amount']??0) > 0 ? ($manual_fresh_inc['amount'] + $carry_inc['cash']) : $sum_inc['cash']); ?>" value="<?php echo (($manual_inc['amount']??0) > 0) ? $manual_inc['amount'] : ''; ?>"></td>
                        <td><input type="text" name="manual_income[dargah]" id="summary_inc_dargah" class="amt-input man-inc fw-bold" data-col="dargah" placeholder="<?php echo number_format(($manual_fresh_inc['dargah_fund']??0) > 0 ? ($manual_fresh_inc['dargah_fund'] + $carry_inc['dargah']) : $sum_inc['dargah']); ?>" value="<?php echo (($manual_inc['dargah_fund']??0) > 0) ? $manual_inc['dargah_fund'] : ''; ?>"></td>
                        <td><input type="text" name="manual_income[qabristan]" id="summary_inc_qabristan" class="amt-input man-inc fw-bold" data-col="qabristan" placeholder="<?php echo number_format(($manual_fresh_inc['qabristan_fund']??0) > 0 ? ($manual_fresh_inc['qabristan_fund'] + $carry_inc['qabristan']) : $sum_inc['qabristan']); ?>" value="<?php echo (($manual_inc['qabristan_fund']??0) > 0) ? $manual_inc['qabristan_fund'] : ''; ?>"></td>
                        <td><input type="text" name="manual_income[masjid]" id="summary_inc_masjid" class="amt-input man-inc fw-bold" data-col="masjid" placeholder="<?php echo number_format(($manual_fresh_inc['masjid_fund']??0) > 0 ? ($manual_fresh_inc['masjid_fund'] + $carry_inc['masjid']) : $sum_inc['masjid']); ?>" value="<?php echo (($manual_inc['masjid_fund']??0) > 0) ? $manual_inc['masjid_fund'] : ''; ?>"></td>
                        <td><input type="text" name="manual_income[urs]" id="summary_inc_urs" class="amt-input man-inc fw-bold" data-col="urs" placeholder="<?php echo number_format(($manual_fresh_inc['urs_fund']??0) > 0 ? ($manual_fresh_inc['urs_fund'] + $carry_inc['urs']) : $sum_inc['urs']); ?>" value="<?php echo (($manual_inc['urs_fund']??0) > 0) ? $manual_inc['urs_fund'] : ''; ?>"></td>
                    </tr>

                    <!-- 4. Total Expense Row -->
                    <tr class="text-center text-danger" style="border-top:1px solid #ccc; background-color:#ffebee;">
                        <td>01/<?php echo str_pad($month, 2, '0', STR_PAD_LEFT); ?>/<?php echo $year; ?>
                            <?php if (!empty($manual_exp['id'])): ?>
                                <input type="hidden" name="manual_expense[id]" value="<?php echo $manual_exp['id']; ?>">
                            <?php endif; ?>
                            <input type="hidden" name="manual_expense[date]" value="<?php echo "$year-$month-01"; ?>">
                        </td>
                        <td class="fw-bold">کل اخراجات (Total Expenses)</td>
                        <td><input type="text" name="manual_expense[cash]" id="summary_exp_cash" class="amt-input man-exp fw-bold text-danger" data-col="cash" placeholder="<?php echo number_format($sum_exp['cash']); ?>" value="<?php echo (($manual_exp['amount']??0) > 0) ? $manual_exp['amount'] : ''; ?>"></td>
                        <td><input type="text" name="manual_expense[dargah]" id="summary_exp_dargah" class="amt-input man-exp fw-bold text-danger" data-col="dargah" placeholder="<?php echo number_format($sum_exp['dargah']); ?>" value="<?php echo (($manual_exp['dargah_fund']??0) > 0) ? $manual_exp['dargah_fund'] : ''; ?>"></td>
                        <td><input type="text" name="manual_expense[qabristan]" id="summary_exp_qabristan" class="amt-input man-exp fw-bold text-danger" data-col="qabristan" placeholder="<?php echo number_format($sum_exp['qabristan']); ?>" value="<?php echo (($manual_exp['qabristan_fund']??0) > 0) ? $manual_exp['qabristan_fund'] : ''; ?>"></td>
                        <td><input type="text" name="manual_expense[masjid]" id="summary_exp_masjid" class="amt-input man-exp fw-bold text-danger" data-col="masjid" placeholder="<?php echo number_format($sum_exp['masjid']); ?>" value="<?php echo (($manual_exp['masjid_fund']??0) > 0) ? $manual_exp['masjid_fund'] : ''; ?>"></td>
                        <td><input type="text" name="manual_expense[urs]" id="summary_exp_urs" class="amt-input man-exp fw-bold text-danger" data-col="urs" placeholder="<?php echo number_format($sum_exp['urs']); ?>" value="<?php echo (($manual_exp['urs_fund']??0) > 0) ? $manual_exp['urs_fund'] : ''; ?>"></td>
                    </tr>

                    <!-- 5. Fresh Net Balance Row (Current Month Balance = Fresh Income - Expenses) -->
                    <tr class="text-center" style="border-top:2px solid #2e7d32; background-color:#c8e6c9; font-weight:bold;">
                        <td>01/<?php echo str_pad($month, 2, '0', STR_PAD_LEFT); ?>/<?php echo $year; ?></td>
                        <td class="fw-bold text-success">خالص میزان/بچت اس ماہ (Fresh Income - Expenses)</td>
                        <td id="summary_fresh_net_cash" class="fw-bold text-success"><?php 
                            $eff_cash_fresh = (($manual_fresh_inc['amount']??0) > 0 ? ($manual_fresh_inc['amount']??0) : $fresh_inc['cash']);
                            $f_cash_exp = (($manual_exp['amount']??0) > 0 ? ($manual_exp['amount']??0) : $sum_exp['cash']);
                            echo number_format($eff_cash_fresh - $f_cash_exp); ?></td>
                        <td id="summary_fresh_net_dargah" class="fw-bold text-success"><?php 
                            $eff_dargah_fresh = (($manual_fresh_inc['dargah_fund']??0) > 0 ? ($manual_fresh_inc['dargah_fund']??0) : $fresh_inc['dargah']);
                            $f_exp = ($manual_exp['dargah_fund']??0) > 0 ? ($manual_exp['dargah_fund']??0) : $sum_exp['dargah'];
                            echo number_format($eff_dargah_fresh - $f_exp); ?></td>
                        <td id="summary_fresh_net_qabristan" class="fw-bold text-success"><?php 
                            $eff_qabristan_fresh = (($manual_fresh_inc['qabristan_fund']??0) > 0 ? ($manual_fresh_inc['qabristan_fund']??0) : $fresh_inc['qabristan']);
                            $f_exp = ($manual_exp['qabristan_fund']??0) > 0 ? ($manual_exp['qabristan_fund']??0) : $sum_exp['qabristan'];
                            echo number_format($eff_qabristan_fresh - $f_exp); ?></td>
                        <td id="summary_fresh_net_masjid" class="fw-bold text-success"><?php 
                            $eff_masjid_fresh = (($manual_fresh_inc['masjid_fund']??0) > 0 ? ($manual_fresh_inc['masjid_fund']??0) : $fresh_inc['masjid']);
                            $f_exp = ($manual_exp['masjid_fund']??0) > 0 ? ($manual_exp['masjid_fund']??0) : $sum_exp['masjid'];
                            echo number_format($eff_masjid_fresh - $f_exp); ?></td>
                        <td id="summary_fresh_net_urs" class="fw-bold text-success"><?php 
                            $eff_urs_fresh = (($manual_fresh_inc['urs_fund']??0) > 0 ? ($manual_fresh_inc['urs_fund']??0) : $fresh_inc['urs']);
                            $f_exp = ($manual_exp['urs_fund']??0) > 0 ? ($manual_exp['urs_fund']??0) : $sum_exp['urs'];
                            echo number_format($eff_urs_fresh - $f_exp); ?></td>
                    </tr>

                    <!-- 6. Final Balance (Net Capital = Total Income - Expenses) -->
                    <tr class="grand-total-row text-center">
                        <td colspan="2" style="text-align:right !important; padding-right:20px !important;">کل میزان مع سابقہ بقایا (Net Capital)</td>
                        
                        <td id="final_cash" class="fw-bold"><?php 
                            $eff_cash_fresh = (($manual_fresh_inc['amount']??0) > 0 ? ($manual_fresh_inc['amount']??0) : $fresh_inc['cash']);
                            $f_cash_inc = (($manual_inc['amount']??0) > 0 ? ($manual_inc['amount']??0) : ($eff_cash_fresh + $carry_inc['cash']));
                            $f_cash_exp = (($manual_exp['amount']??0) > 0 ? ($manual_exp['amount']??0) : $sum_exp['cash']);
                            echo number_format($f_cash_inc - $f_cash_exp); ?></td>
                            
                        <td id="final_dargah" class="fw-bold"><?php 
                            $eff_dargah_fresh = (($manual_fresh_inc['dargah_fund']??0) > 0 ? ($manual_fresh_inc['dargah_fund']??0) : $fresh_inc['dargah']);
                            $f_inc = ($manual_inc['dargah_fund']??0) > 0 ? ($manual_inc['dargah_fund']??0) : ($eff_dargah_fresh + $carry_inc['dargah']);
                            $f_exp = ($manual_exp['dargah_fund']??0) > 0 ? ($manual_exp['dargah_fund']??0) : $sum_exp['dargah'];
                            echo number_format($f_inc - $f_exp); ?></td>
                        <td id="final_qabristan" class="fw-bold"><?php 
                            $eff_qabristan_fresh = (($manual_fresh_inc['qabristan_fund']??0) > 0 ? ($manual_fresh_inc['qabristan_fund']??0) : $fresh_inc['qabristan']);
                            $f_inc = ($manual_inc['qabristan_fund']??0) > 0 ? ($manual_inc['qabristan_fund']??0) : ($eff_qabristan_fresh + $carry_inc['qabristan']);
                            $f_exp = ($manual_exp['qabristan_fund']??0) > 0 ? ($manual_exp['qabristan_fund']??0) : $sum_exp['qabristan'];
                            echo number_format($f_inc - $f_exp); ?></td>
                        <td id="final_masjid" class="fw-bold"><?php 
                            $eff_masjid_fresh = (($manual_fresh_inc['masjid_fund']??0) > 0 ? ($manual_fresh_inc['masjid_fund']??0) : $fresh_inc['masjid']);
                            $f_inc = ($manual_inc['masjid_fund']??0) > 0 ? ($manual_inc['masjid_fund']??0) : ($eff_masjid_fresh + $carry_inc['masjid']);
                            $f_exp = ($manual_exp['masjid_fund']??0) > 0 ? ($manual_exp['masjid_fund']??0) : $sum_exp['masjid'];
                            echo number_format($f_inc - $f_exp); ?></td>
                        <td id="final_urs" class="fw-bold"><?php 
                            $eff_urs_fresh = (($manual_fresh_inc['urs_fund']??0) > 0 ? ($manual_fresh_inc['urs_fund']??0) : $fresh_inc['urs']);
                            $f_inc = ($manual_inc['urs_fund']??0) > 0 ? ($manual_inc['urs_fund']??0) : ($eff_urs_fresh + $carry_inc['urs']);
                            $f_exp = ($manual_exp['urs_fund']??0) > 0 ? ($manual_exp['urs_fund']??0) : $sum_exp['urs'];
                            echo number_format($f_inc - $f_exp); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="signature-row print-only" style="margin-top: 100px !important; page-break-after: avoid; break-after: avoid;">
            <div class="signature-box fs-sig">فنانس سیکرٹری<br>Syed Afiat Hussain Shah</div>
            <div class="signature-box">صدر تنظیم<br>Col Kamil Shah ( R )</div>
        </div>
        
        <div class="print-footer">
            <!-- Page Counter for Print - Centered Footer -->
            <div class="page-counter print-only">Page 3 of 3</div>
        </div>
    </div>

    <div class="mt-4 text-center no-print d-flex flex-wrap justify-content-center gap-2">
        <a href="history.php" onclick="return tanzeemGoBack('history.php', event)" class="btn btn-outline-secondary tanzeem-back-btn"><i class="fas fa-arrow-right"></i> واپس (Back)</a>
        <?php if(has_permission('ledger_edit')): ?>
        <button type="submit" name="save_sheet" class="btn btn-success">محفوظ کریں (Save All)</button>
        <?php endif; ?>
        <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary">پرنٹ (Print Sheet)</button>
    </div>
</form>
</div>

<script>
let incCount = <?php echo $inc_idx; ?>;
let expCount = <?php echo $exp_idx; ?>;
const curDate = "<?php echo "$year-$month-01"; ?>";

    let currentDefaultDate = "<?php echo "$year-$month-01"; ?>";

    function addRow(type) {
        const tbody = document.getElementById(type + '_body');
        const idx = (type == 'income') ? incCount++ : expCount++;
        const cls = (type == 'income') ? 'inc-amt' : 'exp-amt';
        const tr = document.createElement('tr');
        tr.className = 'data-row';
        tr.innerHTML = `
            <td><input type="date" name="${type}[${idx}][date]" value="${currentDefaultDate}" class="amt-input" style="font-weight:normal; font-size:small;"></td>
            <td><input type="text" name="${type}[${idx}][title]" placeholder="${type=='income'?'آمدن':'خرچہ'} کی تفصیل" class="amt-input text-end px-2" style="text-align:right !important;"></td>
            <td><input type="text" name="${type}[${idx}][cash]" class="amt-input ${cls}" data-col="cash"></td>
            <td><input type="text" name="${type}[${idx}][dargah]" class="amt-input ${cls}" data-col="dargah"></td>
            <td><input type="text" name="${type}[${idx}][qabristan]" class="amt-input ${cls}" data-col="qabristan"></td>
            <td><input type="text" name="${type}[${idx}][masjid]" class="amt-input ${cls}" data-col="masjid"></td>
            <td><input type="text" name="${type}[${idx}][urs]" class="amt-input ${cls}" data-col="urs"></td>
            <td class="no-print text-center">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" style="font-size: 11px;" onclick="deleteRow(this, '${type}', null)">
                    حذف
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        tr.querySelectorAll('.amt-input').forEach(i => i.addEventListener('input', updateCalc));
    }

    function deleteRow(btn, type, id) {
        if (id) {
            if (confirm("کیا آپ واقعی اس قطار کو مستقل طور پر حذف کرنا چاہتے ہیں؟")) {
                window.location.href = `monthly_sheet.php?month=<?php echo $month; ?>&year=<?php echo $year; ?>&delete_action=delete&type=${type}&id=${id}`;
            }
        } else {
            const tr = btn.closest('tr');
            if (tr) {
                tr.remove();
                updateCalc();
            }
        }
    }

    function updateCalc(e) {
        let auto_inc = {cash:0, dargah:0, qabristan:0, masjid:0, urs:0};
        let fresh_inc = {cash:0, dargah:0, qabristan:0, masjid:0, urs:0};
        let carry_inc = {cash:0, dargah:0, qabristan:0, masjid:0, urs:0};
        let auto_exp = {cash:0, dargah:0, qabristan:0, masjid:0, urs:0};
        let man_inc = {cash:0, dargah:0, qabristan:0, masjid:0, urs:0};
        let man_fresh_inc = {cash:0, dargah:0, qabristan:0, masjid:0, urs:0};
        let man_exp = {cash:0, dargah:0, qabristan:0, masjid:0, urs:0};
        
        // Sum Auto Income (Distinguish Carry Over vs Fresh Income)
        document.querySelectorAll('.inc-amt').forEach(i => {
            let val = parseFloat((i.value||'').replace(/,/g, ''))||0;
            let tr = i.closest('tr');
            let isCarryOver = tr && tr.classList.contains('carry-over-row');
            
            auto_inc[i.dataset.col] += val;
            if (isCarryOver) {
                carry_inc[i.dataset.col] += val;
            } else {
                fresh_inc[i.dataset.col] += val;
            }
        });
        document.querySelectorAll('.exp-amt').forEach(i => { auto_exp[i.dataset.col] += parseFloat((i.value||'').replace(/,/g, ''))||0; });

        // Sum Manual
        document.querySelectorAll('.man-fresh-inc').forEach(i => { 
            let val = parseFloat((i.value||'').replace(/,/g, ''));
            if (!isNaN(val) && val > 0) man_fresh_inc[i.dataset.col] = val;
        });
        document.querySelectorAll('.man-inc').forEach(i => { 
            let val = parseFloat((i.value||'').replace(/,/g, ''));
            if (!isNaN(val) && val > 0) man_inc[i.dataset.col] = val;
        });
        document.querySelectorAll('.man-exp').forEach(i => { 
            let val = parseFloat((i.value||'').replace(/,/g, ''));
            if (!isNaN(val) && val > 0) man_exp[i.dataset.col] = val;
        });

        for(let k in auto_inc) {
            const eff_fresh = (man_fresh_inc[k] > 0) ? man_fresh_inc[k] : fresh_inc[k];
            const eff_tot_inc = (man_inc[k] > 0) ? man_inc[k] : (eff_fresh + carry_inc[k]);
            const total_exp = (man_exp[k] > 0) ? man_exp[k] : auto_exp[k];

            // Update Fresh Income displays in real-time (preserve manual summary mirror if no itemized fresh income rows)
            if(document.getElementById('fresh_inc_'+k)) {
                document.getElementById('fresh_inc_'+k).innerText = (fresh_inc[k] > 0 ? fresh_inc[k] : eff_fresh).toLocaleString();
            }
            
            const s_fresh_input = document.getElementById('summary_fresh_inc_'+k);
            if (s_fresh_input && s_fresh_input.tagName === 'INPUT' && !s_fresh_input.value) {
                s_fresh_input.placeholder = fresh_inc[k] > 0 ? fresh_inc[k].toLocaleString() : '0';
            }

            // Update Carry Over display in summary table
            if(document.getElementById('summary_carry_inc_'+k)) document.getElementById('summary_carry_inc_'+k).innerText = carry_inc[k].toLocaleString();

            // Update Auto Field displays (e.g. tot_inc_cash) in footer of main tables
            if(document.getElementById('tot_inc_'+k)) {
                document.getElementById('tot_inc_'+k).innerText = (fresh_inc[k] > 0 ? auto_inc[k] : eff_tot_inc).toLocaleString();
            }
            if(document.getElementById('tot_exp_'+k)) {
                document.getElementById('tot_exp_'+k).innerText = (auto_exp[k] > 0 ? auto_exp[k] : total_exp).toLocaleString();
            }

            // Update Fresh Net Balance (Fresh Income - Expenses)
            const fn_el = document.getElementById('summary_fresh_net_' + k);
            if (fn_el) {
                fn_el.innerText = (eff_fresh - total_exp).toLocaleString();
            }

            // Update Summary Grand Total Input Placeholders if empty
            const s_inc_input = document.getElementById('summary_inc_'+k);
            const s_exp_input = document.getElementById('summary_exp_'+k);
            if (s_inc_input && !s_inc_input.value) {
                s_inc_input.placeholder = eff_tot_inc > 0 ? eff_tot_inc.toLocaleString() : '0';
            }
            if (s_exp_input && !s_exp_input.value) {
                s_exp_input.placeholder = auto_exp[k] > 0 ? auto_exp[k].toLocaleString() : '0';
            }
            
            // Final Balance (Net Capital)
            const f = document.getElementById('final_'+k);
            if(f) {
                f.innerText = (eff_tot_inc - total_exp).toLocaleString();
            }
        }

        // Dynamic Header Year Update - Only if a DATE field was changed
        if (e && e.target && e.target.type === 'date' && e.target.value) {
            const d = new Date(e.target.value);
            if (!isNaN(d.getTime())) {
                const y = d.getFullYear();
                document.querySelectorAll('.header-subtitle-dynamic').forEach(el => {
                    const currentText = el.innerText;
                    if (currentText.match(/20\d{2}/)) {
                        if (!currentText.includes(y)) {
                             el.innerText = currentText.replace(/20\d{2}/g, y);
                        }
                    } else {
                        el.innerText = currentText + " " + y;
                    }
                });
            }
        }
    }

    document.querySelectorAll('.amt-input').forEach(i => i.addEventListener('input', updateCalc));

    // Auto-Append New Rows as User Types
    document.addEventListener('input', function(e) {
        if (e.target.classList.contains('amt-input')) {
            const tr = e.target.closest('tr');
            if (!tr) return;
            const tbody = tr.parentNode;
            if (tbody.tagName === 'TBODY' && (tbody.id === 'income_body' || tbody.id === 'expense_body')) {
                const rows = Array.from(tbody.querySelectorAll('tr.data-row'));
                const lastRow = rows[rows.length - 1];
                if (tr === lastRow) {
                    // Check if row has any content
                    const inputs = Array.from(tr.querySelectorAll('input[type="text"]'));
                    const hasValue = inputs.some(i => i.value.trim() !== '');
                    if (hasValue) {
                        addRow(tbody.id.split('_')[0]);
                    }
                }
            }
        }
    });

    // Shortcut Navigation
    document.addEventListener('keydown', function(e) {
        if (!e.target.classList.contains('amt-input')) return;
        
        const inputs = Array.from(document.querySelectorAll('.amt-input'));
        const index = inputs.indexOf(e.target);
        if (index === -1) return;

        // Find position in table grid
        const tr = e.target.closest('tr');
        if (!tr) return;
        const colIndex = Array.from(tr.querySelectorAll('.amt-input')).indexOf(e.target);
        const rows = Array.from(document.querySelectorAll('tr'));
        const rowIndex = rows.indexOf(tr);

        let nextInput = null;

        if (e.key === 'ArrowDown' || e.key === 'Enter') {
            e.preventDefault();
            // Look for input in the same column in the next row
            for (let i = rowIndex + 1; i < rows.length; i++) {
                const targetRowInputs = rows[i].querySelectorAll('.amt-input');
                if (targetRowInputs[colIndex]) {
                    nextInput = targetRowInputs[colIndex];
                    break;
                }
            }
        } 
        else if (e.key === 'ArrowUp') {
            e.preventDefault();
            for (let i = rowIndex - 1; i >= 0; i--) {
                const targetRowInputs = rows[i].querySelectorAll('.amt-input');
                if (targetRowInputs[colIndex]) {
                    nextInput = targetRowInputs[colIndex];
                    break;
                }
            }
        }
        else if (e.key === 'ArrowRight') {
             // For RTL, ArrowRight usually moves left relative to the user, 
             // but let's decide based on focus sequence.
             // Usually ArrowRight in RTL moves towards the next logical field (leftwards).
             // However, to keep it simple and intuitive:
             if (e.target.selectionStart === e.target.value.length) {
                 nextInput = inputs[index - 1]; // Move to previous input in DOM (Right to Left)
             }
        }
        else if (e.key === 'ArrowLeft') {
             if (e.target.selectionStart === 0) {
                 nextInput = inputs[index + 1]; // Move to next input in DOM
             }
        }

        if (nextInput) {
            nextInput.focus();
            if (nextInput.type === 'text') nextInput.select();
        }
    });

    // Toggle Finance Secretary Signature
    function toggleFS() {
        const isChecked = document.getElementById('show_fs').checked;
        document.querySelectorAll('.fs-sig').forEach(el => {
            el.style.visibility = isChecked ? 'visible' : 'hidden';
        });
    }

    // Toggle Month Transfer Panel Visibility
    function toggleTransferBox(cb) {
        const panel = document.getElementById('transfer_panel');
        if (panel) {
            panel.style.display = cb.checked ? 'block' : 'none';
            if (cb.checked) {
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }
    }

    // Fixed page labels are rendered in HTML as Page 1 of 3 / Page 2 of 3 / Page 3 of 3
</script>

<?php include 'footer.php'; ?>
