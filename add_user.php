<?php
include 'config.php';
include 'header.php';
include_once 'access_helper.php';

require_role('admin');

$modules = get_all_modules();
$available_roles = get_all_roles();
$error = '';
$username = '';
$role = 'user';
$selected_perms = [];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username'] ?? '');
    $role = trim($_POST['role'] ?? 'user');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $selected_perms = $_POST['permissions'] ?? [];
    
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

    if (empty($username) || empty($password)) {
        $error = "برائے مہربانی تمام ضروری خانے پُر کریں۔ (Please fill in all required fields.)";
    } elseif ($password !== $confirm_password) {
        $error = "پاس ورڈ آپس میں مماثل نہیں ہیں۔ (Passwords do not match.)";
    } else {
        try {
            // Check if user exists
            $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = LOWER(?)");
            $stmt_check->execute([$username]);
            if ($stmt_check->fetchColumn() > 0) {
                $error = "یہ یوزر نیم پہلے سے موجود ہے۔ (Username already exists.)";
            } else {
                // Ensure users table role column supports varchar
                try {
                    $pdo->exec("ALTER TABLE users MODIFY COLUMN role VARCHAR(50) NOT NULL DEFAULT 'user'");
                } catch (PDOException $e_col) {}

                // Insert
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, password, role, permissions) VALUES (?, ?, ?, ?)");
                $stmt->execute([$username, $hashed, $role, $permissions_str]);
                
                echo "<script>window.location.href='admin_users.php?msg=added';</script>";
                exit;
            }
        } catch (PDOException $e) {
            $error = "ڈیٹا بیس کی خرابی: " . htmlspecialchars($e->getMessage());
        }
    }
}
?>

<div class="mx-auto" style="max-width: 960px;">
    <!-- Page Top Navigation / Title -->
    <div class="tanzeem-page-topbar mb-3">
        <div>
            <h3 class="fw-bold mb-1"><i class="fas fa-user-plus text-success me-2"></i>نیا یوزر بنائیں (Add New User)</h3>
            <span class="text-muted small">نئے صارف کے لاگ ان کوائف اور ماڈیول کے اختیارات درج کریں</span>
        </div>
        <a href="admin_users.php" class="btn btn-outline-secondary tanzeem-back-btn">
            <i class="fas fa-arrow-left"></i> واپس (Back)
        </a>
    </div>

    <?php if($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert" dir="rtl">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Mobile-Friendly User Form -->
    <div class="card shadow-sm border p-0 overflow-hidden">
        <div class="card-header bg-dark text-white py-3 px-3 px-md-4">
            <h5 class="card-title mb-0 text-white"><i class="fas fa-id-card me-2"></i>صارف فارم (User Form)</h5>
        </div>
        <div class="card-body p-3 p-md-4">
            <form method="post" action="" id="addUserForm" dir="rtl">
                <!-- Username & Role -->
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-bold">یوزر نیم (Username) <span class="text-danger">*</span></label>
                        <input type="text"
                               name="username"
                               id="username"
                               class="form-control"
                               value="<?php echo htmlspecialchars($username); ?>"
                               required
                               placeholder="e.g. bilal_ahmed"
                               style="direction: ltr; text-align: left;">
                        <div class="form-text text-muted">انگریزی حروف، اعداد یا انڈرسکور درج کریں۔</div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-bold">سسٹم رول (Role) <span class="text-danger">*</span></label>
                        <select name="role" id="roleSelect" class="form-select">
                            <?php foreach ($available_roles as $r_key => $r_val): ?>
                                <option value="<?php echo $r_key; ?>" <?php echo ($role === $r_key) ? 'selected' : ''; ?>>
                                    <?php echo $r_val['label']; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div id="roleHelp" class="form-text text-muted">منتخب کردہ رول کے مطابق ڈیفالٹ اختیارات لاگو ہوں گے۔</div>
                    </div>
                </div>

                <!-- Password & Confirm Password -->
                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-bold">پاس ورڈ (Password) <span class="text-danger">*</span></label>
                        <div class="position-relative">
                            <input type="password"
                                   name="password"
                                   id="password"
                                   class="form-control"
                                   required
                                   placeholder="پاس ورڈ درج کریں"
                                   style="direction: ltr; text-align: left; padding-right: 42px;">
                            <button type="button" class="btn btn-sm btn-link text-secondary position-absolute top-50 end-0 translate-middle-y px-2 shadow-none" onclick="togglePwVisibility('password', this)" tabindex="-1" aria-label="Show password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-bold">پاس ورڈ کی تصدیق (Confirm Password) <span class="text-danger">*</span></label>
                        <div class="position-relative">
                            <input type="password"
                                   name="confirm_password"
                                   id="confirm_password"
                                   class="form-control"
                                   required
                                   placeholder="پاس ورڈ دوبارہ درج کریں"
                                   style="direction: ltr; text-align: left; padding-right: 42px;">
                            <button type="button" class="btn btn-sm btn-link text-secondary position-absolute top-50 end-0 translate-middle-y px-2 shadow-none" onclick="togglePwVisibility('confirm_password', this)" tabindex="-1" aria-label="Show confirm password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div id="pwMatchMsg" class="form-text"></div>
                    </div>
                </div>

                <hr class="my-3 my-md-4">

                <!-- Module Permissions Section (Responsive Cards) -->
                <div id="permissionsSection">
                    <div class="d-flex justify-content-between align-items-start align-items-md-center mb-3 flex-wrap gap-2">
                        <div>
                            <h5 class="fw-bold mb-1 text-primary"><i class="fas fa-lock me-2"></i>ماڈیولز کے حقوق (Module Permissions)</h5>
                            <span class="text-muted small">جن حصوں تک رسائی دینا چاہتے ہیں ان کا انتخاب کریں۔</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setAllPerms('none')">تمام خالی (None)</button>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="setAllPerms('view')">سب دیکھیں (View)</button>
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="setAllPerms('edit')">مکمل رسائی (Edit)</button>
                        </div>
                    </div>

                    <!-- Admin Alert (shown when Admin role is selected) -->
                    <div id="adminNotice" class="alert alert-info py-2" style="display: none;">
                        <i class="fas fa-info-circle me-1"></i> <strong>ایڈمنسٹریٹر اختیارات:</strong> ایڈمن رول کے پاس تمام ماڈیولز کے مکمل اختیارات ہوتے ہیں، اس لیے انفرادی اختیارات منتخب کرنے کی ضرورت نہیں ہے۔
                    </div>

                    <?php render_module_permission_cards($modules, $selected_perms); ?>
                </div>

                <!-- Submit & Cancel Buttons -->
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-stretch align-items-sm-center gap-2 mt-4 pt-3 border-top">
                    <button type="submit" class="btn btn-success btn-lg px-4">
                        <i class="fas fa-save me-2"></i> محفوظ کریں (Save User)
                    </button>
                    <a href="admin_users.php" class="btn btn-outline-secondary">
                        منسوخ کریں (Cancel)
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function togglePwVisibility(inputId, btn) {
    var inp = document.getElementById(inputId);
    if (!inp) return;
    var isPw = inp.type === 'password';
    inp.type = isPw ? 'text' : 'password';
    btn.innerHTML = isPw ? '<i class="fas fa-eye-slash"></i>' : '<i class="fas fa-eye"></i>';
}

// Toggle permissions section when Admin role is selected
document.getElementById('roleSelect').addEventListener('change', function() {
    var pSec = document.getElementById('permissionsSection');
    var aNotice = document.getElementById('adminNotice');
    if (this.value === 'admin') {
        pSec.style.opacity = '0.5';
        pSec.style.pointerEvents = 'none';
        aNotice.style.display = 'block';
        document.querySelectorAll('input[type="radio"][value="none"]').forEach(function(rb) {
            rb.checked = true;
        });
    } else {
        pSec.style.opacity = '1';
        pSec.style.pointerEvents = 'auto';
        aNotice.style.display = 'none';
    }
});

// Presets: Clear All, View All, Edit All
function setAllPerms(type) {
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

// Password Match Validation
var pw = document.getElementById('password');
var cpw = document.getElementById('confirm_password');
var pwMsg = document.getElementById('pwMatchMsg');

function checkPwMatch() {
    if (!cpw.value) {
        pwMsg.innerHTML = '';
        return;
    }
    if (pw.value === cpw.value) {
        pwMsg.innerHTML = '<span class="text-success small"><i class="fas fa-check me-1"></i>پاس ورڈ مماثل ہیں (Passwords match)</span>';
    } else {
        pwMsg.innerHTML = '<span class="text-danger small"><i class="fas fa-times me-1"></i>پاس ورڈ مماثل نہیں ہیں (Passwords do not match)</span>';
    }
}

pw.addEventListener('input', checkPwMatch);
cpw.addEventListener('input', checkPwMatch);

document.getElementById('addUserForm').addEventListener('submit', function(e) {
    if (pw.value !== cpw.value) {
        e.preventDefault();
        alert('پاس ورڈ آپس میں مماثل نہیں ہیں۔ (Passwords do not match.)');
        cpw.focus();
        return false;
    }
});

// Trigger on load
if (document.getElementById('roleSelect').value === 'admin') {
    document.getElementById('roleSelect').dispatchEvent(new Event('change'));
}
</script>

<?php include 'footer.php'; ?>
