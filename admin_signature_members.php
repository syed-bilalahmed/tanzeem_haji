<?php
include 'config.php';
include 'header.php';

require_role('admin');

$msg = '';
$error = '';
$active_tab = isset($_POST['active_tab']) ? $_POST['active_tab'] : (isset($_GET['tab']) ? $_GET['tab'] : 'cabinet');

// Core cabinet keys that cannot be deleted
$core_cabinet_keys = ['sadr', 'naibsadr', 'gensec', 'joint', 'finance', 'info'];

// 1. Handle Cabinet Member Add
if (isset($_POST['add_cabinet_member'])) {
    $active_tab = 'cabinet';
    $role_key = trim($_POST['role_key']);
    $name_ur = trim($_POST['name_ur']);
    $name_en = trim($_POST['name_en']);
    $role_ur = trim($_POST['role_ur']);
    $role_en = trim($_POST['role_en']);
    $sort_order = (int)$_POST['sort_order'];
    $status = $_POST['status'] === 'inactive' ? 'inactive' : 'active';
    
    if (empty($role_ur)) {
        $error = "عہدہ اردو (Role in Urdu) ضروری ہے۔";
    } else {
        if (empty($role_key)) {
            $role_key = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', str_replace(' ', '_', $role_en))) ?: 'cab_' . time();
        }
        
        $stmt = $pdo->prepare("INSERT INTO signature_members (name_ur, name_en, role_ur, role_en, role_key, member_type, status, sort_order) VALUES (?, ?, ?, ?, ?, 'cabinet', ?, ?)");
        if ($stmt->execute([$name_ur, $name_en, $role_ur, $role_en, $role_key, $status, $sort_order])) {
            $msg = "کابینہ عہدیدار کامیابی سے شامل کر دیا گیا (Cabinet Member Added).";
        } else {
            $error = "اندراج کے دوران خرابی پیش آئی۔";
        }
    }
}

// 2. Handle Cabinet Member Update
if (isset($_POST['update_cabinet_member'])) {
    $active_tab = 'cabinet';
    $id = (int)$_POST['id'];
    $role_key = trim($_POST['role_key']);
    $name_ur = trim($_POST['name_ur']);
    $name_en = trim($_POST['name_en']);
    $role_ur = trim($_POST['role_ur']);
    $role_en = trim($_POST['role_en']);
    $sort_order = (int)$_POST['sort_order'];
    $status = $_POST['status'] === 'inactive' ? 'inactive' : 'active';
    
    if (empty($role_ur)) {
        $error = "عہدہ اردو (Role in Urdu) ضروری ہے۔";
    } else {
        $stmt = $pdo->prepare("UPDATE signature_members SET name_ur = ?, name_en = ?, role_ur = ?, role_en = ?, role_key = ?, status = ?, sort_order = ? WHERE id = ? AND member_type = 'cabinet'");
        if ($stmt->execute([$name_ur, $name_en, $role_ur, $role_en, $role_key, $status, $sort_order, $id])) {
            $msg = "کابینہ عہدیدار کی معلومات کامیابی سے تبدیل ہو گئیں (Cabinet Member Updated).";
        } else {
            $error = "اپ ڈیٹ کے دوران خرابی پیش آئی۔";
        }
    }
}

// 3. Handle Qaum Member Add
if (isset($_POST['add_qoum_member'])) {
    $active_tab = 'qoum';
    $name_ur = trim($_POST['name_ur']);
    $name_en = trim($_POST['name_en']);
    $role_ur = trim($_POST['role_ur']) ?: 'ممبر';
    $role_en = trim($_POST['role_en']) ?: 'Member';
    $sort_order = (int)$_POST['sort_order'];
    $status = $_POST['status'] === 'inactive' ? 'inactive' : 'active';
    
    if (empty($name_ur)) {
        $error = "نام اردو (Name in Urdu) ضروری ہے۔";
    } else {
        $stmt = $pdo->prepare("INSERT INTO signature_members (name_ur, name_en, role_ur, role_en, role_key, member_type, status, sort_order) VALUES (?, ?, ?, ?, 'qoum_member', 'qoum', ?, ?)");
        if ($stmt->execute([$name_ur, $name_en, $role_ur, $role_en, $status, $sort_order])) {
            $msg = "قوم کا ممبر کامیابی کے ساتھ شامل کر دیا گیا (Qaum Member Added).";
        } else {
            $error = "اندراج کے دوران خرابی پیش آئی۔";
        }
    }
}

// 4. Handle Qaum Member Update
if (isset($_POST['update_qoum_member'])) {
    $active_tab = 'qoum';
    $id = (int)$_POST['id'];
    $name_ur = trim($_POST['name_ur']);
    $name_en = trim($_POST['name_en']);
    $role_ur = trim($_POST['role_ur']) ?: 'ممبر';
    $role_en = trim($_POST['role_en']) ?: 'Member';
    $sort_order = (int)$_POST['sort_order'];
    $status = $_POST['status'] === 'inactive' ? 'inactive' : 'active';
    
    if (empty($name_ur)) {
        $error = "نام اردو (Name in Urdu) ضروری ہے۔";
    } else {
        $stmt = $pdo->prepare("UPDATE signature_members SET name_ur = ?, name_en = ?, role_ur = ?, role_en = ?, status = ?, sort_order = ? WHERE id = ? AND member_type = 'qoum'");
        if ($stmt->execute([$name_ur, $name_en, $role_ur, $role_en, $status, $sort_order, $id])) {
            $msg = "ممبر قوم کی تفصیلات کامیابی سے تبدیل ہو گئیں (Qaum Member Updated).";
        } else {
            $error = "اپ ڈیٹ کے دوران خرابی پیش آئی۔";
        }
    }
}

// 5. Handle Delete
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    $stmt = $pdo->prepare("SELECT member_type, role_key FROM signature_members WHERE id = ?");
    $stmt->execute([$id]);
    $member = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($member) {
        if ($member['member_type'] === 'cabinet' && in_array($member['role_key'], $core_cabinet_keys)) {
            $error = "کابینہ کے بنیادی عہدیدار کو حذف نہیں کیا جا سکتا۔ آپ اسے غیر فعال (Inactive) کر سکتے ہیں۔";
            $active_tab = 'cabinet';
        } else {
            $active_tab = $member['member_type'] === 'cabinet' ? 'cabinet' : 'qoum';
            $pdo->prepare("DELETE FROM signature_members WHERE id = ?")->execute([$id]);
            $msg = "ریکارڈ کامیابی سے حذف کر دیا گیا (Deleted Successfully).";
        }
    }
}

// Fetch all members
$cabinet_members = $pdo->query("SELECT * FROM signature_members WHERE member_type = 'cabinet' ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$qoum_members = $pdo->query("SELECT * FROM signature_members WHERE member_type = 'qoum' ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="px-0 py-1">
    <div class="card shadow-sm border-0 mb-4 p-0 overflow-hidden">
        <div class="card-body p-3 p-md-4">
            <div class="tanzeem-page-topbar mb-3">
                <div>
                    <h3 class="fw-bold mb-1"><i class="fas fa-signature text-primary me-2"></i> دستخط ممبران مینجمنٹ (Signature Members)</h3>
                    <p class="text-muted small mb-0">نوٹسز اور رسیدات پر پرنٹ ہونے والے کابینہ عہدیداران اور قوم ممبران کی الگ الگ مینجمنٹ</p>
                </div>
                <a href="dashboard.php" class="btn btn-outline-secondary tanzeem-back-btn"><i class="fas fa-arrow-left"></i> واپس (Back)</a>
            </div>

            <?php if($msg): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-1"></i> <?php echo $msg; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-1"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <!-- Navigation Tabs -->
            <ul class="nav nav-pills mb-4 gap-2" id="memberTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-4 py-2 fw-bold <?php echo $active_tab === 'cabinet' ? 'active' : ''; ?>" id="cabinet-tab" data-bs-toggle="tab" data-bs-target="#cabinet" type="button" role="tab" aria-controls="cabinet" aria-selected="<?php echo $active_tab === 'cabinet' ? 'true' : 'false'; ?>">
                        <i class="fas fa-user-tie me-2"></i> ۱. کابینہ عہدیداران فارم و لسٹ (Cabinet Signatories)
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-4 py-2 fw-bold <?php echo $active_tab === 'qoum' ? 'active' : ''; ?>" id="qoum-tab" data-bs-toggle="tab" data-bs-target="#qoum" type="button" role="tab" aria-controls="qoum" aria-selected="<?php echo $active_tab === 'qoum' ? 'true' : 'false'; ?>">
                        <i class="fas fa-users me-2"></i> ۲. قوم کے ممبران فارم و لسٹ (Qaum Members)
                    </button>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content" id="memberTabsContent">
                
                <!-- ==================== TAB 1: CABINET MEMBERS ==================== -->
                <div class="tab-pane fade <?php echo $active_tab === 'cabinet' ? 'show active' : ''; ?>" id="cabinet" role="tabpanel" aria-labelledby="cabinet-tab">
                    
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 p-3 bg-light rounded border">
                        <div>
                            <h5 class="fw-bold mb-1 text-primary"><i class="fas fa-user-tie me-2"></i> کابینہ عہدیداران (Cabinet Signatories)</h5>
                            <small class="text-muted">یہ عہدیداران نوٹسز اور رسیدات کے دستخطی آپشنز میں ظاہر ہوتے ہیں (جیسے صدر، نائب صدر، وغیرہ)</small>
                        </div>
                        <button type="button" class="btn btn-primary" onclick="showAddCabinetForm()">
                            <i class="fas fa-plus-circle me-1"></i> نیا کابینہ عہدیدار (Add Cabinet Signatory)
                        </button>
                    </div>

                    <!-- Separate Cabinet Add/Edit Form -->
                    <div id="cabinetFormCard" class="card mb-4 shadow-sm border-primary" style="display:none; background:#f8fbff;">
                        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center py-2 px-3">
                            <h6 class="mb-0 fw-bold" id="cabinetFormTitle"><i class="fas fa-edit me-1"></i> کابینہ عہدیدار شامل / تبدیل کریں</h6>
                            <button type="button" class="btn-close btn-close-white btn-sm" onclick="hideCabinetForm()"></button>
                        </div>
                        <div class="card-body p-3">
                            <form method="POST" id="cabinetForm">
                                <input type="hidden" name="active_tab" value="cabinet">
                                <input type="hidden" name="id" id="cab_id">
                                
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-bold text-dark">عہدہ اردو (Role in Urdu): <span class="text-danger">*</span></label>
                                        <input type="text" name="role_ur" id="cab_role_ur" class="form-control" placeholder="مثلاً: صدر تنظیم / جنرل سیکریٹری" required dir="rtl">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-bold text-dark">عہدہ انگریزی (Role in English):</label>
                                        <input type="text" name="role_en" id="cab_role_en" class="form-control" placeholder="e.g. President / General Secretary">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-bold text-dark">کردار کوڈ (Role Key):</label>
                                        <input type="text" name="role_key" id="cab_role_key" class="form-control font-monospace" placeholder="e.g. sadr, gensec">
                                        <small class="text-muted">نئے عہدیدار کیلئے سسٹم خود بھی بنا لے گا</small>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label fw-bold text-dark">نام اردو (Name in Urdu):</label>
                                        <input type="text" name="name_ur" id="cab_name_ur" class="form-control" placeholder="عہدیدار کا اصل نام (اختیاری اگر صرف عہدہ کافی ہو)" dir="rtl">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold text-dark">نام انگریزی (Name in English):</label>
                                        <input type="text" name="name_en" id="cab_name_en" class="form-control" placeholder="e.g. Syed Waqar Hussain Shah">
                                    </div>

                                    <div class="col-md-4">
                                        <label class="form-label fw-bold text-dark">حیثیت (Status):</label>
                                        <select name="status" id="cab_status" class="form-select">
                                            <option value="active">Active (فعال - لسٹ میں ظاہر ہو)</option>
                                            <option value="inactive">Inactive (غیر فعال)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-bold text-dark">ترتیب نمبر (Sort Order):</label>
                                        <input type="number" name="sort_order" id="cab_sort" class="form-control" value="1" min="1">
                                    </div>
                                    <div class="col-md-4 d-flex align-items-end justify-content-end gap-2">
                                        <button type="button" class="btn btn-secondary px-3" onclick="hideCabinetForm()">منسوخ (Cancel)</button>
                                        <button type="submit" name="add_cabinet_member" id="btn_cab_add" class="btn btn-primary px-4"><i class="fas fa-save me-1"></i> محفوظ کریں</button>
                                        <button type="submit" name="update_cabinet_member" id="btn_cab_update" class="btn btn-warning px-4 text-dark fw-bold" style="display:none;"><i class="fas fa-check-circle me-1"></i> اپ ڈیٹ کریں</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Cabinet Signatories Table -->
                    <div class="table-responsive border rounded">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-primary text-nowrap">
                                <tr>
                                    <th style="width: 70px;">ترتیب</th>
                                    <th>کردار کوڈ (Role Key)</th>
                                    <th>عہدہ اردو (Role Urdu)</th>
                                    <th>عہدہ انگریزی (Role English)</th>
                                    <th>نام اردو (Name Urdu)</th>
                                    <th>نام انگریزی (Name English)</th>
                                    <th>حیثیت</th>
                                    <th style="width: 130px;" class="text-center">عملیات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(empty($cabinet_members)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-4">کوئی کابینہ عہدیدار موجود نہیں ہے۔</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($cabinet_members as $m): ?>
                                    <tr>
                                        <td class="text-center"><span class="badge bg-secondary rounded-pill"><?php echo $m['sort_order']; ?></span></td>
                                        <td><span class="badge bg-light text-dark border font-monospace"><?php echo htmlspecialchars($m['role_key']); ?></span></td>
                                        <td><strong class="text-primary"><?php echo htmlspecialchars($m['role_ur']); ?></strong></td>
                                        <td><small class="text-muted"><?php echo htmlspecialchars($m['role_en']); ?></small></td>
                                        <td>
                                            <?php if($m['name_ur']): ?>
                                                <span class="fw-bold text-success"><?php echo htmlspecialchars($m['name_ur']); ?></span>
                                            <?php else: ?>
                                                <span class="text-muted fst-italic">— (صرف عہدہ)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><small><?php echo htmlspecialchars($m['name_en'] ?: '—'); ?></small></td>
                                        <td>
                                            <?php if($m['status'] == 'active'): ?>
                                                <span class="badge bg-success">فعال (Active)</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">غیر فعال (Inactive)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary me-1" title="ترمیم" onclick='editCabinetMember(<?php echo htmlspecialchars(json_encode($m), ENT_QUOTES); ?>)'>
                                                <i class="fas fa-edit"></i> ترمیم
                                            </button>
                                            <?php if (!in_array($m['role_key'], $core_cabinet_keys)): ?>
                                                <a href="admin_signature_members.php?delete=<?php echo $m['id']; ?>&tab=cabinet" class="btn btn-sm btn-outline-danger" title="حذف" onclick="return confirm('کیا آپ واقعی اس کابینہ عہدیدار کو حذف کرنا چاہتے ہیں؟')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ==================== TAB 2: QAUM MEMBERS ==================== -->
                <div class="tab-pane fade <?php echo $active_tab === 'qoum' ? 'show active' : ''; ?>" id="qoum" role="tabpanel" aria-labelledby="qoum-tab">
                    
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 p-3 bg-light rounded border">
                        <div>
                            <h5 class="fw-bold mb-1 text-success"><i class="fas fa-users me-2"></i> قوم کے ممبران برائے دستخط (Qaum Members)</h5>
                            <small class="text-muted">یہ ممبران اس وقت ٹیبل میں آتے ہیں جب نوٹسز میں "صدر اور قوم کے ممبران" یا "صرف قوم کے ممبران" منتخب ہو</small>
                        </div>
                        <button type="button" class="btn btn-success" onclick="showAddQoumForm()">
                            <i class="fas fa-user-plus me-1"></i> نیا ممبر قوم (Add Qaum Member)
                        </button>
                    </div>

                    <!-- Separate Qaum Member Add/Edit Form -->
                    <div id="qoumFormCard" class="card mb-4 shadow-sm border-success" style="display:none; background:#f4fbf7;">
                        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center py-2 px-3">
                            <h6 class="mb-0 fw-bold" id="qoumFormTitle"><i class="fas fa-user-plus me-1"></i> ممبر قوم شامل / تبدیل کریں</h6>
                            <button type="button" class="btn-close btn-close-white btn-sm" onclick="hideQoumForm()"></button>
                        </div>
                        <div class="card-body p-3">
                            <form method="POST" id="qoumForm">
                                <input type="hidden" name="active_tab" value="qoum">
                                <input type="hidden" name="id" id="qoum_id">
                                
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold text-dark">نام اردو (Name in Urdu): <span class="text-danger">*</span></label>
                                        <input type="text" name="name_ur" id="qoum_name_ur" class="form-control" placeholder="مثلاً: سید فواد حسین شاہ" required dir="rtl">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold text-dark">نام انگریزی (Name in English):</label>
                                        <input type="text" name="name_en" id="qoum_name_en" class="form-control" placeholder="e.g. Syed Fawad Hussain Shah">
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label fw-bold text-dark">عہدہ اردو (Role/Title in Urdu):</label>
                                        <input type="text" name="role_ur" id="qoum_role_ur" class="form-control" value="ممبر" placeholder="مثلاً: ممبر / خزانچی" dir="rtl">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold text-dark">عہدہ انگریزی (Role/Title in English):</label>
                                        <input type="text" name="role_en" id="qoum_role_en" class="form-control" value="Member" placeholder="e.g. Member">
                                    </div>

                                    <div class="col-md-4">
                                        <label class="form-label fw-bold text-dark">حیثیت (Status):</label>
                                        <select name="status" id="qoum_status" class="form-select">
                                            <option value="active">Active (فعال - ٹیبل میں دستخط آئیں)</option>
                                            <option value="inactive">Inactive (غیر فعال)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-bold text-dark">ترتیب نمبر (Sort Order):</label>
                                        <input type="number" name="sort_order" id="qoum_sort" class="form-control" value="1" min="1">
                                    </div>
                                    <div class="col-md-4 d-flex align-items-end justify-content-end gap-2">
                                        <button type="button" class="btn btn-secondary px-3" onclick="hideQoumForm()">منسوخ (Cancel)</button>
                                        <button type="submit" name="add_qoum_member" id="btn_qoum_add" class="btn btn-success px-4"><i class="fas fa-save me-1"></i> محفوظ کریں</button>
                                        <button type="submit" name="update_qoum_member" id="btn_qoum_update" class="btn btn-warning px-4 text-dark fw-bold" style="display:none;"><i class="fas fa-check-circle me-1"></i> اپ ڈیٹ کریں</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Qaum Members Table -->
                    <div class="table-responsive border rounded">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-success text-nowrap">
                                <tr>
                                    <th style="width: 70px;">ترتیب</th>
                                    <th>نام اردو (Name Urdu)</th>
                                    <th>نام انگریزی (Name English)</th>
                                    <th>عہدہ اردو (Role Urdu)</th>
                                    <th>عہدہ انگریزی (Role English)</th>
                                    <th>حیثیت</th>
                                    <th style="width: 130px;" class="text-center">عملیات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(empty($qoum_members)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">کوئی ممبر قوم موجود نہیں ہے۔</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($qoum_members as $m): ?>
                                    <tr>
                                        <td class="text-center"><span class="badge bg-secondary rounded-pill"><?php echo $m['sort_order']; ?></span></td>
                                        <td><strong class="text-dark"><?php echo htmlspecialchars($m['name_ur']); ?></strong></td>
                                        <td><small class="text-muted"><?php echo htmlspecialchars($m['name_en'] ?: '—'); ?></small></td>
                                        <td><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($m['role_ur']); ?></span></td>
                                        <td><small><?php echo htmlspecialchars($m['role_en']); ?></small></td>
                                        <td>
                                            <?php if($m['status'] == 'active'): ?>
                                                <span class="badge bg-success">فعال (Active)</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">غیر فعال (Inactive)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary me-1" title="ترمیم" onclick='editQoumMember(<?php echo htmlspecialchars(json_encode($m), ENT_QUOTES); ?>)'>
                                                <i class="fas fa-edit"></i> ترمیم
                                            </button>
                                            <a href="admin_signature_members.php?delete=<?php echo $m['id']; ?>&tab=qoum" class="btn btn-sm btn-outline-danger" title="حذف" onclick="return confirm('کیا آپ واقعی اس ممبر کو حذف کرنا چاہتے ہیں؟')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                </div>

            </div>
        </div>
    </div>
</div>

<script>
// ================= CABINET FORM FUNCTIONS =================
function resetCabinetForm() {
    document.getElementById('cab_id').value = '';
    document.getElementById('cab_role_key').value = '';
    document.getElementById('cab_role_ur').value = '';
    document.getElementById('cab_role_en').value = '';
    document.getElementById('cab_name_ur').value = '';
    document.getElementById('cab_name_en').value = '';
    document.getElementById('cab_status').value = 'active';
    document.getElementById('cab_sort').value = '<?php echo count($cabinet_members) + 1; ?>';
}

function showAddCabinetForm() {
    resetCabinetForm();
    document.getElementById('cabinetFormTitle').innerHTML = '<i class="fas fa-plus-circle me-1"></i> نیا کابینہ عہدیدار شامل کریں (Add Cabinet Signatory)';
    document.getElementById('btn_cab_add').style.display = 'inline-block';
    document.getElementById('btn_cab_update').style.display = 'none';
    document.getElementById('cabinetFormCard').style.display = 'block';
    document.getElementById('cabinetFormCard').scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function hideCabinetForm() {
    document.getElementById('cabinetFormCard').style.display = 'none';
}

function editCabinetMember(m) {
    resetCabinetForm();
    document.getElementById('cabinetFormTitle').innerHTML = '<i class="fas fa-edit me-1"></i> کابینہ عہدیدار ترمیم کریں (Edit Cabinet Signatory)';
    document.getElementById('btn_cab_add').style.display = 'none';
    document.getElementById('btn_cab_update').style.display = 'inline-block';
    
    document.getElementById('cab_id').value = m.id;
    document.getElementById('cab_role_key').value = m.role_key || '';
    document.getElementById('cab_role_ur').value = m.role_ur || '';
    document.getElementById('cab_role_en').value = m.role_en || '';
    document.getElementById('cab_name_ur').value = m.name_ur || '';
    document.getElementById('cab_name_en').value = m.name_en || '';
    document.getElementById('cab_status').value = m.status || 'active';
    document.getElementById('cab_sort').value = m.sort_order || 1;
    
    document.getElementById('cabinetFormCard').style.display = 'block';
    document.getElementById('cabinetFormCard').scrollIntoView({ behavior: 'smooth', block: 'center' });
}

// ================= QAUM FORM FUNCTIONS =================
function resetQoumForm() {
    document.getElementById('qoum_id').value = '';
    document.getElementById('qoum_name_ur').value = '';
    document.getElementById('qoum_name_en').value = '';
    document.getElementById('qoum_role_ur').value = 'ممبر';
    document.getElementById('qoum_role_en').value = 'Member';
    document.getElementById('qoum_status').value = 'active';
    document.getElementById('qoum_sort').value = '<?php echo count($qoum_members) + 1; ?>';
}

function showAddQoumForm() {
    resetQoumForm();
    document.getElementById('qoumFormTitle').innerHTML = '<i class="fas fa-user-plus me-1"></i> نیا ممبر قوم شامل کریں (Add Qaum Member)';
    document.getElementById('btn_qoum_add').style.display = 'inline-block';
    document.getElementById('btn_qoum_update').style.display = 'none';
    document.getElementById('qoumFormCard').style.display = 'block';
    document.getElementById('qoumFormCard').scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function hideQoumForm() {
    document.getElementById('qoumFormCard').style.display = 'none';
}

function editQoumMember(m) {
    resetQoumForm();
    document.getElementById('qoumFormTitle').innerHTML = '<i class="fas fa-edit me-1"></i> ممبر قوم ترمیم کریں (Edit Qaum Member)';
    document.getElementById('btn_qoum_add').style.display = 'none';
    document.getElementById('btn_qoum_update').style.display = 'inline-block';
    
    document.getElementById('qoum_id').value = m.id;
    document.getElementById('qoum_name_ur').value = m.name_ur || '';
    document.getElementById('qoum_name_en').value = m.name_en || '';
    document.getElementById('qoum_role_ur').value = m.role_ur || 'ممبر';
    document.getElementById('qoum_role_en').value = m.role_en || 'Member';
    document.getElementById('qoum_status').value = m.status || 'active';
    document.getElementById('qoum_sort').value = m.sort_order || 1;
    
    document.getElementById('qoumFormCard').style.display = 'block';
    document.getElementById('qoumFormCard').scrollIntoView({ behavior: 'smooth', block: 'center' });
}
</script>

<?php include 'footer.php'; ?>
