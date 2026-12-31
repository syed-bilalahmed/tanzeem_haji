<?php
include 'config.php';
include 'header.php';
include_once 'access_helper.php';

require_role('admin');

if (!isset($_GET['id'])) {
    die('User ID not provided.');
}

$id = $_GET['id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$edit_user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$edit_user) {
    die('User not found.');
}

$modules = get_all_modules();
$available_roles = get_all_roles();
$error = '';
$current_perms = explode(',', $edit_user['permissions']);

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username'] ?? '');
    $role = trim($_POST['role'] ?? 'user');
    
    // Handled allowed permissions
    $permissions_array = [];
    if (isset($_POST['permissions']) && is_array($_POST['permissions'])) {
        foreach ($_POST['permissions'] as $mod_key => $mod_val) {
            $mod_key = trim($mod_key);
            if ($mod_val === 'edit') {
                $permissions_array[] = $mod_key . '_edit';
            } elseif ($mod_val === 'view') {
                $permissions_array[] = $mod_key;
            }
        }
    }
    $permissions_str = implode(',', $permissions_array);
    
    // Password reset Logic
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    if (empty($username)) {
        $error = "یوزر نیم خالی نہیں ہو سکتا۔ (Username cannot be empty.)";
    } else {
        try {
            // Check if username already taken by another user
            $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = LOWER(?) AND id != ?");
            $stmt_check->execute([$username, $id]);
            if ($stmt_check->fetchColumn() > 0) {
                $error = "یہ یوزر نیم پہلے سے کسی اور کے پاس موجود ہے۔ (Username already exists.)";
            } else {
                // Ensure users table role column supports varchar
                try {
                    $pdo->exec("ALTER TABLE users MODIFY COLUMN role VARCHAR(50) NOT NULL DEFAULT 'user'");
                } catch (PDOException $e_col) {}

                if (!empty($password)) {
                    if ($password !== $confirm_password) {
                        $error = "پاس ورڈ آپس میں مماثل نہیں ہیں۔ (Passwords do not match.)";
                    } else {
                        // Update with new password
                        $hashed = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("UPDATE users SET username=?, role=?, permissions=?, password=? WHERE id=?");
                        $stmt->execute([$username, $role, $permissions_str, $hashed, $id]);
                        echo "<script>window.location.href='admin_users.php?msg=updated';</script>";
                        exit;
                    }
                } else {
                    // Update without changing password
                    $stmt = $pdo->prepare("UPDATE users SET username=?, role=?, permissions=? WHERE id=?");
                    $stmt->execute([$username, $role, $permissions_str, $id]);
                    echo "<script>window.location.href='admin_users.php?msg=updated';</script>";
                    exit;
                }
            }
        } catch (PDOException $e) {
            $error = "ڈیٹا بیس کی خرابی: " . htmlspecialchars($e->getMessage());
        }
    }
}
?>

<?php
$current_perm_map = [];
foreach ($modules as $key => $module) {
    if (in_array($key . '_edit', $current_perms)) {
        $current_perm_map[$key] = 'edit';
    } elseif (in_array($key, $current_perms)) {
        $current_perm_map[$key] = 'view';
    } else {
        $current_perm_map[$key] = 'none';
    }
}
?>
<div class="mx-auto" style="max-width: 960px;">
    <div class="tanzeem-page-topbar mb-3">
        <div>
            <h3 class="fw-bold mb-1"><i class="fas fa-user-edit text-warning me-2"></i>یوزر میں ترمیم کریں (Edit User)</h3>
            <span class="text-muted small">یوزر: <strong dir="ltr"><?php echo htmlspecialchars($edit_user['username']); ?></strong></span>
        </div>
        <a href="admin_users.php" class="btn btn-outline-secondary tanzeem-back-btn">
            <i class="fas fa-arrow-left"></i> واپس (Back)
        </a>
    </div>

    <?php if($error): ?>
        <div class="alert alert-danger" dir="rtl"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="card shadow-sm border p-0 overflow-hidden">
        <div class="card-header bg-dark text-white py-3 px-3 px-md-4">
            <h5 class="card-title mb-0 text-white"><i class="fas fa-id-card me-2"></i>ترمیم فارم (Edit User Details)</h5>
        </div>
        <div class="card-body p-3 p-md-4">
            <form method="post" action="" id="editUserForm" dir="rtl" style="text-align: right;">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-bold">یوزر نیم (Username)</label>
                        <input type="text" name="username" class="form-control" value="<?php echo htmlspecialchars($edit_user['username']); ?>" required style="direction: ltr; text-align: left;">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-bold">رول (Role)</label>
                        <select name="role" id="roleSelect" class="form-select">
                            <?php foreach ($available_roles as $r_key => $r_val): ?>
                                <option value="<?php echo $r_key; ?>" <?php if($edit_user['role']==$r_key) echo 'selected'; ?>><?php echo $r_val['label']; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">منتخب کردہ رول کے مطابق ڈیفالٹ اختیارات لاگو ہوں گے۔</small>
                    </div>
                </div>

                <div class="alert alert-info py-2 mt-3">
                    <strong>نوٹ:</strong> اگر آپ پاس ورڈ تبدیل نہیں کرنا چاہتے تو ان خانوں کو خالی چھوڑ دیں۔ (Leave blank if you don't want to change the password.)
                </div>

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-bold">نیا پاس ورڈ (New Password)</label>
                        <div class="position-relative">
                            <input type="password" name="password" id="edit_password" class="form-control" style="direction: ltr; text-align: left; padding-right: 42px;">
                            <button type="button" class="btn btn-sm btn-link text-secondary position-absolute top-50 end-0 translate-middle-y px-2 shadow-none" onclick="toggleEditPw('edit_password', this)" tabindex="-1" aria-label="Show password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-bold">پاس ورڈ کی تصدیق (Confirm Password)</label>
                        <div class="position-relative">
                            <input type="password" name="confirm_password" id="edit_confirm_password" class="form-control" style="direction: ltr; text-align: left; padding-right: 42px;">
                            <button type="button" class="btn btn-sm btn-link text-secondary position-absolute top-50 end-0 translate-middle-y px-2 shadow-none" onclick="toggleEditPw('edit_confirm_password', this)" tabindex="-1" aria-label="Show confirm password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div id="editPwMatchMsg" class="form-text"></div>
                    </div>
                </div>

                <hr class="my-3 my-md-4">

                <div id="permissionsSection" style="<?php echo ($edit_user['role'] === 'admin') ? 'opacity:0.5; pointer-events:none;' : ''; ?>">
                    <div class="d-flex justify-content-between align-items-start align-items-md-center mb-3 flex-wrap gap-2">
                        <div>
                            <h5 class="fw-bold mb-1 text-primary"><i class="fas fa-lock"></i> ماڈیولز کے حقوق (Module Permissions)</h5>
                            <span class="text-muted small">جن حصوں تک رسائی دینا چاہتے ہیں ان کا انتخاب کریں۔</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setAllEditPerms('none')">تمام خالی (None)</button>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="setAllEditPerms('view')">سب دیکھیں (View)</button>
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="setAllEditPerms('edit')">مکمل رسائی (Edit)</button>
                        </div>
                    </div>

                    <div id="editAdminNotice" class="alert alert-info py-2" style="<?php echo ($edit_user['role'] === 'admin') ? '' : 'display:none;'; ?>">
                        <i class="fas fa-info-circle me-1"></i> ایڈمن رول کے پاس تمام ماڈیولز کے مکمل اختیارات خودکار طور پر موجود ہوتے ہیں۔
                    </div>

                    <?php render_module_permission_cards($modules, $current_perm_map); ?>
                </div>

                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-stretch align-items-sm-center gap-2 mt-4 pt-3 border-top">
                    <button type="submit" class="btn btn-warning btn-lg px-4"><i class="fas fa-edit me-1"></i> اپ ڈیٹ کریں (Update User)</button>
                    <a href="admin_users.php" class="btn btn-outline-secondary">واپس (Back)</a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleEditPw(inputId, btn) {
    var inp = document.getElementById(inputId);
    if (!inp) return;
    var isPw = inp.type === 'password';
    inp.type = isPw ? 'text' : 'password';
    btn.innerHTML = isPw ? '<i class="fas fa-eye-slash"></i>' : '<i class="fas fa-eye"></i>';
}

function setAllEditPerms(type) {
    if (document.getElementById('roleSelect').value === 'admin') return;
    document.querySelectorAll('[data-module-card]').forEach(function(card) {
        var targetRadio = card.querySelector('input[type="radio"][value="' + type + '"]');
        if (type === 'edit' && !targetRadio) {
            targetRadio = card.querySelector('input[type="radio"][value="view"]');
        }
        if (targetRadio) {
            targetRadio.checked = true;
        }
    });
}

var epw = document.getElementById('edit_password');
var ecpw = document.getElementById('edit_confirm_password');
var epwMsg = document.getElementById('editPwMatchMsg');
function checkEditPwMatch() {
    if (!ecpw.value && !epw.value) { epwMsg.innerHTML = ''; return; }
    if (epw.value === ecpw.value) {
        epwMsg.innerHTML = '<span class="text-success small"><i class="fas fa-check me-1"></i>پاس ورڈ مماثل ہیں</span>';
    } else {
        epwMsg.innerHTML = '<span class="text-danger small"><i class="fas fa-times me-1"></i>پاس ورڈ مماثل نہیں ہیں</span>';
    }
}
epw.addEventListener('input', checkEditPwMatch);
ecpw.addEventListener('input', checkEditPwMatch);

// Hide permissions if Admin is selected
document.getElementById('roleSelect').addEventListener('change', function() {
    var pSec = document.getElementById('permissionsSection');
    var notice = document.getElementById('editAdminNotice');
    if (this.value === 'admin') {
        pSec.style.opacity = '0.5';
        pSec.style.pointerEvents = 'none';
        if (notice) notice.style.display = 'block';
    } else {
        pSec.style.opacity = '1';
        pSec.style.pointerEvents = 'auto';
        if (notice) notice.style.display = 'none';
    }
});
</script>

<?php include 'footer.php'; ?>
