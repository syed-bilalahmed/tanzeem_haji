<?php 
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('collections')) { 
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view collections.</div>"); 
}
include 'header.php'; 

// Fetch Cabinet Members from Database
$sigs = [];
try {
    $stmt = $pdo->query("SELECT * FROM signature_members WHERE member_type = 'cabinet' AND status = 'active'");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $sigs[$row['role_key']] = $row;
    }
} catch (PDOException $e) {
    // Fallback if table not ready
}
?>

<div class="row mb-4 align-items-center no-print">
    <div class="col-md-7">
        <h3 class="section-title mb-0">خالی یا مینوئل چندہ رسید پرنٹ کریں (Print Blank / Manual Collection Receipt)</h3>
    </div>
    <div class="col-md-5 d-flex justify-content-end">
        <a href="collections.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> واپس جائیں (Back)</a>
    </div>
</div>

<div class="card border-0 shadow-sm p-4">
    <form action="print_collection_manual_view.php" method="POST" target="_blank" id="manualPrintForm">
        <input type="hidden" name="blank_mode" id="blank_mode" value="0">

        <div class="row align-items-center mb-4">
            <div class="col-md-4 mb-3 mb-md-0">
                <label class="form-label fw-bold">تاریخ (Date):</label>
                <input type="date" name="collection_date" id="collection_date" required value="<?php echo date('Y-m-d'); ?>" class="form-control" style="font-size:1.1em;">
            </div>
            <div class="col-md-4 mb-3 mb-md-0">
                <div class="alert alert-info py-2 m-0" style="font-size: 13px;">
                    <strong>نوٹ:</strong> یہ ماڈیول ریکارڈ کو ڈیٹا بیس میں محفوظ <strong>نہیں</strong> کرتا۔ آپ یہاں سے براہِ راست مینوئل پرنٹ نکال سکتے ہیں۔
                </div>
            </div>
            <div class="col-md-4 text-md-end">
                <button type="button" onclick="toggleDenominations()" id="toggleDenomBtn" class="btn btn-outline-primary fw-bold"><i class="fas fa-eye-slash me-2"></i>تفصیلی نوٹ کاؤنٹر چھپائیں (Hide Note Counter)</button>
            </div>
        </div>

        <!-- Main Grid for Count Entry (RTL order: Darbar rightmost, Andron middle, Beron leftmost) -->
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
                    <?php 
                    $denominations = [5000, 1000, 500, 100, 50, 20, 10];
                    foreach($denominations as $denom): ?>
                    <div class="denomination-row d-flex align-items-center p-1 border-bottom">
                        <input type="number" name="darbar_<?php echo $denom; ?>" placeholder="0" min="0" oninput="calculateTotal('darbar')" class="count-input form-control text-center" style="max-width:100px; border-radius:6px;" data-loc="darbar" data-val="<?php echo $denom; ?>">
                        <div class="denom-label text-center fw-bold text-muted" style="width:70px; font-family:'Outfit';"><?php echo $denom; ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Direct / Misc Amount Input -->
                <div class="p-3 border-top bg-light text-center">
                    <label class="form-label small fw-bold mb-1 d-block text-dark">براہِ راست یا متفرق رقم (Direct / Misc Total):</label>
                    <div class="input-group input-group-sm mx-auto" style="max-width:160px;">
                        <span class="input-group-text fw-bold">Rs.</span>
                        <input type="number" name="darbar_misc" id="misc_darbar" value="0" min="0" oninput="calculateTotal('darbar')" class="form-control text-center fw-bold" style="font-family:'Outfit';">
                    </div>
                </div>

                <!-- Grand Total Row -->
                <div class="total-row p-3 text-center bg-dark text-white" style="border-top:1px solid #cbd5e1;">
                    <strong class="d-block mb-1">کل میزان (Total): </strong>
                    <input type="number" name="darbar_total" id="total_darbar" value="0" readonly class="form-control text-center d-inline-block fw-bold border-0 bg-transparent text-white" style="width:140px; font-size:1.25rem; font-family:'Outfit';">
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
                    <?php foreach($denominations as $denom): ?>
                    <div class="denomination-row d-flex align-items-center p-1 border-bottom">
                        <input type="number" name="andron_<?php echo $denom; ?>" placeholder="0" min="0" oninput="calculateTotal('andron')" class="count-input form-control text-center" style="max-width:100px; border-radius:6px;" data-loc="andron" data-val="<?php echo $denom; ?>">
                        <div class="denom-label text-center fw-bold text-muted" style="width:70px; font-family:'Outfit';"><?php echo $denom; ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Direct / Misc Amount Input -->
                <div class="p-3 border-top bg-light text-center">
                    <label class="form-label small fw-bold mb-1 d-block text-dark">براہِ راست یا متفرق رقم (Direct / Misc Total):</label>
                    <div class="input-group input-group-sm mx-auto" style="max-width:160px;">
                        <span class="input-group-text fw-bold">Rs.</span>
                        <input type="number" name="andron_misc" id="misc_andron" value="0" min="0" oninput="calculateTotal('andron')" class="form-control text-center fw-bold" style="font-family:'Outfit';">
                    </div>
                </div>

                <!-- Grand Total Row -->
                <div class="total-row p-3 text-center bg-dark text-white" style="border-top:1px solid #cbd5e1;">
                    <strong class="d-block mb-1">کل میزان (Total): </strong>
                    <input type="number" name="andron_total" id="total_andron" value="0" readonly class="form-control text-center d-inline-block fw-bold border-0 bg-transparent text-white" style="width:140px; font-size:1.25rem; font-family:'Outfit';">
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
                    <?php foreach($denominations as $denom): ?>
                    <div class="denomination-row d-flex align-items-center p-1 border-bottom">
                        <input type="number" name="beron_<?php echo $denom; ?>" placeholder="0" min="0" oninput="calculateTotal('beron')" class="count-input form-control text-center" style="max-width:100px; border-radius:6px;" data-loc="beron" data-val="<?php echo $denom; ?>">
                        <div class="denom-label text-center fw-bold text-muted" style="width:70px; font-family:'Outfit';"><?php echo $denom; ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Direct / Misc Amount Input -->
                <div class="p-3 border-top bg-light text-center">
                    <label class="form-label small fw-bold mb-1 d-block text-dark">براہِ راست یا متفرق رقم (Direct / Misc Total):</label>
                    <div class="input-group input-group-sm mx-auto" style="max-width:160px;">
                        <span class="input-group-text fw-bold">Rs.</span>
                        <input type="number" name="beron_misc" id="misc_beron" value="0" min="0" oninput="calculateTotal('beron')" class="form-control text-center fw-bold" style="font-family:'Outfit';">
                    </div>
                </div>

                <!-- Grand Total Row -->
                <div class="total-row p-3 text-center bg-dark text-white" style="border-top:1px solid #cbd5e1;">
                    <strong class="d-block mb-1">کل میزان (Total): </strong>
                    <input type="number" name="beron_total" id="total_beron" value="0" readonly class="form-control text-center d-inline-block fw-bold border-0 bg-transparent text-white" style="width:140px; font-size:1.25rem; font-family:'Outfit';">
                </div>
            </div>
        
        </div>

        <!-- Officials -->
        <div class="d-flex justify-content-between align-items-center mt-4 border-bottom pb-2" dir="rtl">
            <h4 class="mb-0">عہدیداران و دستخط (Officials & Signatures)</h4>
            <small class="text-muted"><a href="admin_signature_members.php" target="_blank" class="text-decoration-none"><i class="fas fa-external-link-alt me-1"></i> دستخط سیٹنگز تبدیل کریں (Manage Signatures)</a></small>
        </div>
        <div class="row text-end mt-2" dir="rtl">
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold text-success">صدر تنظیم (President):</label>
                <input type="text" name="sadr" value="<?php echo htmlspecialchars($sigs['sadr']['name_ur'] ?? 'Col Kamil Shah ( R )'); ?>" class="form-control" placeholder="صدر کا نام">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold text-success">فنانس سیکرٹری (Finance Secretary):</label>
                <input type="text" name="finance" value="<?php echo htmlspecialchars($sigs['finance']['name_ur'] ?? 'Syed Afiat Hussain Shah'); ?>" class="form-control" placeholder="فنانس سیکرٹری کا نام">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold">نائب صدر (Vice President):</label>
                <input type="text" name="naib_saddar" value="<?php echo htmlspecialchars($sigs['naibsadr']['name_ur'] ?? 'Syed Amjid Ali Shah'); ?>" class="form-control">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold">جنرل سیکرٹری (General Secretary):</label>
                <input type="text" name="general_secretary" value="<?php echo htmlspecialchars($sigs['gensec']['name_ur'] ?? 'Syed Waqar Shah'); ?>" class="form-control">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold">جوائنٹ سیکرٹری (Joint Secretary):</label>
                <input type="text" name="joint_secretary" value="<?php echo htmlspecialchars($sigs['joint']['name_ur'] ?? ''); ?>" placeholder="نام لکھیں" class="form-control">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold">انفارمیشن سیکرٹری (Information Secretary):</label>
                <input type="text" name="information_secretary" value="<?php echo htmlspecialchars($sigs['info']['name_ur'] ?? 'Waleed Sabirr'); ?>" class="form-control">
            </div>
        </div>

        <!-- Submit Actions -->
        <div class="text-center mt-4 pt-3 border-top">
            <button type="button" onclick="printDetailedReceipt(1)" class="btn btn-warning btn-lg px-4 me-2">
                <i class="fas fa-print"></i> خالی رسید پرنٹ کریں (Print Blank)
            </button>
            <button type="button" onclick="printDetailedReceipt(0)" class="btn btn-success btn-lg px-4">
                <i class="fas fa-file-invoice-dollar"></i> مینوئل ڈیٹا پرنٹ کریں (Print With Data)
            </button>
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

function printDetailedReceipt(blankMode) {
    document.getElementById('blank_mode').value = blankMode;
    const dateInput = document.getElementById('collection_date');
    if (blankMode === 1) {
        dateInput.removeAttribute('required');
    } else {
        dateInput.setAttribute('required', 'required');
    }
    document.getElementById('manualPrintForm').submit();
}
</script>

<?php include 'footer.php'; ?>
