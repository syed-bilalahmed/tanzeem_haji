<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('notices')) { die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view notices.</div>"); }
include 'header.php';

// Handle Delete
if (isset($_GET['delete'])) {
    if(!has_permission('notices_edit')) { die("Access Denied to Delete Notice."); }
    $id = (int)$_GET['delete'];
    if ($id > 0) {
        $stmt = $pdo->prepare("DELETE FROM notices WHERE id = ?");
        $stmt->execute([$id]);
    }
    header("Location: notices.php");
    exit;
}

// Fetch All Notices
$stmt = $pdo->query("SELECT * FROM notices ORDER BY notice_date DESC");
$notices = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="card">
    <div class="tanzeem-page-topbar mb-3">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="dashboard.php" class="btn btn-outline-secondary btn-sm tanzeem-back-btn">
                <i class="fas fa-arrow-left"></i> واپس (Back)
            </a>
            <h3 class="mb-0">نوٹیفکیشن / رسید ریکارڈز (All Notices)</h3>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" onclick="tanzeemPrintUrl('print_all_notices.php', this, event)" class="btn btn-warning">
                <i class="fas fa-print"></i> تمام پرنٹ کریں (Print All)
            </button>
            <a href="print_all_notices.php" class="btn btn-outline-secondary">
                <i class="fas fa-eye"></i> دیکھیں (Preview)
            </a>
            <?php if(has_permission('notices_edit')): ?>
            <a href="add_notice.php" class="btn btn-success"><i class="fas fa-plus"></i> نیا اندراج (New Notice)</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (count($notices) > 0): ?>
        <div class="table-responsive" style="margin-top:20px;">
            <table class="table table-bordered table-striped text-center align-middle" dir="rtl">
                <thead class="table-dark">
                    <tr>
                        <th style="width: 8%;">شمار (#)</th>
                        <th style="width: 25%;">عنوان / موضوع (Topic)</th>
                        <th style="width: 14%;">تاریخ (Date)</th>
                        <th style="width: 10%;">زبان (Language)</th>
                        <th style="width: 25%;">خلاصہ تفصیل (Details Preview)</th>
                        <th style="width: 18%;">ایکشن (Actions)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($notices as $index => $notice): 
                        $strip_text = strip_tags($notice['details']);
                        $preview = mb_substr($strip_text, 0, 80, 'UTF-8');
                        if (mb_strlen($strip_text, 'UTF-8') > 80) $preview .= '...';
                        $lang_badge = ($notice['lang'] ?? 'ur') === 'en' ? '<span class="badge bg-secondary">English</span>' : '<span class="badge bg-success">اردو</span>';
                    ?>
                    <tr>
                        <td class="fw-bold"><?php echo $index + 1; ?></td>
                        <td style="text-align: right; font-weight: bold; color: #1b5e20;">
                            <?php echo htmlspecialchars($notice['topic']); ?>
                        </td>
                        <td style="font-family:'Outfit';"><?php echo date('d-m-Y', strtotime($notice['notice_date'])); ?></td>
                        <td><?php echo $lang_badge; ?></td>
                        <td style="text-align: right; font-size: 13px; color: #555;">
                            <?php echo htmlspecialchars($preview); ?>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap justify-content-center gap-1">
                                <button type="button" onclick="tanzeemPrintUrl('generate_notice_pdf.php?id=<?php echo $notice['id']; ?>', this, event)" class="btn btn-primary btn-sm" title="پرنٹ (Stay on Page)">
                                    <i class="fas fa-print"></i> پرنٹ
                                </button>
                                <a href="generate_notice_pdf.php?id=<?php echo $notice['id']; ?>" class="btn btn-outline-secondary btn-sm" title="دیکھیں (Preview)">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <?php if(has_permission('notices_edit')): ?>
                                <a href="edit_notice.php?id=<?php echo $notice['id']; ?>" class="btn btn-info btn-sm" title="ترمیم"><i class="fas fa-edit"></i> ترمیم</a>
                                <a href="notices.php?delete=<?php echo $notice['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('کیا آپ واقعی یہ نوٹس حذف کرنا چاہتے ہیں؟')" title="حذف"><i class="fas fa-trash"></i></a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p style="text-align:center; padding:30px; color:#666;" class="fs-5">کوئی نوٹیفکیشن / رسید ریکارڈ موجود نہیں ہے۔</p>
    <?php endif; ?>
</div>

<?php include 'footer.php'; ?>
