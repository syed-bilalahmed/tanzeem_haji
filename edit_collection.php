<?php 
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('collections_edit')) { die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have edit permissions for collections.</div>"); }
include 'header.php'; 

if (!isset($_GET['id'])) {
    echo "<div class='alert alert-danger'>ID not provided.</div>";
    exit;
}

$id = $_GET['id'];
$stmt = $pdo->prepare("SELECT * FROM collections WHERE id = ?");
$stmt->execute([$id]);
$col = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$col) {
    echo "<div class='alert alert-danger'>Record not found.</div>";
    exit;
}

// Fetch Active Cabinet Members for fallback
$sigs = [];
try {
    $stmt_sig = $pdo->query("SELECT role_key, name_ur, name_en FROM signature_members WHERE member_type = 'cabinet' AND status = 'active'");
    while ($row = $stmt_sig->fetch(PDO::FETCH_ASSOC)) {
        $sigs[$row['role_key']] = $row['name_ur'] ?: $row['name_en'];
    }
} catch (PDOException $e) {}

// Calculate pre-filled notes sum and misc values for each location
$denominations = [5000, 1000, 500, 100, 50, 20, 10];
$locations = ['darbar', 'andron', 'beron'];
$misc_vals = [];
$notes_sums = [];

foreach ($locations as $loc) {
    $notes_sum = 0;
    foreach ($denominations as $d) {
        $notes_sum += ($col[$loc . '_' . $d] ?? 0) * $d;
    }
    $notes_sums[$loc] = $notes_sum;
    $misc_vals[$loc] = max(0, ($col[$loc . '_total'] ?? 0) - $notes_sum);
}
?>

<div class="row mb-4 g-2 align-items-center">
    <div class="col-12 col-sm-6">
        <h2 class="section-title mb-0">ریکارڈ ترمیم کریں (Edit Collection)</h2>
    </div>
    <div class="col-12 col-sm-6 d-flex justify-content-sm-end">
        <a href="collections.php" class="btn btn-secondary tanzeem-back-btn"><i class="fas fa-arrow-left"></i> واپس جائیں (Back)</a>
    </div>
</div>

<div class="card border-0 shadow-sm p-3 p-md-4">
    <form action="update_collection.php" method="POST">
        <input type="hidden" name="id" value="<?php echo $col['id']; ?>">
        
        <div class="row align-items-center mb-4">
            <div class="col-12 col-md-5">
                <label class="form-label fw-bold">تاریخ (Date):</label>
                <input type="date" name="collection_date" required value="<?php echo htmlspecialchars($col['collection_date']); ?>" class="form-control" style="width:100%; max-width:300px; font-size:1.1em;">
            </div>
            <div class="col-12 col-md-7 text-md-end mt-3 mt-md-0">
                <button type="button" onclick="toggleDenominations()" id="toggleDenomBtn" class="btn btn-outline-primary fw-bold"><i class="fas fa-eye-slash me-2"></i>تفصیلی نوٹ کاؤنٹر چھپائیں (Hide Note Counter)</button>
            </div>
        </div>

        <!-- Main Grid for Entry (RTL order: Darbar rightmost, Andron middle, Beron leftmost) -->
        <div class="collection-grid text-end" dir="rtl">
            
            <!-- Darbar Masrooq -->
            <div class="location-column border rounded overflow-hidden">
                <div class="location-header bg-dark text-white text-center py-2 fw-bold" style="font-size:1.1em;">دربار معہ (Darbar)</div>
                
                <!-- Denomination Counter Rows -->
                <div class="denom-rows-container">
                    <div style="display:flex; background:#f1f5f9; font-weight:bold; padding:8px; border-bottom:1px solid #cbd5e1;">
                        <span style="flex:1; text-align:center">تعداد (Count)</span>
                        <span style="width:70px; text-align:center">نوٹ</span>
                    </div>
                    <?php foreach($denominations as $denom): 
                        $key = 'darbar_'.$denom;
                        $raw_val = $col[$key] ?? 0;
                        $val = ($raw_val > 0) ? $raw_val : '';
                    ?>
                    <div class="denomination-row d-flex align-items-center p-1 border-bottom">
                        <input type="number" name="<?php echo $key; ?>" value="<?php echo htmlspecialchars($val); ?>" placeholder="0" min="0" oninput="calculateTotal('darbar')" class="count-input form-control text-center" style="max-width:100px; border-radius:6px;" data-loc="darbar" data-val="<?php echo $denom; ?>">
                        <div class="denom-label text-center fw-bold text-muted" style="width:70px; font-family:'Outfit';"><?php echo $denom; ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Direct / Misc Amount Input -->
                <div class="p-3 border-top bg-light text-center">
                    <label class="form-label small fw-bold mb-1 d-block text-dark">براہِ راست یا متفرق رقم (Direct / Misc Total):</label>
                    <div class="input-group input-group-sm mx-auto" style="max-width:160px;">
                        <span class="input-group-text fw-bold">Rs.</span>
                        <input type="number" name="darbar_misc" id="misc_darbar" value="<?php echo htmlspecialchars($misc_vals['darbar']); ?>" min="0" oninput="calculateTotal('darbar')" class="form-control text-center fw-bold" style="font-family:'Outfit';">
                    </div>
                </div>

                <!-- Grand Total Row -->
                <div class="total-row p-3 text-center bg-dark text-white" style="border-top:1px solid #cbd5e1;">
                    <strong class="d-block mb-1">کل میزان (Total): </strong>
                    <input type="number" name="darbar_total" id="total_darbar" value="<?php echo htmlspecialchars($col['darbar_total'] ?? 0); ?>" readonly class="form-control text-center d-inline-block fw-bold border-0 bg-transparent text-white" style="width:140px; font-size:1.25rem; font-family:'Outfit';">
                </div>
            </div>

            <!-- Masjid Andron (Inner) -->
            <div class="location-column border rounded overflow-hidden">
                <div class="location-header bg-dark text-white text-center py-2 fw-bold" style="font-size:1.1em;">مسجد اندرون (Inner Mosque)</div>
                
                <!-- Denomination Counter Rows -->
                <div class="denom-rows-container">
                    <div style="display:flex; background:#f1f5f9; font-weight:bold; padding:8px; border-bottom:1px solid #cbd5e1;">
                        <span style="flex:1; text-align:center">تعداد (Count)</span>
                        <span style="width:70px; text-align:center">نوٹ</span>
                    </div>
                    <?php foreach($denominations as $denom): 
                        $key = 'andron_'.$denom;
                        $raw_val = $col[$key] ?? 0;
                        $val = ($raw_val > 0) ? $raw_val : '';
                    ?>
                    <div class="denomination-row d-flex align-items-center p-1 border-bottom">
                        <input type="number" name="<?php echo $key; ?>" value="<?php echo htmlspecialchars($val); ?>" placeholder="0" min="0" oninput="calculateTotal('andron')" class="count-input form-control text-center" style="max-width:100px; border-radius:6px;" data-loc="andron" data-val="<?php echo $denom; ?>">
                        <div class="denom-label text-center fw-bold text-muted" style="width:70px; font-family:'Outfit';"><?php echo $denom; ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Direct / Misc Amount Input -->
                <div class="p-3 border-top bg-light text-center">
                    <label class="form-label small fw-bold mb-1 d-block text-dark">براہِ راست یا متفرق رقم (Direct / Misc Total):</label>
                    <div class="input-group input-group-sm mx-auto" style="max-width:160px;">
                        <span class="input-group-text fw-bold">Rs.</span>
                        <input type="number" name="andron_misc" id="misc_andron" value="<?php echo htmlspecialchars($misc_vals['andron']); ?>" min="0" oninput="calculateTotal('andron')" class="form-control text-center fw-bold" style="font-family:'Outfit';">
                    </div>
                </div>

                <!-- Grand Total Row -->
                <div class="total-row p-3 text-center bg-dark text-white" style="border-top:1px solid #cbd5e1;">
                    <strong class="d-block mb-1">کل میزان (Total): </strong>
                    <input type="number" name="andron_total" id="total_andron" value="<?php echo htmlspecialchars($col['andron_total'] ?? 0); ?>" readonly class="form-control text-center d-inline-block fw-bold border-0 bg-transparent text-white" style="width:140px; font-size:1.25rem; font-family:'Outfit';">
                </div>
            </div>

            <!-- Masjid Beron (Outer) -->
            <div class="location-column border rounded overflow-hidden">
                <div class="location-header bg-dark text-white text-center py-2 fw-bold" style="font-size:1.1em;">مسجد بیرون (Outer Mosque)</div>
                
                <!-- Denomination Counter Rows -->
                <div class="denom-rows-container">
                    <div style="display:flex; background:#f1f5f9; font-weight:bold; padding:8px; border-bottom:1px solid #cbd5e1;">
                        <span style="flex:1; text-align:center">تعداد (Count)</span>
                        <span style="width:70px; text-align:center">نوٹ</span>
                    </div>
                    <?php foreach($denominations as $denom): 
                        $key = 'beron_'.$denom;
                        $raw_val = $col[$key] ?? 0;
                        $val = ($raw_val > 0) ? $raw_val : '';
                    ?>
                    <div class="denomination-row d-flex align-items-center p-1 border-bottom">
                        <input type="number" name="<?php echo $key; ?>" value="<?php echo htmlspecialchars($val); ?>" placeholder="0" min="0" oninput="calculateTotal('beron')" class="count-input form-control text-center" style="max-width:100px; border-radius:6px;" data-loc="beron" data-val="<?php echo $denom; ?>">
                        <div class="denom-label text-center fw-bold text-muted" style="width:70px; font-family:'Outfit';"><?php echo $denom; ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Direct / Misc Amount Input -->
                <div class="p-3 border-top bg-light text-center">
                    <label class="form-label small fw-bold mb-1 d-block text-dark">براہِ راست یا متفرق رقم (Direct / Misc Total):</label>
                    <div class="input-group input-group-sm mx-auto" style="max-width:160px;">
                        <span class="input-group-text fw-bold">Rs.</span>
                        <input type="number" name="beron_misc" id="misc_beron" value="<?php echo htmlspecialchars($misc_vals['beron']); ?>" min="0" oninput="calculateTotal('beron')" class="form-control text-center fw-bold" style="font-family:'Outfit';">
                    </div>
                </div>

                <!-- Grand Total Row -->
                <div class="total-row p-3 text-center bg-dark text-white" style="border-top:1px solid #cbd5e1;">
                    <strong class="d-block mb-1">کل میزان (Total): </strong>
                    <input type="number" name="beron_total" id="total_beron" value="<?php echo htmlspecialchars($col['beron_total'] ?? 0); ?>" readonly class="form-control text-center d-inline-block fw-bold border-0 bg-transparent text-white" style="width:140px; font-size:1.25rem; font-family:'Outfit';">
                </div>
            </div>
        
        </div>

        <!-- Officials / Cabinet Signatures -->
        <div class="d-flex justify-content-between align-items-center mt-4 border-bottom pb-2" dir="rtl">
            <h4 class="mb-0 fw-bold"><i class="fas fa-signature text-primary me-2"></i>کابینہ و عہدیداران کے دستخط (Cabinet Officials & Signatures)</h4>
            <small class="text-muted"><a href="admin_signature_members.php" target="_blank" class="text-decoration-none"><i class="fas fa-cog me-1"></i>دستخط تبدیل کریں (Edit Signatures)</a></small>
        </div>
        <div class="row text-end mt-3" dir="rtl">
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold text-success">صدر تنظیم (President):</label>
                <input type="text" name="sadr" value="<?php echo htmlspecialchars(!empty($col['sadr']) ? $col['sadr'] : ($sigs['sadr'] ?? 'Col Kamil Shah ( R )')); ?>" class="form-control" placeholder="صدر کا نام">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold text-success">فنانس سیکرٹری (Finance Secretary):</label>
                <input type="text" name="finance_secretary" value="<?php echo htmlspecialchars(!empty($col['finance_secretary']) ? $col['finance_secretary'] : ($sigs['finance'] ?? 'Syed Afiat Hussain Shah')); ?>" class="form-control" placeholder="فنانس سیکرٹری کا نام">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold">نائب صدر (Vice President):</label>
                <input type="text" name="naib_saddar" value="<?php echo htmlspecialchars(!empty($col['naib_saddar']) ? $col['naib_saddar'] : ($sigs['naibsadr'] ?? 'Syed Amjid Ali Shah')); ?>" class="form-control" placeholder="نائب صدر کا نام">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold">جنرل سیکرٹری (General Secretary):</label>
                <input type="text" name="general_secretary" value="<?php echo htmlspecialchars(!empty($col['general_secretary']) ? $col['general_secretary'] : ($sigs['gensec'] ?? 'Syed Waqar Shah')); ?>" class="form-control" placeholder="جنرل سیکرٹری کا نام">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold">جوائنٹ سیکرٹری (Joint Secretary):</label>
                <input type="text" name="joint_secretary" value="<?php echo htmlspecialchars(!empty($col['joint_secretary']) ? $col['joint_secretary'] : ($sigs['joint'] ?? '')); ?>" placeholder="جوائنٹ سیکرٹری کا نام" class="form-control">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold">انفارمیشن سیکرٹری (Information Secretary):</label>
                <input type="text" name="information_secretary" value="<?php echo htmlspecialchars(!empty($col['information_secretary']) ? $col['information_secretary'] : ($sigs['info'] ?? 'Waleed Sabirr')); ?>" class="form-control" placeholder="انفارمیشن سیکرٹری کا نام">
            </div>
        </div>

        <div class="text-center mt-4">
            <button type="submit" class="btn btn-primary btn-lg px-5"><i class="fas fa-save me-2"></i>اپ ڈیٹ کریں (Update Entry)</button>
        </div>
    </form>
</div>

<script>
let isDenomsVisible = true;

function toggleDenominations() {
    const containers = document.querySelectorAll('.denom-rows-container');
    const btn = document.getElementById('toggleDenomBtn');
    
    isDenomsVisible = !isDenomsVisible;
    
    containers.forEach(container => {
        if (isDenomsVisible) {
            container.style.display = 'block';
        } else {
            container.style.display = 'none';
        }
    });
    
    if (isDenomsVisible) {
        btn.innerHTML = '<i class="fas fa-eye-slash me-2"></i>تفصیلی نوٹ کاؤنٹر چھپائیں (Hide Note Counter)';
        btn.className = 'btn btn-outline-primary fw-bold';
    } else {
        btn.innerHTML = '<i class="fas fa-eye me-2"></i>تفصیلی نوٹ کاؤنٹر دکھائیں (Show Note Counter)';
        btn.className = 'btn btn-primary fw-bold';
    }
}

function calculateTotal(loc) {
    let locations = loc ? [loc] : ['darbar', 'andron', 'beron'];
    
    locations.forEach(location => {
        let inputs = document.querySelectorAll(`.count-input[data-loc="${location}"]`);
        let notes_total = 0;
        
        inputs.forEach(input => {
            let val = parseInt(input.dataset.val) || 0;
            let rawVal = input.value.trim();
            let count = (rawVal !== '') ? parseInt(rawVal) || 0 : 0;
            notes_total += (count * val);
        });
        
        let misc_input = document.getElementById('misc_' + location);
        let misc_val = parseFloat(misc_input.value) || 0;
        
        let grand = notes_total + misc_val;
        document.getElementById('total_' + location).value = grand;
    });
}
</script>

<?php include 'footer.php'; ?>
