<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('salaries')) {
    die("Access Denied.");
}

function salary_payment_label($payment_month) {
    $payment_month = trim((string) $payment_month);
    if ($payment_month === '') {
        return '';
    }

    if (preg_match('/^(.*)\s+(\d{4})$/u', $payment_month, $matches)) {
        $month_part = trim($matches[1]);
        $year_part = $matches[2];

        if (preg_match('/^(.+?)\s+to\s+(.+)$/i', $month_part, $range_matches)) {
            return $range_matches[1] . ' to ' . $range_matches[2] . ' ' . $year_part;
        }

        return $month_part . ' ' . $year_part;
    }

    return $payment_month;
}

function salary_month_number($month_name) {
    $month_name = trim((string) $month_name);
    if ($month_name === '') {
        return null;
    }

    $parsed = DateTime::createFromFormat('!F', $month_name);
    if ($parsed instanceof DateTime) {
        return (int) $parsed->format('n');
    }

    $parsed = DateTime::createFromFormat('!M', $month_name);
    if ($parsed instanceof DateTime) {
        return (int) $parsed->format('n');
    }

    return null;
}

function salary_payment_month_count($payment_month) {
    $payment_month = trim((string) $payment_month);
    if ($payment_month === '') {
        return 1;
    }

    if (preg_match('/^(.*)\s+(\d{4})$/u', $payment_month, $matches)) {
        $month_part = trim($matches[1]);

        if (preg_match('/^(.+?)\s+to\s+(.+)$/i', $month_part, $range_matches)) {
            $start = salary_month_number($range_matches[1]);
            $end = salary_month_number($range_matches[2]);

            if ($start !== null && $end !== null && $end >= $start) {
                return ($end - $start) + 1;
            }
        }
    }

    return 1;
}

function salary_payment_year_label($payment_month) {
    $payment_month = trim((string) $payment_month);
    if (preg_match('/^(.*)\s+(\d{4})$/u', $payment_month, $matches)) {
        return $matches[2];
    }

    return date('Y');
}

if (!isset($_GET['month']) && !isset($_GET['payment_ids'])) {
    die("Invalid Request");
}

$month = $_GET['month'] ?? '';
$months_list = array_values(array_filter(array_map('trim', explode(',', $month))));

if (isset($_GET['payment_ids']) && !empty($_GET['payment_ids'])) {
    $pids = array_filter(array_map('intval', explode(',', $_GET['payment_ids'])));
    $placeholders = implode(',', array_fill(0, count($pids), '?'));
    $query = "
        SELECT sp.*, se.phone, se.name as emp_name, se.designation 
        FROM salary_payments sp 
        LEFT JOIN salary_employees se ON sp.employee_id = se.id
        WHERE sp.id IN ($placeholders)
    ";
    $params = $pids;
} elseif (count($months_list) > 1) {
    $m_placeholders = implode(',', array_fill(0, count($months_list), '?'));
    $query = "
        SELECT sp.*, se.phone, se.name as emp_name, se.designation 
        FROM salary_payments sp 
        LEFT JOIN salary_employees se ON sp.employee_id = se.id
        WHERE sp.payment_month IN ($m_placeholders)
    ";
    $params = $months_list;
} else {
    $query = "
        SELECT sp.*, se.phone, se.name as emp_name, se.designation 
        FROM salary_payments sp 
        LEFT JOIN salary_employees se ON sp.employee_id = se.id
        WHERE sp.payment_month = ?
    ";
    $params = [$month];
}

if (isset($_GET['employee_id']) && !empty($_GET['employee_id'])) {
    $query .= " AND sp.employee_id = ? ";
    $params[] = $_GET['employee_id'];
} elseif (isset($_GET['employee_ids']) && !empty($_GET['employee_ids'])) {
    $emp_ids = explode(',', $_GET['employee_ids']);
    $clean_emp_ids = array_filter(array_map('intval', $emp_ids));
    if (!empty($clean_emp_ids)) {
        $placeholders = implode(',', array_fill(0, count($clean_emp_ids), '?'));
        $query .= " AND sp.employee_id IN ($placeholders) ";
        $params = array_merge($params, $clean_emp_ids);
    }
}

$query .= " ORDER BY sp.id ASC ";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$all_slips = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Deduplicate by employee_id, keeping the latest one (highest ID)
$slips = [];
foreach ($all_slips as $slip) {
    if ($slip['employee_id']) {
        $slips[$slip['employee_id']] = $slip;
    } else {
        // Fallback if employee_id is null for some reason
        $slips[] = $slip;
    }
}
// Reset keys just in case
$slips = array_values($slips);

if (!$slips) {
    die("No records found for this selection.");
}

$primary_month = !empty($months_list) ? $months_list[0] : ($slips[0]['payment_month'] ?? '');
?>
<!DOCTYPE html>
<html lang="ur" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>Salaries - <?php echo htmlspecialchars(salary_payment_label($primary_month)); ?></title>
    <!-- Import Noto Nastaliq Urdu -->
    <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=2">
    <script src="print_helper.js?v=1"></script>
    <style>
        body {
            font-family: 'Noto Nastaliq Urdu', serif;
            background: #e9ecef;
            margin: 0;
            padding: 0; 
            direction: rtl;
        }
        .a4-page {
            width: 210mm;
            height: 297mm;
            background: white;
            margin: 10mm auto;
            padding: 5mm 12mm; 
            box-sizing: border-box;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
        }
        .slip-container {
            width: 100%;
            max-width: 100%;
            height: 52mm;
            box-sizing: border-box;
            padding: 4px 20px; 
            border-bottom: 1px dashed #000;
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: center; 
        }
        
        .slips-wrapper .slip-container:last-child {
            border-bottom: none;
        }
        
        .slip-header {
            text-align: center;
            font-size: 14px;
            font-weight: bold;
            margin: 2px 0;
            text-decoration: underline;
            text-underline-offset: 4px;
        }
        
        .slip-body {
            font-size: 14px; 
            line-height: 1.45;
            text-align: right;
            margin: 3px 0;
            flex-grow: 1; 
        }
        
        .signature-section {
            display: flex;
            flex-direction: column; 
            align-items: flex-end; 
            margin-top: 1px;
        }
        
        .sig-block {
            text-align: center;
            margin-left: 20px; 
            width: 180px;
        }
        .sig-name {
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 1px;
        }
        .sig-line {
            border-top: 1px solid #000;
            margin: 3px 0;
            padding-top: 1px;
            font-size: 11px;
        }
        .print-footer {
            text-align: center;
            font-size: 13px;
            font-family: Arial, sans-serif;
            direction: ltr;
            margin-top: 3px;
            border-top: 1px solid #ddd;
            padding-top: 3px;
            color: #333;
        }
        
        @media print {
            .no-print { display: none !important; }
            @page {
                size: A4;
                margin: 0; 
            }
            body { 
                background: white; 
                margin: 0; 
                padding: 0; 
                -webkit-print-color-adjust: exact; 
                print-color-adjust: exact; 
            }
            .a4-page {
                margin: 0; 
                box-shadow: none; 
                width: 210mm;
                height: 292mm;
                max-height: 294mm;
                overflow: hidden;
                page-break-inside: avoid;
                page-break-after: always;
            }
            .a4-page.last-page {
                page-break-after: avoid !important;
                break-after: avoid !important;
            }
        }
    </style>
</head>
<body>
    <div class="no-print" style="max-width:800px; margin:20px auto; padding:15px; background:#f8f9fa; border:1px solid #dee2e6; border-radius:8px; display:flex; align-items:center; justify-content:space-between; gap:20px; font-family:sans-serif; direction:ltr;">
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="salaries.php" onclick="return tanzeemGoBack('salaries.php', event)" style="padding:10px 20px; font-size:16px; background:#6c757d; color:#fff; border:none; border-radius:4px; cursor:pointer; font-weight:bold; text-decoration:none; display:inline-block;">
                واپس (Back)
            </a>
            <button type="button" onclick="tanzeemPrintCurrentPage()" style="padding:10px 20px; font-size:16px; background:#28a745; color:#fff; border:none; border-radius:4px; cursor:pointer; font-weight:bold;">
                پرنٹ کریں (Print)
            </button>
        </div>
    </div>

    <?php 
    $chunks = array_chunk($slips, 4);
    $total_pages = count($chunks);
    foreach ($chunks as $page_idx => $page_slips): 
        $page_num = $page_idx + 1;
        $is_last_page = ($page_num === $total_pages);
    ?>
    <div class="a4-page <?php echo $is_last_page ? 'last-page' : ''; ?>">
        <!-- Main Report Header -->
        <div class="report-header" style="border-bottom: 2.5px solid #000; padding-bottom: 10px; position: relative; width: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; margin-bottom: 10px;">
            <img src="logo.jpeg" style="width: 60px; height: 60px; position: absolute; right: 0; top: 0;" class="header-logo">
            <h1 style="font-size: 22px; margin: 0; font-weight: bold; text-align: center; width: 100%;">تنظیم اولاد حضرت حاجی بہادرؒ، کوہاٹ</h1>
            <h3 style="margin: 4px auto 0; font-weight:bold; border: 2px solid #000; display: block; width: fit-content; padding: 3px 30px; border-radius: 5px; background: #f8f9fa; text-align: center; font-size: 14px;">ماہانہ تنخواہ (Salary Vouchers)</h3>
            <div style="font-size: 14px; font-weight: bold; margin-top: 2px; display: block;">سال: <?php echo htmlspecialchars(salary_payment_year_label($primary_month)); ?></div>
        </div>

        <div class="slips-wrapper" style="flex-grow: 1; display: flex; flex-direction: column; justify-content: flex-start;">
            <?php foreach ($page_slips as $slip): ?>
            <div class="slip-container" data-emp-id="<?php echo htmlspecialchars($slip['employee_id']); ?>">
                <!-- Header -->
                <div class="slip-header">
                    باعث تحریر آنکہ
                </div>
                
                <!-- Generated Text -->
                <div class="slip-body">
                    <?php 
                    // Replace date placeholders with ACTUAL PRINT DATE (Today)
                    $formatted_date = date('d/m/Y'); 
                    $text = $slip['details_text'];
                    
                    // Regex to find things like "تاریخ: __/__/____" or similar underscores
                    $text = preg_replace('/(تاریخ|Date|Dated)\s*[:։]?\s*[_]+(\/[_]+)?(\/[_]+)?/u', '$1: ' . $formatted_date, $text);
                    
                    echo $text; 
                    ?>
                </div>
                
                <!-- Signature Section -->
                <div class="signature-section">
                    <div class="sig-block">
                        <div class="sig-name"><?php echo htmlspecialchars($slip['emp_name']); ?></div>
                        <div class="sig-line">
                           (<?php echo htmlspecialchars($slip['designation']); ?>)
                        </div>
                        <div style="font-size:16px; direction:ltr; text-align:center;">
                            <?php echo htmlspecialchars($slip['phone']); ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Print Footer with page number -->
        <div class="print-footer">
            Page <?php echo $page_num; ?> of <?php echo $total_pages; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <?php if (isset($_GET['autoprint']) && $_GET['autoprint'] == '1'): ?>
    <script>
    tanzeemAutoPrintIfRequested();
    </script>
    <?php endif; ?>
</body>
</html>
