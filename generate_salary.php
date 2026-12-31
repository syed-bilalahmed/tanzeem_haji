<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('salaries_edit')) {
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to generate salaries.</div>");
}
include 'header.php';

function salary_month_number($month_name) {
    $month_name = trim((string)$month_name);
    if ($month_name === '') {
        return null;
    }

    $parsed = DateTime::createFromFormat('!F', $month_name);
    if ($parsed instanceof DateTime) {
        return (int)$parsed->format('n');
    }

    $parsed = DateTime::createFromFormat('!M', $month_name);
    if ($parsed instanceof DateTime) {
        return (int)$parsed->format('n');
    }

    return null;
}

function salary_month_label($month_number) {
    return date('F', mktime(0, 0, 0, (int)$month_number, 1));
}

function is_naseem_employee($name) {
    $n = mb_strtolower(trim((string)$name), 'UTF-8');
    return (strpos($n, 'naseem') !== false || mb_strpos($n, 'نسیم') !== false || strpos($n, 'nasim') !== false);
}

// Fetch Templates
$tpl_stmt = $pdo->query("SELECT * FROM salary_templates ORDER BY id ASC");
$templates = $tpl_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch Active Employees for Display
$emp_stmt = $pdo->query("SELECT * FROM salary_employees WHERE status='active' ORDER BY id ASC");
$active_employees = $emp_stmt->fetchAll(PDO::FETCH_ASSOC);

$month_options = [
    1  => ['en' => 'January',   'ur' => 'جنوری'],
    2  => ['en' => 'February',  'ur' => 'فروری'],
    3  => ['en' => 'March',     'ur' => 'مارچ'],
    4  => ['en' => 'April',     'ur' => 'اپریل'],
    5  => ['en' => 'May',       'ur' => 'مئی'],
    6  => ['en' => 'June',      'ur' => 'جون'],
    7  => ['en' => 'July',      'ur' => 'جولائی'],
    8  => ['en' => 'August',    'ur' => 'اگست'],
    9  => ['en' => 'September', 'ur' => 'ستمبر'],
    10 => ['en' => 'October',   'ur' => 'اکتوبر'],
    11 => ['en' => 'November',  'ur' => 'نومبر'],
    12 => ['en' => 'December',  'ur' => 'دسمبر'],
];

$selected_start_month = date('F');
$selected_year = date('Y');

// If Form Submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $month_start = $_POST['month_name'];
    $year = (int)$_POST['year'];
    $template_id = (int)$_POST['template_id'];
    $selected_emps = $_POST['emp_ids'] ?? []; // Array of selected IDs

    $selected_start_month = $month_start;
    $selected_year = $year;

    $main_month_number = salary_month_number($month_start);

    if ($main_month_number === null) {
        die("Invalid month selected.");
    }

    if (empty($selected_emps)) {
        echo "<script>alert('براہ کرم کم از کم ایک ملازم منتخب کریں!');</script>";
    } else {
        // Get Selected Template Text
        $sel_tpl = $pdo->prepare("SELECT template_text FROM salary_templates WHERE id=?");
        $sel_tpl->execute([$template_id]);
        $raw_text = $sel_tpl->fetchColumn();

        if (!$raw_text) die("Template not found.");

        $count = 0;
        $IN_placeholders = implode(',', array_fill(0, count($selected_emps), '?'));
        $stmt_sel = $pdo->prepare("SELECT * FROM salary_employees WHERE id IN ($IN_placeholders) ORDER BY id ASC");
        $stmt_sel->execute($selected_emps);
        $employees_to_pay = $stmt_sel->fetchAll(PDO::FETCH_ASSOC);

        // Unified payment month for grouping together and printing on ONE single A4 page
        $batch_payment_month = salary_month_label($main_month_number) . " " . $year;

        foreach ($employees_to_pay as $emp) {
            $emp_id = $emp['id'];
            $monthly_amount = (float) $emp['default_amount'];

            // Determine employee specific duration
            $emp_mode = $_POST['emp_months'][$emp_id] ?? '1';

            if ($emp_mode === 'custom') {
                $c_start_name = $_POST['emp_start_month'][$emp_id] ?? $month_start;
                $c_end_name = $_POST['emp_end_month'][$emp_id] ?? $month_start;
                $c_s_num = salary_month_number($c_start_name) ?? $main_month_number;
                $c_e_num = salary_month_number($c_end_name) ?? $main_month_number;
                if ($c_e_num < $c_s_num) {
                    $c_e_num = $c_s_num;
                }
                $emp_month_count = ($c_e_num - $c_s_num) + 1;
                $emp_month_display = ($c_s_num === $c_e_num)
                    ? salary_month_label($c_s_num)
                    : salary_month_label($c_s_num) . ' to ' . salary_month_label($c_e_num);
            } else {
                $emp_month_count = max(1, (int)$emp_mode);
                if ($emp_month_count === 1) {
                    $emp_month_display = salary_month_label($main_month_number);
                } else {
                    $c_s_num = $main_month_number - $emp_month_count + 1;
                    if ($c_s_num < 1) {
                        $c_s_num = 1;
                        $emp_month_count = ($main_month_number - $c_s_num) + 1;
                    }
                    $emp_month_display = salary_month_label($c_s_num) . ' to ' . salary_month_label($main_month_number);
                }
            }

            $total_amount = $monthly_amount * $emp_month_count;
            $name = $emp['name'];
            $desig = $emp['designation'];
            
            // Dynamic Replacement for this employee
            $details = str_replace(
                ['{AMOUNT}', '{MONTH}', '{NAME}', '{DESIGNATION}', '{YEAR}'], 
                [number_format($total_amount, 0, '', ''), $emp_month_display, $name, $desig, $year], 
                $raw_text
            );
            
            // Prevent duplicates for this employee and payment batch month
            $pdo->prepare("DELETE FROM salary_payments WHERE employee_id=? AND payment_month=?")->execute([$emp['id'], $batch_payment_month]);

            $insert = $pdo->prepare("INSERT INTO salary_payments (employee_id, payment_month, payment_year, amount, details_text) VALUES (?, ?, ?, ?, ?)");
            $insert->execute([$emp['id'], $batch_payment_month, $year, $total_amount, $details]);
            $count++;
        }
        
        if ($count === 1) {
            $single_emp_id = $selected_emps[0];
            echo "<script>window.location.href='print_salary_month.php?month=" . urlencode($batch_payment_month) . "&employee_id=" . urlencode($single_emp_id) . "&autoprint=1';</script>";
        } else {
            $emp_ids_str = implode(',', $selected_emps);
            echo "<script>window.location.href='print_salary_month.php?month=" . urlencode($batch_payment_month) . "&employee_ids=" . urlencode($emp_ids_str) . "&autoprint=1';</script>";
        }
        exit;
    }
}
?>

<div class="card" style="max-width:950px; margin:0 auto;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 mb-3" style="border-bottom: 2px solid #0d6efd;">
        <div>
            <h2 class="section-title mb-1">تنخواہ کی رسیدیں جاری کریں (Generate Salaries)</h2>
            <p class="text-muted mb-0" style="font-size: 14px;">
                تمام ملازمین کی تنخواہیں ایک ہی فارم سے جاری کریں اور ایک ہی پیج پر اکٹھی پرنٹ کریں۔ اوپر کی ملازمین کی ماہانہ تنخواہ اور نسیم کے لیے 1 یا زائد مہینے (مثلاً 3 مہینے) منتخب کریں۔
            </p>
        </div>
        <a href="salaries.php" onclick="return tanzeemGoBack('salaries.php', event)" class="btn btn-outline-secondary btn-sm tanzeem-back-btn"><i class="fas fa-arrow-right"></i> واپس (Back)</a>
    </div>
    
    <form method="post" id="salaryForm">
        <div class="row" style="background:#f8f9fa; padding:15px; border-radius:8px; margin-bottom:20px; border:1px solid #e9ecef;">
            <div class="col-md-4">
                <div class="form-group">
                    <label style="font-weight:bold;"><i class="fas fa-calendar-alt text-primary"></i> تنخواہ کا مہینہ (Salary Month):</label>
                    <select name="month_name" id="mainMonthSelect" required class="form-control" style="font-size:15px; font-weight:bold;">
                        <?php foreach ($month_options as $month_number => $m_info): ?>
                            <option value="<?php echo $m_info['en']; ?>" <?php echo ($selected_start_month === $m_info['en']) ? 'selected' : ''; ?>>
                                <?php echo $m_info['en']; ?> (<?php echo $m_info['ur']; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label style="font-weight:bold;"><i class="fas fa-clock text-primary"></i> سال (Year):</label>
                    <input type="number" name="year" id="mainYearInput" required value="<?php echo htmlspecialchars($selected_year); ?>" class="form-control" style="font-size:15px; font-weight:bold;">
                </div>
            </div>
            <div class="col-md-5">
                <div class="form-group">
                    <label style="font-weight:bold;"><i class="fas fa-file-invoice text-primary"></i> ٹیمپلیٹ (Select Template):</label>
                    <select name="template_id" class="form-control" style="font-size:14px;">
                        <?php foreach($templates as $tpl): ?>
                        <option value="<?php echo $tpl['id']; ?>">
                            <?php echo $tpl['title']; ?> 
                            (<?php echo mb_substr($tpl['template_text'], 0, 25); ?>...)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
        
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <h4 style="margin:0; font-weight:bold; color:#333;">
                <i class="fas fa-users text-primary"></i> ملازمین کی تفصیل (Select People & Months)
            </h4>
            <span class="badge bg-light text-dark border" style="font-size:12px; padding:6px 10px;">
                ایک پرنٹ پیج پر 4 رسیدیں پرنٹ ہوتی ہیں
            </span>
        </div>
        
        <div class="table-responsive" style="border:1px solid #dee2e6; border-radius:8px;">
            <table class="table table-bordered table-hover text-center align-middle mb-0" dir="rtl" style="font-size:14px;">
                <thead class="table-dark">
                    <tr>
                        <th width="6%"><input type="checkbox" id="selectAll" checked title="Select All"></th>
                        <th width="20%">نام (Name)</th>
                        <th width="16%">عہدہ (Designation)</th>
                        <th width="14%">ماہانہ تنخواہ</th>
                        <th width="28%">مدت / مہینے (Period / Months)</th>
                        <th width="16%">کل رقم (Total Amount)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $emp_index = 0;
                    foreach($active_employees as $emp): 
                        $emp_index++;
                        $is_naseem = is_naseem_employee($emp['name']);
                        $default_amt = (float)$emp['default_amount'];
                        $row_bg = $is_naseem ? 'background-color: #fff9e6;' : '';
                    ?>
                    <tr style="<?php echo $row_bg; ?>" class="emp-row" data-emp-id="<?php echo $emp['id']; ?>" data-default-amount="<?php echo $default_amt; ?>">
                        <td>
                            <input type="checkbox" name="emp_ids[]" value="<?php echo $emp['id']; ?>" class="emp-checkbox" checked>
                        </td>
                        <td style="text-align:right; font-weight:bold;">
                            <?php echo htmlspecialchars($emp['name']); ?>
                            <?php if ($is_naseem): ?>
                                <span class="badge bg-warning text-dark me-1" style="font-size:11px;">
                                    <i class="fas fa-star"></i> نسیم
                                </span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($emp['designation']); ?></td>
                        <td>
                            <span class="badge bg-secondary" style="font-size:13px; font-weight:normal;">
                                Rs. <?php echo number_format($default_amt); ?>
                            </span>
                        </td>
                        <td style="text-align:right; padding:6px 10px;">
                            <?php if ($is_naseem): ?>
                                <!-- Quick Select Buttons for Naseem -->
                                <div class="btn-group btn-group-sm mb-1 d-flex" role="group">
                                    <button type="button" class="btn btn-outline-primary btn-quick-month" data-emp-id="<?php echo $emp['id']; ?>" data-months="1">
                                        1 مہینہ
                                    </button>
                                    <button type="button" class="btn btn-outline-primary btn-quick-month" data-emp-id="<?php echo $emp['id']; ?>" data-months="2">
                                        2 مہینے
                                    </button>
                                    <button type="button" class="btn btn-primary btn-quick-month" data-emp-id="<?php echo $emp['id']; ?>" data-months="3">
                                        3 مہینے
                                    </button>
                                </div>
                            <?php endif; ?>

                            <select name="emp_months[<?php echo $emp['id']; ?>]" class="form-control form-control-sm emp-duration-select" data-emp-id="<?php echo $emp['id']; ?>" style="font-weight:bold; border-color:<?php echo $is_naseem ? '#f59e0b' : '#ced4da'; ?>;">
                                <option value="1" <?php echo (!$is_naseem) ? 'selected' : ''; ?>>1 مہینہ (فی مہینہ)</option>
                                <option value="2">2 مہینے (2 Months)</option>
                                <option value="3" <?php echo ($is_naseem) ? 'selected' : ''; ?>>3 مہینے (3 Months)</option>
                                <option value="4">4 مہینے (4 Months)</option>
                                <option value="5">5 مہینے (5 Months)</option>
                                <option value="6">6 مہینے (6 Months)</option>
                                <option value="custom">کسٹم مدت (Custom Range)</option>
                            </select>

                            <!-- Custom Month Range Box (Hidden by default unless custom is picked) -->
                            <div class="custom-range-box mt-1" id="customBox_<?php echo $emp['id']; ?>" style="display:none; background:#fff; padding:4px 6px; border:1px dashed #bbb; border-radius:4px;">
                                <div class="d-flex align-items-center gap-1">
                                    <span style="font-size:11px;">از:</span>
                                    <select name="emp_start_month[<?php echo $emp['id']; ?>]" class="form-control form-control-sm emp-custom-start" data-emp-id="<?php echo $emp['id']; ?>" style="font-size:11px; padding:2px;">
                                        <?php foreach ($month_options as $num => $m): ?>
                                            <option value="<?php echo $m['en']; ?>" <?php echo ($selected_start_month === $m['en']) ? 'selected' : ''; ?>>
                                                <?php echo $m['ur']; ?> (<?php echo $m['en']; ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span style="font-size:11px;">تا:</span>
                                    <select name="emp_end_month[<?php echo $emp['id']; ?>]" class="form-control form-control-sm emp-custom-end" data-emp-id="<?php echo $emp['id']; ?>" style="font-size:11px; padding:2px;">
                                        <?php foreach ($month_options as $num => $m): ?>
                                            <option value="<?php echo $m['en']; ?>" <?php echo ($selected_start_month === $m['en']) ? 'selected' : ''; ?>>
                                                <?php echo $m['ur']; ?> (<?php echo $m['en']; ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- Preview Text -->
                            <div class="emp-preview-text text-muted mt-1" id="preview_<?php echo $emp['id']; ?>" style="font-size:12px; font-weight:600;">
                                <!-- Updated dynamically by JS -->
                            </div>
                        </td>
                        <td>
                            <strong class="emp-row-total text-success" id="total_<?php echo $emp['id']; ?>" style="font-size:15px;">
                                Rs. 0
                            </strong>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Summary & Submit Bar -->
        <div style="background:#eef2ff; border:1px solid #c7d2fe; border-radius:8px; padding:15px; margin-top:20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <div>
                <span style="font-size:14px; color:#475569;">کل منتخب ملازمین:</span>
                <strong id="summarySelectedCount" class="badge bg-primary" style="font-size:14px; margin-left:10px;">0</strong>
                <span style="font-size:14px; color:#475569; margin-right:15px;">کل رقم:</span>
                <strong id="summaryGrandTotal" style="font-size:18px; color:#1e3a8a;">Rs. 0</strong>
            </div>

            <button type="submit" class="btn btn-primary btn-lg" style="padding:10px 30px; font-weight:bold; font-size:16px;">
                <i class="fas fa-print"></i> تنخواہ جاری کریں اور پرنٹ نکالیں (Generate & Print)
            </button>
        </div>
    </form>
</div>

<script>
const monthNamesMap = {
    'January': { num: 1, ur: 'جنوری', en: 'January' },
    'February': { num: 2, ur: 'فروری', en: 'February' },
    'March': { num: 3, ur: 'مارچ', en: 'March' },
    'April': { num: 4, ur: 'اپریل', en: 'April' },
    'May': { num: 5, ur: 'مئی', en: 'May' },
    'June': { num: 6, ur: 'جون', en: 'June' },
    'July': { num: 7, ur: 'جولائی', en: 'July' },
    'August': { num: 8, ur: 'اگست', en: 'August' },
    'September': { num: 9, ur: 'ستمبر', en: 'September' },
    'October': { num: 10, ur: 'اکتوبر', en: 'October' },
    'November': { num: 11, ur: 'نومبر', en: 'November' },
    'December': { num: 12, ur: 'دسمبر', en: 'December' }
};

const numToMonthName = {
    1: 'January', 2: 'February', 3: 'March', 4: 'April', 5: 'May', 6: 'June',
    7: 'July', 8: 'August', 9: 'September', 10: 'October', 11: 'November', 12: 'December'
};

const numToMonthUr = {
    1: 'جنوری', 2: 'فروری', 3: 'مارچ', 4: 'اپریل', 5: 'مئی', 6: 'جون',
    7: 'جولائی', 8: 'اگست', 9: 'ستمبر', 10: 'اکتوبر', 11: 'نومبر', 12: 'دسمبر'
};

function formatRs(num) {
    return 'Rs. ' + Number(num).toLocaleString('en-US');
}

function updateAllRows() {
    const mainMonthName = document.getElementById('mainMonthSelect').value;
    const mainYear = document.getElementById('mainYearInput').value;
    const mainMonthInfo = monthNamesMap[mainMonthName] || { num: 10, ur: 'اکتوبر', en: mainMonthName };
    const mainMonthNum = mainMonthInfo.num;

    let grandTotal = 0;
    let selectedCount = 0;

    const rows = document.querySelectorAll('.emp-row');
    rows.forEach(row => {
        const empId = row.dataset.empId;
        const defaultAmt = parseFloat(row.dataset.defaultAmount) || 0;
        const checkbox = row.querySelector('.emp-checkbox');
        const durationSelect = row.querySelector('.emp-duration-select');
        const customBox = document.getElementById('customBox_' + empId);
        const previewEl = document.getElementById('preview_' + empId);
        const totalEl = document.getElementById('total_' + empId);

        const mode = durationSelect.value;
        let count = 1;
        let displayText = '';

        if (mode === 'custom') {
            if (customBox) customBox.style.display = 'block';
            const startSelect = row.querySelector('.emp-custom-start');
            const endSelect = row.querySelector('.emp-custom-end');
            const startMonth = startSelect ? startSelect.value : mainMonthName;
            const endMonth = endSelect ? endSelect.value : mainMonthName;
            const sNum = (monthNamesMap[startMonth] || {}).num || mainMonthNum;
            let eNum = (monthNamesMap[endMonth] || {}).num || mainMonthNum;
            if (eNum < sNum) eNum = sNum;
            count = (eNum - sNum) + 1;
            if (sNum === eNum) {
                displayText = numToMonthUr[sNum] + ' (' + count + ' مہینہ)';
            } else {
                displayText = numToMonthUr[sNum] + ' تا ' + numToMonthUr[eNum] + ' (' + count + ' مہینے)';
            }
        } else {
            if (customBox) customBox.style.display = 'none';
            count = parseInt(mode, 10) || 1;
            if (count === 1) {
                displayText = mainMonthInfo.ur + ' (' + count + ' مہینہ)';
            } else {
                let startNum = mainMonthNum - count + 1;
                if (startNum < 1) startNum = 1;
                const actualCount = (mainMonthNum - startNum) + 1;
                count = actualCount;
                displayText = numToMonthUr[startNum] + ' تا ' + mainMonthInfo.ur + ' (' + count + ' مہینے)';
            }
        }

        const rowTotal = defaultAmt * count;
        if (previewEl) {
            previewEl.innerHTML = '<i class="fas fa-calendar-check text-primary"></i> ' + displayText;
        }
        if (totalEl) {
            totalEl.textContent = formatRs(rowTotal);
        }

        if (checkbox && checkbox.checked) {
            selectedCount++;
            grandTotal += rowTotal;
            row.style.opacity = '1';
        } else {
            row.style.opacity = '0.5';
        }
    });

    document.getElementById('summarySelectedCount').textContent = selectedCount;
    document.getElementById('summaryGrandTotal').textContent = formatRs(grandTotal);
}

// Quick button handler for Naseem
document.querySelectorAll('.btn-quick-month').forEach(btn => {
    btn.addEventListener('click', function() {
        const empId = this.dataset.empId;
        const months = this.dataset.months;
        const row = document.querySelector('.emp-row[data-emp-id="' + empId + '"]');
        if (row) {
            const select = row.querySelector('.emp-duration-select');
            if (select) {
                select.value = months;
            }
            row.querySelectorAll('.btn-quick-month').forEach(b => {
                b.classList.remove('btn-primary');
                b.classList.add('btn-outline-primary');
            });
            this.classList.remove('btn-outline-primary');
            this.classList.add('btn-primary');
            updateAllRows();
        }
    });
});

// Duration select changes
document.querySelectorAll('.emp-duration-select').forEach(sel => {
    sel.addEventListener('change', function() {
        const empId = this.dataset.empId;
        const row = document.querySelector('.emp-row[data-emp-id="' + empId + '"]');
        if (row) {
            const val = this.value;
            row.querySelectorAll('.btn-quick-month').forEach(b => {
                if (b.dataset.months === val) {
                    b.classList.remove('btn-outline-primary');
                    b.classList.add('btn-primary');
                } else {
                    b.classList.remove('btn-primary');
                    b.classList.add('btn-outline-primary');
                }
            });
        }
        updateAllRows();
    });
});

// Custom selects change
document.querySelectorAll('.emp-custom-start, .emp-custom-end').forEach(sel => {
    sel.addEventListener('change', updateAllRows);
});

// Checkbox changes
document.querySelectorAll('.emp-checkbox').forEach(cb => {
    cb.addEventListener('change', updateAllRows);
});

// Select All
document.getElementById('selectAll').addEventListener('change', function() {
    const checkboxes = document.querySelectorAll('.emp-checkbox');
    checkboxes.forEach(cb => cb.checked = this.checked);
    updateAllRows();
});

// Main Month & Year changes
document.getElementById('mainMonthSelect').addEventListener('change', updateAllRows);
document.getElementById('mainYearInput').addEventListener('input', updateAllRows);

// Initial trigger
document.addEventListener('DOMContentLoaded', updateAllRows);
updateAllRows();
</script>

<?php include 'footer.php'; ?>
