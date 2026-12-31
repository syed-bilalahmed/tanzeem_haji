<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('notices')) {
    die("Access Denied.");
}

if (!isset($_GET['id'])) {
    die("Invalid Request");
}

$id = $_GET['id'];
$stmt = $pdo->prepare("SELECT * FROM notices WHERE id = ?");
$stmt->execute([$id]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data) {
    die("Record not found");
}
?>
<!DOCTYPE html>
<html lang="ur" dir="ltr">
<head>
    <meta charset="UTF-8">
    <title>Notice - <?php echo htmlspecialchars($data['topic']); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Gulzar&family=Noto+Nastaliq+Urdu:wght@400;700&family=Amiri:wght@700&family=Outfit:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="style.css?v=2">
    <script src="print_helper.js?v=1"></script>
    <style>
        body {
            background: #fff;
            color: #000;
            font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', serif;
        }
        .container {
            max-width: 820px;
            margin: 0 auto;
            padding: 20px 35px;
        }
        /* Report Header Styles */
        .report-header {
            text-align: center;
            margin-bottom: 12px;
            border-bottom: 2.5px solid #000;
            padding-bottom: 10px;
            position: relative;
            min-height: 105px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .report-header img.header-logo {
            width: 105px;
            height: 105px;
            object-fit: contain;
            position: absolute;
            right: 0;
            top: 0;
        }
        .report-title {
            font-family: 'Gulzar', 'Noto Nastaliq Urdu', 'Jameel Noori Nastaleeq', serif;
            font-size: 34px;
            font-weight: 700;
            margin: 0;
            line-height: 1.5;
            color: #0b3d16;
            letter-spacing: 0.5px;
        }
        
        /* Notice Meta & Topic Section */
        .notice-meta-section {
            margin-bottom: 20px;
        }
        .notice-date-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
            padding-bottom: 6px;
            border-bottom: 1px solid #e0e0e0;
        }
        .notice-date-text {
            font-size: 15px;
            font-weight: bold;
        }
        .notice-date-text u {
            font-family: 'Outfit', Arial, sans-serif;
            font-size: 15px;
        }
        .notice-ref-text {
            font-size: 13px;
            font-weight: bold;
            color: #555;
            font-family: 'Outfit', Arial, sans-serif;
        }
        .notice-topic-box {
            text-align: center;
            margin: 12px 0 20px 0;
            padding: 8px 16px;
            background: #fafafa;
            border: 1.5px solid #111;
            border-radius: 6px;
        }
        .notice-topic-label {
            font-size: 14px;
            font-weight: bold;
            color: #555;
            margin-bottom: 2px;
        }
        .notice-topic-heading {
            font-family: 'Gulzar', 'Noto Nastaliq Urdu', 'Jameel Noori Nastaleeq', serif;
            font-size: 23px;
            font-weight: bold;
            margin: 0;
            color: #000;
            line-height: 1.6;
        }

        .notice-content {
            font-size: 18px;
            line-height: 2;
            text-align: justify;
            direction: rtl; /* Ensure correct punctuations for Urdu block */
        }
        
        @page {
            margin: 10mm 12mm 14mm 12mm;
            size: A4;
        }

        @media print {
            .btn, .no-print { display: none !important; }
            .container { 
                padding: 0 0 12mm 0 !important; 
                margin: 0 !important; 
                max-width: 100% !important; 
                width: 100% !important;
            }
            html, body { 
                margin: 0 !important; 
                padding: 0 !important;
                height: auto !important;
            }
            #page-footer {
                position: fixed;
                bottom: 0;
                left: 0;
                width: 100%;
                margin-top: 0 !important;
                border-top: 1px solid #000;
                padding: 4px 12px 0 12px;
                background: white;
                display: flex !important;
                justify-content: space-between !important;
                align-items: center !important;
                direction: ltr !important;
                font-size: 11px;
                color: #000;
            }
        }

        /* HTML Content Styles */
        .notice-content p { margin-bottom: 15px; }
        .notice-content figure {
            margin: 10px 0;
            padding: 0;
            width: 100%;
        }
        .notice-content table { 
            width: 100%; 
            border-collapse: collapse; 
            margin: 0;
            font-size: 14px; /* Increased default font size */
        }
        .notice-content table td, .notice-content table th {
            border: 1px solid #000;
            padding: 6px 8px; /* Spacious cell padding */
            text-align: center;
        }
        .notice-content strong { font-weight: bold; }
        .notice-content ul, .notice-content ol { 
            margin-right: 35px; 
            margin-left: 35px;
            padding: 0;
            margin-top: 5px;
            margin-bottom: 15px;
        }
        .notice-content li {
            margin-bottom: 6px;
            line-height: 2;
        }

        /* Signature Styles */
        .signature-container {
            margin-top: 55px; /* Spacious for signatures without kicking to a blank extra page */
            page-break-inside: avoid;
            break-inside: avoid;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            direction: ltr; /* Always LTR to control left/right positioning */
            padding: 0 20px;
        }
        .signature-box {
            text-align: center;
            width: 200px;
        }
        .signature-line {
            border-top: 1px solid #000;
            padding-top: 5px;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="container">
        
        <div class="no-print d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 p-2 rounded bg-light border">
            <a href="notices.php" onclick="return tanzeemGoBack('notices.php', event)" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> واپس (Back)
            </a>
            <button type="button" onclick="tanzeemPrintCurrentPage()" class="btn btn-primary">
                <i class="fas fa-print"></i> پرنٹ کریں (Print)
            </button>
        </div>

        <!-- Header -->
        <div class="report-header">
             <img src="logo.jpeg" class="header-logo" alt="Logo">
             <div style="text-align: center; width: 100%; padding-right: 90px; padding-left: 20px;">
                 <h1 class="report-title">تنظیم حضرت حاجی بہادرؒ، کوہاٹ</h1>
             </div>
        </div>
        
        <!-- Date & Topic Section -->
        <?php
           $dir = ($data['lang'] ?? 'ur') === 'en' ? 'ltr' : 'rtl';
           $align = ($data['lang'] ?? 'ur') === 'en' ? 'left' : 'right';
        ?>
        <div class="notice-meta-section" dir="<?php echo $dir; ?>">
            <div class="notice-date-bar">
                <div class="notice-date-text">
                    <span><?php echo ($data['lang'] ?? 'ur') === 'en' ? 'Date:' : 'تاریخ:'; ?></span> 
                    <u><?php echo date('d/m/Y', strtotime($data['notice_date'])); ?></u>
                </div>
                <div class="notice-ref-text">
                    <span><?php echo ($data['lang'] ?? 'ur') === 'en' ? 'Ref No:' : 'نمبر شمار:'; ?></span> #<?php echo str_pad($data['id'], 3, '0', STR_PAD_LEFT); ?>
                </div>
            </div>
            
            <div class="notice-topic-box">
                <div class="notice-topic-label"><?php echo ($data['lang'] ?? 'ur') === 'en' ? 'Subject' : 'عنوان / موضوع'; ?></div>
                <h2 class="notice-topic-heading">
                    « <?php echo htmlspecialchars($data['topic']); ?> »
                </h2>
            </div>
        </div>

        <!-- Content -->
        <div class="notice-content" style="direction: <?php echo $dir; ?>; text-align: <?php echo $align; ?>;">
            <?php echo $data['details']; // Raw HTML Logic ?>
        </div>
        
        <!-- Footer Note / Instructions (if any) -->
        <?php if (!empty(trim($data['footer_text'] ?? ''))): ?>
        <div class="notice-footer-instructions" style="margin: 22px 0 15px 0; padding: 10px 16px; background: #fafafa; border: 1px dashed #bbb; border-right: 4px solid #1b5e20; border-radius: 4px; direction: <?php echo $dir; ?>; text-align: <?php echo $align; ?>;">
            <div style="font-size: 14px; font-weight: bold; color: #1b5e20; margin-bottom: 3px;">
                <?php echo ($data['lang'] ?? 'ur') === 'en' ? 'Note / Special Instructions:' : 'نوٹ / ضروری ہدایات:'; ?>
            </div>
            <div style="font-size: 16px; line-height: 1.8; color: #222; font-family: 'Jameel Noori Nastaleeq', 'Noto Nastaliq Urdu', serif;">
                <?php echo nl2br(htmlspecialchars($data['footer_text'])); ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Footer Signatures -->
        <?php
        $sig_setting = $data['signatures'] ?? 'sadr_only';
        $is_urdu = ($data['lang'] ?? 'ur') === 'ur';
        
        // Fetch dynamic signature members
        $cabinet_rows = $pdo->query("SELECT * FROM signature_members WHERE member_type = 'cabinet' AND status = 'active'")->fetchAll(PDO::FETCH_ASSOC);
        $cabinet = [];
        foreach ($cabinet_rows as $row) {
            $cabinet[$row['role_key']] = $row;
        }

        // Helper to output signature (Name + Role)
        $get_sig = function($key) use ($cabinet, $is_urdu) {
            if (isset($cabinet[$key]) && !empty($cabinet[$key]['name_ur'])) {
                $m = $cabinet[$key];
                $name = $is_urdu ? $m['name_ur'] : ($m['name_en'] ?: $m['name_ur']);
                $role = $is_urdu ? $m['role_ur'] : ($m['role_en'] ?: $m['role_ur']);
                return "<div class='signature-name' style='font-size: 15px; margin-bottom: 2px;'>" . htmlspecialchars($name) . "</div>
                        <div class='signature-role' style='font-size: 13px; font-weight: normal; color: #444;'>" . htmlspecialchars($role) . "</div>";
            } else {
                // Fallback to static labels if name is not set
                $static_roles = [
                    'sadr' => ['ur' => 'صدر تنظیم', 'en' => 'President'],
                    'naibsadr' => ['ur' => 'نائب صدر', 'en' => 'Vice President'],
                    'gensec' => ['ur' => 'جنرل سیکریٹری', 'en' => 'General Secretary'],
                    'joint' => ['ur' => 'جوائنٹ سیکرٹری', 'en' => 'Joint Secretary'],
                    'finance' => ['ur' => 'فنانس سیکرٹری', 'en' => 'Finance Secretary'],
                    'info' => ['ur' => 'انفارمیشن سیکرٹری', 'en' => 'Information Secretary'],
                ];
                $role_label = $is_urdu ? $static_roles[$key]['ur'] : $static_roles[$key]['en'];
                return "<div class='signature-role'>" . htmlspecialchars($role_label) . "</div>";
            }
        };
        
        // Logic for Members Table
        if (strpos($sig_setting, 'members') !== false) {
            $qaum_members = $pdo->query("SELECT * FROM signature_members WHERE member_type = 'qoum' AND status = 'active' ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($qaum_members)) {
                $qaum_members = [
                    ['name_en' => 'Syed Fawad Hussain Shah', 'name_ur' => 'سید فواد حسین شاہ'],
                    ['name_en' => 'Syed Haris Shah', 'name_ur' => 'سید حارث شاہ'],
                    ['name_en' => 'Muhammad Kamil Shah', 'name_ur' => 'محمد کامل شاہ'],
                    ['name_en' => 'Syed Afiat Hussain Shah', 'name_ur' => 'سید عافیت حسین شاہ']
                ];
            }
            ?>
            <div style="margin-top: 20px; margin-bottom: 20px; display: flex; justify-content: center;">
                <table style="width: 75%; border-collapse:collapse; direction: <?php echo $is_urdu ? 'rtl' : 'ltr'; ?>; margin: 0 auto;">
                    <thead>
                        <tr>
                            <th style="border:1px solid #000; padding:8px; width:10%;">#</th>
                            <th style="border:1px solid #000; padding:8px; width:38%;"><?php echo $is_urdu ? 'نام (Name)' : 'Name'; ?></th>
                            <th style="border:1px solid #000; padding:8px; width:52%;"><?php echo $is_urdu ? 'دستخط (Signature)' : 'Signature'; ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $count = 1;
                        foreach ($qaum_members as $member): 
                            $name = $is_urdu ? $member['name_ur'] : ($member['name_en'] ?: $member['name_ur']);
                        ?>
                        <tr style="height: 48px;">
                            <td style="border:1px solid #000; text-align:center;"><?php echo $count++; ?></td>
                            <td style="border:1px solid #000; text-align:center; font-weight:bold; padding: 5px 10px;"><?php echo $name; ?></td>
                            <td style="border:1px solid #000;"></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
        }

        if ($sig_setting !== 'members_only' && $sig_setting !== 'no_signature') {
            ?>
            <?php if ($sig_setting === 'cabinet_table' || $sig_setting === 'all_cabinet_members_table'): ?>
                <!-- Cabinet Signatures in Table -->
                <div class="cabinet-signatures-table-wrapper" style="margin-top: 35px; margin-bottom: 25px; display: flex; justify-content: center; direction: <?php echo $is_urdu ? 'rtl' : 'ltr'; ?>;">
                    <table style="width: 85%; border-collapse: collapse; margin: 0 auto; text-align: center;">
                        <thead>
                            <tr style="background-color: #f2f2f2;">
                                <th style="border: 1px solid #000; padding: 7px; width: 8%; text-align: center;">#</th>
                                <th style="border: 1px solid #000; padding: 7px; width: 34%; text-align: center;"><?php echo $is_urdu ? 'عہدہ (Designation)' : 'Designation'; ?></th>
                                <th style="border: 1px solid #000; padding: 7px; width: 36%; text-align: center;"><?php echo $is_urdu ? 'نام (Name)' : 'Name'; ?></th>
                                <th style="border: 1px solid #000; padding: 7px; width: 22%; text-align: center;"><?php echo $is_urdu ? 'دستخط (Signature)' : 'Signature'; ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $c_idx = 1;
                            $ordered_keys = ['sadr', 'naibsadr', 'gensec', 'joint', 'finance', 'info'];
                            foreach ($ordered_keys as $k):
                                if (!isset($cabinet[$k])) continue;
                                $m = $cabinet[$k];
                                $name = $is_urdu ? $m['name_ur'] : ($m['name_en'] ?: $m['name_ur']);
                                $role = $is_urdu ? $m['role_ur'] : ($m['role_en'] ?: $m['role_ur']);
                            ?>
                            <tr style="height: 48px;">
                                <td style="border: 1px solid #000; text-align: center;"><?php echo $c_idx++; ?></td>
                                <td style="border: 1px solid #000; text-align: center; font-weight: bold; padding: 5px;"><?php echo htmlspecialchars($role); ?></td>
                                <td style="border: 1px solid #000; text-align: center; padding: 5px;"><?php echo htmlspecialchars($name); ?></td>
                                <td style="border: 1px solid #000;"></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php 
                            foreach ($cabinet as $k => $m):
                                if (in_array($k, $ordered_keys)) continue;
                                $name = $is_urdu ? $m['name_ur'] : ($m['name_en'] ?: $m['name_ur']);
                                $role = $is_urdu ? $m['role_ur'] : ($m['role_en'] ?: $m['role_ur']);
                            ?>
                            <tr style="height: 48px;">
                                <td style="border: 1px solid #000; text-align: center;"><?php echo $c_idx++; ?></td>
                                <td style="border: 1px solid #000; text-align: center; font-weight: bold; padding: 5px;"><?php echo htmlspecialchars($role); ?></td>
                                <td style="border: 1px solid #000; text-align: center; padding: 5px;"><?php echo htmlspecialchars($name); ?></td>
                                <td style="border: 1px solid #000;"></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php elseif ($sig_setting === 'all_cabinet' || $sig_setting === 'all_cabinet_members' || $sig_setting === 'all'): ?>
                <!-- Cabinet Members on Top (Row 1: 3 members, Row 2: 2 members centered) -->
                <div class="cabinet-signatures-wrapper" style="margin-top: 40px; margin-bottom: 25px; direction: <?php echo $is_urdu ? 'rtl' : 'ltr'; ?>;">
                    <div style="display: flex; justify-content: space-around; align-items: flex-start; margin-bottom: 35px; flex-wrap: wrap; gap: 20px;">
                        <div class="signature-box" style="flex: 1; min-width: 170px; max-width: 210px;"><div class="signature-line"><?php echo $get_sig('naibsadr'); ?></div></div>
                        <div class="signature-box" style="flex: 1; min-width: 170px; max-width: 210px;"><div class="signature-line"><?php echo $get_sig('gensec'); ?></div></div>
                        <div class="signature-box" style="flex: 1; min-width: 170px; max-width: 210px;"><div class="signature-line"><?php echo $get_sig('finance'); ?></div></div>
                    </div>
                    <div style="display: flex; justify-content: center; align-items: flex-start; gap: 60px; margin-bottom: 10px; flex-wrap: wrap;">
                        <div class="signature-box" style="width: 200px;"><div class="signature-line"><?php echo $get_sig('joint'); ?></div></div>
                        <div class="signature-box" style="width: 200px;"><div class="signature-line"><?php echo $get_sig('info'); ?></div></div>
                    </div>
                </div>

                <!-- President (Sadr) at Bottom (Final Authority, centered) -->
                <div style="margin-top: 45px; margin-bottom: 20px; display: flex; justify-content: center; text-align: center; direction: <?php echo $is_urdu ? 'rtl' : 'ltr'; ?>;">
                    <div class="signature-box" style="width: 240px;">
                        <div class="signature-line" style="border-top: 1.5px solid #000; font-size: 16px;">
                            <?php echo $get_sig('sadr'); ?>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="signature-container">
                    <?php if ($is_urdu): ?>
                         <!-- Urdu Layout: Sadr on LEFT -->
                         
                         <!-- Left Side: Sadr -->
                         <div class="signature-box">
                            <div class="signature-line"><?php echo $get_sig('sadr'); ?></div>
                         </div>

                         <!-- Right Side: Secondary Signature -->
                         <?php if ($sig_setting === 'sadr_naibsadr' || $sig_setting === 'sadr_naibsadr_members'): ?>
                            <div class="signature-box">
                                <div class="signature-line"><?php echo $get_sig('naibsadr'); ?></div>
                            </div>
                         <?php elseif ($sig_setting === 'sadr_gensec' || $sig_setting === 'sadr_gensec_members'): ?>
                            <div class="signature-box">
                                <div class="signature-line"><?php echo $get_sig('gensec'); ?></div>
                            </div>
                         <?php elseif ($sig_setting === 'sadr_joint' || $sig_setting === 'sadr_joint_members'): ?>
                            <div class="signature-box">
                                <div class="signature-line"><?php echo $get_sig('joint'); ?></div>
                            </div>
                         <?php elseif ($sig_setting === 'sadr_finance' || $sig_setting === 'sadr_finance_members'): ?>
                              <div class="signature-box">
                                <div class="signature-line"><?php echo $get_sig('finance'); ?></div>
                            </div>
                         <?php elseif ($sig_setting === 'sadr_info' || $sig_setting === 'sadr_info_members'): ?>
                              <div class="signature-box">
                                <div class="signature-line"><?php echo $get_sig('info'); ?></div>
                            </div>
                         <?php else: ?>
                            <!-- Spacer -->
                            <div></div> 
                         <?php endif; ?>

                    <?php else: ?>
                        <!-- English Layout: Sadr on RIGHT -->
                        
                        <!-- Left Side: Secondary Signature -->
                        <?php if ($sig_setting === 'sadr_naibsadr' || $sig_setting === 'sadr_naibsadr_members'): ?>
                            <div class="signature-box">
                                <div class="signature-line"><?php echo $get_sig('naibsadr'); ?></div>
                            </div>
                        <?php elseif ($sig_setting === 'sadr_gensec' || $sig_setting === 'sadr_gensec_members'): ?>
                            <div class="signature-box">
                                <div class="signature-line"><?php echo $get_sig('gensec'); ?></div>
                            </div>
                        <?php elseif ($sig_setting === 'sadr_joint' || $sig_setting === 'sadr_joint_members'): ?>
                            <div class="signature-box">
                                <div class="signature-line"><?php echo $get_sig('joint'); ?></div>
                            </div>
                        <?php elseif ($sig_setting === 'sadr_finance' || $sig_setting === 'sadr_finance_members'): ?>
                             <div class="signature-box">
                                <div class="signature-line"><?php echo $get_sig('finance'); ?></div>
                            </div>
                        <?php elseif ($sig_setting === 'sadr_info' || $sig_setting === 'sadr_info_members'): ?>
                             <div class="signature-box">
                                <div class="signature-line"><?php echo $get_sig('info'); ?></div>
                            </div>
                         <?php else: ?>
                            <div></div> 
                        <?php endif; ?>

                        <!-- Right Side: Sadr -->
                        <div class="signature-box">
                            <div class="signature-line"><?php echo $get_sig('sadr'); ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php
        }
        ?>

        <?php
        $dev_credit = isset($data['developer_credit']) ? trim($data['developer_credit']) : 'Developed by: Syed Bilal Ahmed';
        ?>
        <!-- Footer with Developer on Left & Page 1 of 1 on Right -->
        <div id="page-footer" style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid #000; padding-top: 6px; font-size: 11px; color: #222; direction: ltr; margin-top: 45px;">
            <div class="footer-dev" style="font-weight: 600; text-align: left;">
                <?php echo htmlspecialchars($dev_credit); ?>
            </div>
            <div class="footer-page" style="font-weight: bold; text-align: right;">
                Page 1 of 1
            </div>
        </div>

    </div>
</body>
</html>
