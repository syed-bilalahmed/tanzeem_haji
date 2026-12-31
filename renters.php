<?php
include 'config.php';
include_once 'auth_session.php';
// if (!has_permission('rents')) { die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied.</div>"); }

if (isset($_GET['delete'])) {
    if (!has_permission('rents')) { die("Access Denied to Archive Renter."); }
    $id = (int)$_GET['delete'];
    if ($id > 0) {
        $pdo->prepare("UPDATE renters SET status='inactive' WHERE id=?")->execute([$id]);
    }
    header("Location: renters.php");
    exit;
}

include 'header.php';

$stmt = $pdo->query("SELECT * FROM renters WHERE status='active' ORDER BY id ASC");
$renters = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="card" dir="rtl">
    <div class="tanzeem-page-topbar mb-3">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="rents_detail.php" class="btn btn-outline-secondary btn-sm tanzeem-back-btn"><i class="fas fa-arrow-right"></i> واپس (Back)</a>
            <h2 class="section-title mb-0">دکانداروں کی فہرست (Shopkeepers)</h2>
        </div>
        <div>
            <a href="add_renter.php" class="btn btn-success"><i class="fas fa-plus"></i> نیا دکاندار (Add New)</a>
        </div>
    </div>

    <div class="table-responsive mt-2">
    <table class="table table-bordered table-striped align-middle mb-0" dir="rtl">
        <thead class="table-dark">
            <tr>
                <th>شمار</th>
                <th>دکان نمبر (Shop No)</th>
                <th>دکان کا نام (Shop Name)</th>
                <th>دکاندار کا نام (Shopkeeper)</th>
                <th>ماہانہ کرایہ (Monthly Rent)</th>
                <th>فون نمبر</th>
                <th>ایکشن</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($renters as $renter): ?>
            <tr>
                <td><?php echo $renter['id']; ?></td>
                <td><?php echo htmlspecialchars($renter['shop_no']); ?></td>
                <td><?php echo htmlspecialchars($renter['shop_name']); ?></td>
                <td><?php echo htmlspecialchars($renter['shopkeeper_name']); ?></td>
                <td><?php echo number_format($renter['monthly_rent']); ?></td>
                <td><?php echo htmlspecialchars($renter['phone']); ?></td>
                <td class="text-nowrap">
                    <a href="edit_renter.php?id=<?php echo $renter['id']; ?>" class="btn btn-primary btn-sm"><i class="fas fa-edit"></i> ترمیم (Edit)</a>
                    <a href="renters.php?delete=<?php echo $renter['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('کیا آپ واقعی اس دکاندار کو غیر فعال کرنا چاہتے ہیں؟')">غیر فعال (Archive)</a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php include 'footer.php'; ?>
