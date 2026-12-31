<?php
include 'config.php';
include 'auth_session.php';

require_role('admin');

// Handle Delete BEFORE header HTML output so header() redirect works reliably
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];

    // Prevent admin from deleting themselves
    if ($id > 0 && $id != (int)$_SESSION['user_id']) {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$id]);
        header("Location: admin_users.php?msg=deleted");
        exit;
    } else {
        header("Location: admin_users.php?msg=self_delete_error");
        exit;
    }
}

include 'header.php';

// Fetch all users
$stmt = $pdo->query("SELECT * FROM users ORDER BY id ASC");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$modules = get_all_modules();
$all_roles = get_all_roles();
?>

<?php if (isset($_GET['msg'])): ?>
    <?php
    $msg_key = $_GET['msg'];
    $is_err = ($msg_key === 'self_delete_error');
    ?>
    <div class="alert <?php echo $is_err ? 'alert-danger' : 'alert-success'; ?> alert-dismissible fade show" role="alert" dir="rtl">
        <?php
        if ($msg_key == 'added') echo "<strong>کامیابی!</strong> نیا یوزر شامل کر لیا گیا (New User Added).";
        elseif ($msg_key == 'updated') echo "<strong>کامیابی!</strong> یوزر اپ ڈیٹ ہو گیا (User Updated).";
        elseif ($msg_key == 'deleted') echo "<strong>کامیابی!</strong> یوزر حذف کر دیا گیا (User Deleted).";
        elseif ($msg_key == 'self_delete_error') echo "<strong>انتباہ!</strong> آپ اپنا موجودہ ایڈمن اکاؤنٹ حذف نہیں کر سکتے۔ (Cannot delete your own active account.)";
        ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="card">
    <div class="tanzeem-page-topbar">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="dashboard.php" class="btn btn-outline-secondary btn-sm tanzeem-back-btn">
                <i class="fas fa-arrow-left"></i> واپس (Back)
            </a>
            <div>
                <h2 class="section-title mb-0"><i class="fas fa-users-cog text-primary me-1"></i> یوزرز مینجمنٹ (User Management)</h2>
                <small class="text-muted">کل یوزرز (Total Users): <?php echo count($users); ?></small>
            </div>
        </div>
        <div class="d-grid d-sm-block w-100 w-sm-auto" style="max-width: 100%; width: auto;">
            <a href="add_user.php" class="btn btn-success w-100"><i class="fas fa-user-plus me-1"></i> نیا یوزر (Add New User)</a>
        </div>
    </div>

    <!-- Search Bar (Easy to locate users on mobile & desktop) -->
    <div class="mb-3" dir="rtl">
        <input type="text" id="userSearchInput" class="form-control" placeholder="یوزر نیم یا رول تلاش کریں... (Search by username or role)" oninput="filterUsers(this.value)">
    </div>

    <!-- Mobile View: Stacked User Cards (Zero horizontal scroll, clear permissions) -->
    <div class="d-md-none" id="mobileUsersList" dir="rtl">
        <?php foreach ($users as $u):
            $r_key = strtolower($u['role'] ?? 'user');
            $r_badge = 'bg-secondary';
            if ($r_key === 'admin') $r_badge = 'bg-danger';
            elseif ($r_key === 'accountant') $r_badge = 'bg-warning text-dark';
            elseif ($r_key === 'manager') $r_badge = 'bg-info text-dark';
            elseif ($r_key === 'user') $r_badge = 'bg-primary';
            $r_label = isset($all_roles[$r_key]) ? $all_roles[$r_key]['label'] : ucfirst($r_key);
            $perm_badges = format_user_permission_badges($u, $modules);
            $search_text = strtolower(($u['username'] ?? '') . ' ' . $r_key . ' ' . strip_tags($r_label));
        ?>
        <div class="mobile-user-card user-searchable-item" data-search="<?php echo htmlspecialchars($search_text, ENT_QUOTES, 'UTF-8'); ?>">
            <div class="mobile-user-card-header">
                <div>
                    <div class="fw-bold fs-5 text-dark" style="direction:ltr; text-align:right; word-break:break-word;">
                        <i class="fas fa-user-circle text-primary ms-1"></i><?php echo htmlspecialchars($u['username']); ?>
                    </div>
                    <small class="text-muted">ID: #<?php echo $u['id']; ?></small>
                </div>
                <span class="badge <?php echo $r_badge; ?> px-2 py-2"><?php echo $r_label; ?></span>
            </div>

            <div class="mb-3">
                <div class="small fw-bold text-secondary mb-1">اجازتیں (Permissions):</div>
                <?php if (empty($perm_badges)): ?>
                    <span class="text-muted small">کوئی نہیں (None)</span>
                <?php else: ?>
                    <div class="d-flex flex-wrap"><?php echo implode('', $perm_badges); ?></div>
                <?php endif; ?>
            </div>

            <div class="d-grid gap-2" style="grid-template-columns: <?php echo ($u['id'] != $_SESSION['user_id']) ? '1fr 1fr' : '1fr'; ?>; display: grid !important;">
                <a href="edit_user.php?id=<?php echo $u['id']; ?>" class="btn btn-warning btn-sm w-100">
                    <i class="fas fa-edit"></i> ترمیم (Edit)
                </a>
                <?php if ($u['id'] != $_SESSION['user_id']): ?>
                    <a href="admin_users.php?delete=<?php echo $u['id']; ?>" class="btn btn-danger btn-sm w-100" onclick="return confirm('واقعی حذف کرنا چاہتے ہیں؟ (Are you sure you want to delete this user?)')">
                        <i class="fas fa-trash"></i> حذف (Delete)
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Desktop View: Structured Table -->
    <div class="table-responsive d-none d-md-block" style="margin-top:10px;">
        <table class="table table-bordered table-striped text-center align-middle" dir="rtl" id="desktopUsersTable">
            <thead class="table-dark">
                <tr>
                    <th>ID</th>
                    <th>یوزر نیم (Username)</th>
                    <th>رول (Role)</th>
                    <th>اجازتیں (Permissions)</th>
                    <th>ایکشن (Action)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u):
                    $r_key = strtolower($u['role'] ?? 'user');
                    $r_badge = 'bg-secondary';
                    if ($r_key === 'admin') $r_badge = 'bg-danger';
                    elseif ($r_key === 'accountant') $r_badge = 'bg-warning text-dark';
                    elseif ($r_key === 'manager') $r_badge = 'bg-info text-dark';
                    elseif ($r_key === 'user') $r_badge = 'bg-primary';
                    $r_label = isset($all_roles[$r_key]) ? $all_roles[$r_key]['label'] : ucfirst($r_key);
                    $perm_badges = format_user_permission_badges($u, $modules);
                    $search_text = strtolower(($u['username'] ?? '') . ' ' . $r_key . ' ' . strip_tags($r_label));
                ?>
                    <tr class="user-searchable-item" data-search="<?php echo htmlspecialchars($search_text, ENT_QUOTES, 'UTF-8'); ?>">
                        <td><?php echo $u['id']; ?></td>
                        <td class="fw-bold" style="direction:ltr;"><?php echo htmlspecialchars($u['username']); ?></td>
                        <td><span class="badge <?php echo $r_badge; ?>"><?php echo $r_label; ?></span></td>
                        <td style="text-align: right; max-width: 380px;">
                            <?php echo empty($perm_badges) ? '<span class="text-muted">کوئی نہیں (None)</span>' : implode(' ', $perm_badges); ?>
                        </td>
                        <td class="text-nowrap">
                            <a href="edit_user.php?id=<?php echo $u['id']; ?>" class="btn btn-warning btn-sm"><i class="fas fa-edit"></i> ترمیم (Edit)</a>
                            <?php if ($u['id'] != $_SESSION['user_id']): ?>
                                <a href="admin_users.php?delete=<?php echo $u['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('واقعی حذف کرنا چاہتے ہیں؟ (Are you sure you want to delete this user?)')"><i class="fas fa-trash"></i> حذف (Delete)</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function filterUsers(query) {
    var q = (query || '').toLowerCase().trim();
    document.querySelectorAll('.user-searchable-item').forEach(function(el) {
        var text = el.getAttribute('data-search') || '';
        el.style.display = (!q || text.indexOf(q) !== -1) ? '' : 'none';
    });
}
</script>

<?php include 'footer.php'; ?>
