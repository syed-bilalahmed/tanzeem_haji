<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('salaries')) { die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to manage salary templates.</div>"); }

if (isset($_GET['delete'])) {
    if (!has_permission('salaries')) { die("Access Denied to Delete Template."); }
    $id = (int)$_GET['delete'];
    if ($id > 0) {
        $pdo->prepare("DELETE FROM salary_templates WHERE id = ? AND is_default = 0")->execute([$id]);
    }
    header("Location: templates.php");
    exit;
}

include 'header.php';

$stmt = $pdo->query("SELECT * FROM salary_templates ORDER BY id ASC");
$templates = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="card" dir="rtl">
    <div class="tanzeem-page-topbar mb-3">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="salaries.php" class="btn btn-outline-secondary btn-sm tanzeem-back-btn"><i class="fas fa-arrow-right"></i> واپس (Back)</a>
            <h2 class="section-title mb-0">رسیدوں کے ٹیمپلیٹس (Receipt Templates)</h2>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="generate_salary.php" class="btn btn-warning">تنخواہ جاری کریں (Generator)</a>
            <a href="add_template.php" class="btn btn-success"><i class="fas fa-plus"></i> نیا ٹیمپلیٹ (New Template)</a>
        </div>
    </div>

    <div class="table-responsive mt-2">
    <table class="table table-bordered table-striped align-middle mb-0" dir="rtl">
        <thead class="table-dark">
            <tr>
                <th>ID</th>
                <th>عنوان (Title)</th>
                <th>عبارت (Preview Text)</th>
                <th>ایکشن (Action)</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($templates as $tpl): ?>
            <tr>
                <td><?php echo $tpl['id']; ?></td>
                <td><strong><?php echo htmlspecialchars($tpl['title']); ?></strong></td>
                <td style="font-family:'Noto Nastaliq Urdu', serif;"><?php echo htmlspecialchars($tpl['template_text']); ?></td>
                <td class="text-nowrap">
                    <a href="edit_template.php?id=<?php echo $tpl['id']; ?>" class="btn btn-primary btn-sm"><i class="fas fa-edit"></i> ترمیم (Edit)</a>
                    <?php if(!$tpl['is_default']): ?>
                    <a href="templates.php?delete=<?php echo $tpl['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('کیا آپ واقعی یہ ٹیمپلیٹ ختم کرنا چاہتے ہیں؟')">ختم کریں</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php include 'footer.php'; ?>
