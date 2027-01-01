<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('salaries_edit')) {
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to edit salary records.</div>");
}
include 'header.php';

if (!isset($_GET['month'])) {
    die("Invalid Request");
}
$month = $_GET['month'];

// Update Logic
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $ids = $_POST['id'];
    $texts = $_POST['details_text'];
    
    foreach ($ids as $index => $id) {
        $text = $texts[$index];
        $pdo->prepare("UPDATE salary_payments SET details_text=? WHERE id=?")->execute([$text, $id]);
    }
    echo "<script>alert('Updated successfully!'); window.location.href='salaries.php';</script>";
}

// Fetch Slips
$stmt = $pdo->prepare("
    SELECT sp.*, se.name as emp_name 
    FROM salary_payments sp
    LEFT JOIN salary_employees se ON sp.employee_id = se.id
    WHERE sp.payment_month = ?
");
$stmt->execute([$month]);
$slips = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="card">
    <div class="tanzeem-page-topbar d-flex justify-content-between align-items-center mb-3">
        <h2 class="section-title mb-0">ترمیم کریں (Edit Slips): <?php echo $month; ?></h2>
        <a href="salaries.php" class="btn btn-secondary tanzeem-back-btn">واپس (Back)</a>
    </div>
    
    <form method="post">
        <div class="table-responsive mb-3">
        <table class="table table-bordered" dir="rtl">
            <thead class="table-dark">
                <tr>
                    <th width="10%">ID</th>
                    <th width="20%">ملازم (Employee)</th>
                    <th width="70%">عبارت (Text Content)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($slips as $slip): ?>
                <tr>
                    <td><?php echo $slip['id']; ?></td>
                    <td>
                        <strong><?php echo htmlspecialchars($slip['emp_name'] ?? 'N/A'); ?></strong>
                    </td>
                    <td>
                        <input type="hidden" name="id[]" value="<?php echo $slip['id']; ?>">
                        <textarea name="details_text[]" class="form-control" rows="2" style="font-family:'Noto Nastaliq Urdu', serif; font-size:16px;"><?php echo htmlspecialchars($slip['details_text']); ?></textarea>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <button type="submit" class="btn btn-primary">محفوظ کریں (Save Changes)</button>
    </form>
</div>

<?php include 'footer.php'; ?>
