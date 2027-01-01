<?php
include __DIR__ . '/config.php';
include __DIR__ . '/auth_session.php';

if (!has_permission('rents')) {
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to print rent receipts.</div>");
}

if (!isset($_GET['ids']) || empty($_GET['ids'])) {
    die("Invalid request - IDs not found.");
}

$ids_str = $_GET['ids'];
$ids_array = explode(',', $ids_str);

// Sanitize IDs
$clean_ids = [];
foreach ($ids_array as $id) {
    if (is_numeric($id)) {
        $clean_ids[] = intval($id);
    }
}

if (empty($clean_ids)) {
    die("No valid IDs provided.");
}

$placeholders = str_repeat('?,', count($clean_ids) - 1) . '?';

// Fetch the receipts data
$stmt = $pdo->prepare("
    SELECT rc.*, r.shop_no, r.shop_name, r.shopkeeper_name
    FROM rent_collections rc
    JOIN renters r ON rc.renter_id = r.id
    WHERE rc.id IN ($placeholders)
    ORDER BY r.shop_no ASC
");
$stmt->execute($clean_ids);
$receipts = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$receipts) {
    die("No receipts found.");
}

function renderReceipt($type, $receipt, $formatted_date) {
    $title = ($type == 'office') ? '' : '<div class="copy-badge">دکاندار کاپی</div>';
    
    // Construct month string
    $month_str = htmlspecialchars($receipt['month_from']);
    if (!empty($receipt['month_to'])) {
        $month_str .= " تا " . htmlspecialchars($receipt['month_to']);
    }
    
    $total_received = number_format($receipt['amount_received']);
    $shop_info = htmlspecialchars($receipt['shop_name']);
    $shopkeeper = htmlspecialchars($receipt['shopkeeper_name']);
    
    // Simplified Receipt Paragraph
    $receipt_text = "مبلغ <strong>$total_received</strong> روپے دکان <strong>$shop_info</strong> کے دکاندار <strong>$shopkeeper</strong> نے بابت کرایہ دکان برائے <strong>$month_str</strong> ادا کر دیا ہے۔";

    return '
    <div class="receipt-section">
        '.$title.'
        
        <div class="receipt-header">
            <img src="logo.jpeg" class="header-logo">
            <div class="header-text">
                <h1>تنظیم حضرت حاجی بہادرؒ، کوہاٹ</h1>
                <h2>دکان کرایہ کی رسید</h2>
            </div>
            <div style="width: 60px;"></div>
        </div>
        
        <div class="receipt-meta">
            <div><strong>رسید نمبر:</strong> '.($receipt['receipt_no'] ? htmlspecialchars($receipt['receipt_no']) : $receipt['id']).'</div>
            <div style="text-align:left; direction:ltr;"><strong>تاریخ:</strong> '.$formatted_date.'</div>
        </div>
        
        <div class="receipt-body">
            <p class="receipt-paragraph">
                '.$receipt_text.'
            </p>
        </div>
        
        <div class="signatures">
            <div class="sig-box">
                <div class="line"></div>
                <div class="sig-text">دستخط دکاندار</div>
            </div>
            <div class="sig-box">
                <div class="line"></div>
                <div class="sig-text">فنانس سیکرٹری</div>
            </div>
        </div>
    </div>
    ';
}
?>
<!DOCTYPE html>
<html lang="ur" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>کرایہ رسید بیچ پرنٹ (Batch Print)</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="print_helper.js?v=1"></script>
    <style>
        body {
            font-family: 'Outfit', 'Noto Nastaliq Urdu', serif;
            margin: 0;
            padding: 0;
            background: #e9ecef;
            direction: rtl;
        }
        .a4-page {
            width: 210mm;
            min-height: 296mm;
            background: white;
            margin: 10mm auto;
            padding: 8mm 10mm; 
            box-sizing: border-box;
            box-shadow: 0 0 12px rgba(0,0,0,0.12);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            page-break-after: always;
        }
        .receipt-section {
            height: 46%;
            box-sizing: border-box;
            position: relative;
            background: #fff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 4mm 0;
        }
        .cut-line {
            height: 0;
            border-top: 1px dashed #999;
            margin: 0;
            position: relative;
        }
        .cut-line::after {
            content: "✂ یہاں سے کاٹیں";
            position: absolute;
            top: -8px;
            left: 50%;
            transform: translateX(-50%);
            background: white;
            padding: 0 10px;
            color: #666;
            font-size: 10px;
            font-family: Arial, sans-serif;
        }
        
        .copy-badge {
            position: absolute;
            top: 0;
            left: 0;
            color: #555;
            font-size: 11px;
            font-weight: bold;
            font-family: 'Noto Nastaliq Urdu', serif;
            text-decoration: underline;
        }
        
        .receipt-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 2px solid #000;
            padding-bottom: 5px;
            margin-bottom: 12px;
            margin-top: 10px;
        }
        .header-logo {
            width: 60px;
            height: 60px;
        }
        .header-text {
            text-align: center;
            flex-grow: 1;
        }
        .header-text h1 {
            margin: 0;
            font-size: 18px;
            color: #000;
            font-weight: bold;
        }
        .header-text h2 {
            margin: 2px 0 0 0;
            font-size: 13px; 
            display: inline-block;
            background: #fff;
            padding: 0 8px;
        }
        
        .receipt-meta {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            font-size: 14px;
        }
        
        .receipt-body {
            margin: 5px 0 10px 0;
        }
        
        .receipt-paragraph {
            font-size: 16px;
            line-height: 2.2; 
            text-align: right;
            width: 100%;
            margin: 0;
        }
        
        .signatures {
            display: flex;
            justify-content: space-between;
            margin-top: auto;
            padding-top: 24px; 
            padding-bottom: 4px; 
        }
        .sig-box {
            text-align: center;
            width: 150px; 
        }
        .sig-box .line {
            border-top: 1px solid #000;
            margin-bottom: 4px;
        }
        .sig-text {
            font-size: 13px;
            color: #000;
            font-weight: bold;
        }

        @media screen and (max-width: 820px) {
            .a4-page {
                width: calc(100% - 16px);
                min-height: auto;
                height: auto;
                margin: 10px auto 20px;
                padding: 14px;
                gap: 20px;
            }
            .receipt-section {
                height: auto;
                padding: 10px 0;
            }
            .signatures {
                margin-top: 28px;
                gap: 16px;
            }
            .sig-box {
                width: 44%;
            }
        }
        
        @media print {
            @page {
                size: A4 portrait;
                margin: 6mm 8mm;
            }

            body { 
                background: white; 
                margin: 0; 
                padding: 0; 
                -webkit-print-color-adjust: exact; 
                print-color-adjust: exact; 
            }
            .a4-page { 
                margin: 0 auto; 
                padding: 3mm 4mm;
                box-shadow: none; 
                width: 100%;
                max-width: 194mm;
                height: 274mm;
                min-height: 0;
                max-height: 278mm;
                overflow: hidden;
                box-sizing: border-box;
                display: flex;
                flex-direction: column;
                justify-content: space-between;
                break-inside: avoid;
                page-break-inside: avoid;
                break-after: page;
                page-break-after: always;
            }
            .a4-page.last-page {
                break-after: avoid !important;
                page-break-after: avoid !important;
            }
            .receipt-section {
                flex: 0 0 124mm;
                height: 124mm;
                min-height: 124mm;
                max-height: 128mm;
                overflow: hidden;
                display: flex;
                flex-direction: column;
                justify-content: space-between;
                padding: 2mm 0;
            }
            .cut-line {
                margin: 2mm 0;
            }
            .receipt-header {
                margin-top: 4px;
                margin-bottom: 8px;
                padding-bottom: 4px;
            }
            .receipt-meta {
                margin-bottom: 8px;
            }
            .receipt-body {
                margin: 4px 0 8px 0;
            }
            .receipt-paragraph {
                line-height: 2.15;
            }
            .signatures {
                margin-top: auto !important;
                padding-top: 12px;
                padding-bottom: 4px;
            }
            .no-print { display: none !important; }
        }
        
        .print-controls {
            text-align: center;
            padding: 12px;
            background: #fff;
            border-bottom: 1px solid #ddd;
            margin-bottom: 16px;
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 8px;
        }
        .btn {
            padding: 9px 18px;
            font-size: 15px;
            cursor: pointer;
            border: none;
            border-radius: 6px;
            color: white;
            font-family: 'Outfit', 'Noto Nastaliq Urdu', serif;
        }
        .btn-print { background: #0d6efd; }
        .btn-print:hover { background: #0b5ed7; }
        .btn-back {
            background: #198754;
            text-decoration: none;
            display: inline-block;
            margin-left: 10px;
        }
        .btn-back:hover { background: #157347; color: #fff; }
        .btn-close { background: #6c757d; margin-right: 10px; }
        .btn-close:hover { background: #5c636a; }
    </style>
</head>
<body>
    <div class="no-print print-controls">
        <a href="rents_detail.php" onclick="return tanzeemGoBack('rents_detail.php', event)" class="btn btn-back">واپس (Back)</a>
        <a href="generate_rent_receipts_batch.php" class="btn btn-back" style="background:#0dcaf0; color:#000;">نیا بیچ (New Batch)</a>
        <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-print">پرنٹ کریں (Print All)</button>
        <button type="button" onclick="window.close()" class="btn btn-close">بند کریں</button>
    </div>
    <?php $total_receipts = count($receipts); ?>
    <?php foreach($receipts as $index => $receipt): ?>
    <?php $formatted_date = date('d-m-Y', strtotime($receipt['receipt_date'])); ?>
    
    <div class="no-print mt-3 mb-1" style="width: calc(100% - 16px); max-width: 210mm; margin: 0 auto; text-align: right;">
        <a href="edit_rent_receipt.php?id=<?php echo $receipt['id']; ?>" class="btn btn-sm" style="background: #ffc107; color: #000;">ترمیم (Edit)</a>
        <a href="delete_rent_receipt.php?id=<?php echo $receipt['id']; ?>" class="btn btn-sm" style="background: #dc3545; color: #fff;" onclick="return confirm('کیا آپ واقعی یہ رسید ڈیلیٹ کرنا چاہتے ہیں؟');">ڈیلیٹ (Delete)</a>
    </div>

    <div class="a4-page mt-0<?php echo ($index === $total_receipts - 1) ? ' last-page' : ''; ?>">
        <!-- Office Copy -->
        <?php echo renderReceipt('office', $receipt, $formatted_date); ?>
        
        <!-- Cut Line -->
        <div class="cut-line"></div>
        
        <!-- Shopkeeper Copy -->
        <?php echo renderReceipt('shopkeeper', $receipt, $formatted_date); ?>
    </div>
    <?php endforeach; ?>
</body>
</html>
