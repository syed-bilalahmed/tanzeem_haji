<?php
include 'config.php';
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

// Fetch Templates
$tpl_stmt = $pdo->query("SELECT * FROM salary_templates");
$templates = $tpl_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch Active Employees for Display
$emp_stmt = $pdo->query("SELECT * FROM salary_employees WHERE status='active' ORDER BY id ASC");
$active_employees = $emp_stmt->fetchAll(PDO::FETCH_ASSOC);

$month_options = [
    1 => 'January',
    2 => 'February',
    3 => 'March',
    4 => 'April',
    5 => 'May',
    6 => 'June',
    7 => 'July',
    8 => 'August',
    9 => 'September',
    10 => 'October',
    11 => 'November',
    12 => 'December',
];

$selected_start_month = date('F');
$selected_end_month = '';
$selected_year = date('Y');

// If Form Submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $month_start = $_POST['month_name'];
    $month_end = $_POST['month_to']; // Optional
    $year = $_POST['year'];

    $selected_start_month = $month_start;
    $selected_end_month = $month_end;
    $selected_year = $year;
    
    $template_id = $_POST['template_id'];
    $selected_emps = $_POST['emp_ids'] ?? []; // Array of selected IDs

    $start_month_number = salary_month_number($month_start);
    $end_month_number = !empty($month_end) ? salary_month_number($month_end) : $start_month_number;

    if ($start_month_number === null) {
        die("Invalid start month.");
    }

    if ($end_month_number === null) {
        die("Invalid end month.");
    }

    if ($end_month_number < $start_month_number) {
        die("End month must be the same as or after the start month.");
    }

    $month_count = ($end_month_number - $start_month_number) + 1;
    $month_display = $start_month_number === $end_month_number
        ? salary_month_label($start_month_number)
        : salary_month_label($start_month_number) . ' to ' . salary_month_label($end_month_number);
    $payment_month = $month_display . " " . $year;
    
    if (empty($selected_emps)) {
        echo "<script>alert('Please select at least one employee!');</script>";
    } else {
        // Get Selected Template Text
        $sel_tpl = $pdo->prepare("SELECT template_text FROM salary_templates WHERE id=?");
        $sel_tpl->execute([$template_id]);
        $raw_text = $sel_tpl->fetchColumn();

        if (!$raw_text) die("Template not found.");

        $count = 0;
        $IN_placeholders = implode(',', array_fill(0, count($selected_emps), '?'));
        $stmt_sel = $pdo->prepare("SELECT * FROM salary_employees WHERE id IN ($IN_placeholders)");
        $stmt_sel->execute($selected_emps);
        $employees_to_pay = $stmt_sel->fetchAll(PDO::FETCH_ASSOC);

        foreach ($employees_to_pay as $emp) {
            $monthly_amount = (float) $emp['default_amount'];
            $total_amount = $monthly_amount * $month_count;
            $name = $emp['name'];
            $desig = $emp['designation'];
            
            // Dynamic Replacement for the selected month range
            $details = str_replace(
                ['{AMOUNT}', '{MONTH}', '{NAME}', '{DESIGNATION}', '{YEAR}'], 
                [number_format($total_amount, 0, '', ''), $month_display, $name, $desig, $year], 
                $raw_text
            );
            
            // Prevent duplicates for this employee and month range
            $pdo->prepare("DELETE FROM salary_payments WHERE employee_id=? AND payment_month=?")->execute([$emp['id'], $payment_month]);

            $insert = $pdo->prepare("INSERT INTO salary_payments (employee_id, payment_month, payment_year, amount, details_text) VALUES (?, ?, ?, ?, ?)");
            $insert->execute([$emp['id'], $payment_month, $year, $total_amount, $details]);
            $count++;
        }
        
        echo "<script>alert('$count salary slips generated successfully for $month_count month(s)!'); window.location.href='salaries.php';</script>";
    }
}
?>

<div class="card" style="max-width:800px; margin:0 auto;">
    <h2 class="section-title">تنخواہ کی رسیدیں جاری کریں (Generate Salaries)</h2>
    <p class="text-muted text-center">Select a month or a month range. The amount will be multiplied by the number of months and printed as one slip per employee.</p>
    
    <form method="post">
        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label>مہینہ شروع (Start Month):</label>
                    <select name="month_name" required class="form-control">
                        <?php foreach ($month_options as $month_number => $month_label): ?>
                            <option value="<?php echo $month_label; ?>" <?php echo ($selected_start_month === $month_label) ? 'selected' : ''; ?>>
                                <?php echo $month_label; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>مہینہ ختم (End Month - Optional):</label>
                    <select name="month_to" class="form-control">
                        <option value="">-- Optional --</option>
                        <?php foreach ($month_options as $month_number => $month_label): ?>
                            <option value="<?php echo $month_label; ?>" <?php echo ($selected_end_month === $month_label) ? 'selected' : ''; ?>>
                                <?php echo $month_label; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Leave empty for single month.</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>سال (Year):</label>
                    <input type="number" name="year" required value="<?php echo htmlspecialchars($selected_year); ?>" class="form-control">
                </div>
            </div>
        </div>
        
        <div class="form-group">
            <label>ٹیمپلیٹ منتخب کریں (Select Template):</label>
            <select name="template_id" class="form-control">
                <?php foreach($templates as $tpl): ?>
                <option value="<?php echo $tpl['id']; ?>">
                    <?php echo $tpl['title']; ?> 
                    (<?php echo mb_substr($tpl['template_text'], 0, 30); ?>...)
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <h4 style="margin-top:20px; border-bottom:1px solid #ccc; padding-bottom:5px;">ملازمین منتخب کریں (Select People to Pay)</h4>
        
        <div style="max-height: 400px; overflow-y: auto;">
            <table class="table table-bordered table-sm text-center" dir="rtl">
                <thead class="table-dark">
                    <tr>
                        <th width="10%"><input type="checkbox" id="selectAll" checked></th>
                        <th>نام (Name)</th>
                        <th>عہدہ (Designation)</th>
                        <th>رقم (Amount)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($active_employees as $emp): ?>
                    <tr>
                        <td><input type="checkbox" name="emp_ids[]" value="<?php echo $emp['id']; ?>" class="emp-checkbox" checked></td>
                        <td><?php echo htmlspecialchars($emp['name']); ?></td>
                        <td><?php echo htmlspecialchars($emp['designation']); ?></td>
                        <td><?php echo number_format($emp['default_amount']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <button type="submit" class="btn btn-primary btn-block mt-3">جاری کریں (Generate)</button>
    </form>
    
    <script>
        document.getElementById('selectAll').addEventListener('change', function() {
            var checkboxes = document.querySelectorAll('.emp-checkbox');
            for(var checkbox of checkboxes) {
                checkbox.checked = this.checked;
            }
        });
    </script>
</div>


<?php include 'footer.php'; ?>
