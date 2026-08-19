<?php
include 'config.php';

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

if (!isset($_GET['month'])) {
    die("Invalid Request");
}

$month = $_GET['month'];
$stmt = $pdo->prepare("
    SELECT sp.*, se.phone, se.name as emp_name, se.designation 
    FROM salary_payments sp 
    LEFT JOIN salary_employees se ON sp.employee_id = se.id
    WHERE sp.payment_month = ?
    ORDER BY sp.id ASC
");
$stmt->execute([$month]);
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
    die("No records found for this month.");
}
?>
<!DOCTYPE html>
<html lang="ur" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>Salaries - <?php echo htmlspecialchars(salary_payment_label($month)); ?></title>
    <!-- Import Noto Nastaliq Urdu -->
    <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        body {
            font-family: 'Noto Nastaliq Urdu', serif;
            background: #fff;
            margin: 0;
            padding: 0; 
            direction: rtl;
        }
        .slip-container {
            width: 100%;
            max-width: 100%;
            height: 74mm;
            box-sizing: border-box;
            padding: 3px 24px; 
            border-bottom: 1px dashed #000;
            position: relative;
            page-break-inside: avoid;
            display: flex;
            flex-direction: column;
            justify-content: center; 
        }
        
        .slip-header {
            text-align: center;
            font-size: 15px;
            font-weight: bold;
            margin: 2px 0;
            text-decoration: underline;
            text-underline-offset: 4px;
        }
        
        .slip-body {
            font-size: 15px; 
            line-height: 1.45;
            text-align: right;
            margin: 5px 0;
            flex-grow: 1; 
        }
        
        .signature-section {
            display: flex;
            flex-direction: column; 
            align-items: flex-end; 
            margin-top: 2px;
        }
        
        .sig-block {
            text-align: center;
            margin-left: 20px; 
            width: 180px;
        }
        .sig-name {
            font-size: 15px;
            font-weight: bold;
            margin-bottom: 2px;
        }
        .sig-line {
            border-top: 1px solid #000;
            margin: 5px 0;
            padding-top: 2px;
            font-size: 12px;
        }
        
        @media print {
            .no-print { display: none; }
            @page {
                size: A4;
                margin: 2mm; 
            }
            body { margin: 0; }
            .report-header {
                max-width: 100% !important;
                margin: 0 auto 8px auto !important;
                padding-bottom: 6px !important;
            }
            .report-header h1 {
                font-size: 20px !important;
            }
            .report-header h3 {
                font-size: 14px !important;
                padding: 3px 18px !important;
                margin: 4px 0 !important;
            }
            .report-header div {
                font-size: 14px !important;
                margin-top: 2px !important;
            }
        }
    </style>
</head>
<body>
    <div class="no-print" style="max-width:800px; margin:0 auto 10px auto; text-align:left;">
        <button onclick="window.print()" style="padding:10px 20px; font-size:16px;">Print Slips</button>
    </div>

    <!-- Main Report Header -->
        <div class="report-header text-center mb-4" style="border-bottom: 2.5px solid #000; padding-bottom: 15px; position: relative; width: 100%; max-width: 800px; margin: 0 auto 20px auto; display: flex; flex-direction: column; align-items: center; justify-content: center;">
        <img src="logo.jpeg" style="width: 75px; height: 75px; position: absolute; right: 0; top: 0;" class="header-logo">
            <h1 style="font-size: 28px; margin: 0; font-weight: bold; text-align: center; width: 100%;">تنظیم حضرت حاجی بہادرؒ، کوہاٹ</h1>
            <h3 style="margin: 8px auto 0; font-weight:bold; border: 2px solid #000; display: block; width: fit-content; padding: 5px 40px; border-radius: 5px; background: #f8f9fa; text-align: center;">ماہانہ تنخواہ (Salary Vouchers)</h3>
                <div style="font-size: 18px; font-weight: bold; margin-top: 4px; display: block;">سال: <?php echo htmlspecialchars(salary_payment_year_label($month)); ?></div>
    </div>

    <?php foreach ($slips as $slip): ?>
    <div class="slip-container">
        <!-- Header -->
        <div class="slip-header">
            باعث تحریر آنکہ
        </div>
        
        <!-- Generated Text -->
        <div class="slip-body">
            <?php 
            // Replace date placeholders with actual creation date
            // Replace date placeholders with ACTUAL PRINT DATE (Today)
            $formatted_date = date('d/m/Y'); 
            $text = $slip['details_text'];
            
            // Regex to find things like "تاریخ: __/__/____" or similar underscores
            // Also matches simple "Datum: _______"
            $text = preg_replace('/(تاریخ|Date|Dated)\s*[:։]?\s*[_]+(\/[_]+)?(\/[_]+)?/u', '$1: ' . $formatted_date, $text);
            
            echo $text; 
            ?>
        </div>
        
        <!-- Signature Section -->
        <!-- Image shows Signature on the Left side. In RTL, "Left" is flex-end. -->
        <div class="signature-section">
            <div class="sig-block">
                <div class="sig-name"><?php echo $slip['emp_name']; ?></div>
                <div class="sig-line">
                   (<?php echo $slip['designation']; ?>)
                </div>
                <div style="font-size:18px; direction:ltr; text-align:center;">
                    <?php echo $slip['phone']; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</body>
</html>
