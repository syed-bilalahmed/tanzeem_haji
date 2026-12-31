<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('salaries')) { die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view employees.</div>"); }

if (isset($_GET['delete'])) {
    if (!has_permission('salaries')) { die("Access Denied to Archive Employee."); }
    $id = (int)$_GET['delete'];
    if ($id > 0) {
        $pdo->prepare("UPDATE salary_employees SET status='inactive' WHERE id=?")->execute([$id]);
    }
    header("Location: employees.php");
    exit;
}

include 'header.php';

// Fetch Active Employees
$stmt = $pdo->query("SELECT * FROM salary_employees WHERE status='active' ORDER BY id ASC");
$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="card" dir="rtl">
    <div class="tanzeem-page-topbar mb-3">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="salaries.php" class="btn btn-outline-secondary btn-sm tanzeem-back-btn"><i class="fas fa-arrow-right"></i> واپس (Back)</a>
            <h2 class="section-title mb-0">ملازمین کی فہرست (Salary Recipients)</h2>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="generate_salary.php" class="btn btn-warning"><i class="fas fa-magic"></i> تنخواہ جاری کریں (Generate Monthly)</a>
            <a href="add_employee.php" class="btn btn-success"><i class="fas fa-plus"></i> نیا ملازم (Add New)</a>
        </div>
    </div>

    <div class="table-responsive mt-2">
    <table class="table table-bordered table-striped align-middle mb-0" dir="rtl">
        <thead class="table-dark">
            <tr>
                <th>شمار</th>
                <th>نام (Name)</th>
                <th>عہدہ (Designation)</th>
                <th>پہلے سے طے شدہ رقم (Amount)</th>
                <th>فون نمبر</th>
                <th>ایکشن</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($employees as $emp): ?>
            <tr>
                <td><?php echo $emp['id']; ?></td>
                <td><?php echo htmlspecialchars($emp['name']); ?></td>
                <td><?php echo htmlspecialchars($emp['designation']); ?></td>
                <td><?php echo number_format($emp['default_amount']); ?></td>
                <td><?php echo htmlspecialchars($emp['phone']); ?></td>
                <td class="text-nowrap">
                    <a href="edit_employee.php?id=<?php echo $emp['id']; ?>" class="btn btn-primary btn-sm"><i class="fas fa-edit"></i> ترمیم (Edit)</a>
                    <a href="employees.php?delete=<?php echo $emp['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('کیا آپ واقعی اس ملازم کو غیر فعال کرنا چاہتے ہیں؟')">غیر فعال (Archive)</a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php include 'footer.php'; ?>
