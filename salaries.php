<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('salaries')) { 
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view salaries.</div>"); 
}
include 'header.php';

$months_ur = [
    'January' => 'جنوری', 'February' => 'فروری', 'March' => 'مارچ',
    'April' => 'اپریل', 'May' => 'مئی', 'June' => 'جون',
    'July' => 'جولائی', 'August' => 'اگست', 'September' => 'ستمبر',
    'October' => 'اکتوبر', 'November' => 'نومبر', 'December' => 'دسمبر'
];

function format_salary_month_ur($payment_month) {
    global $months_ur;
    $payment_month = trim((string)$payment_month);
    if ($payment_month === '') return '';

    if (preg_match('/^(.*?)\s+(\d{4})$/u', $payment_month, $m)) {
        $month_part = trim($m[1]);
        $year_part = $m[2];

        if (preg_match('/^(.+?)\s+to\s+(.+)$/i', $month_part, $rm)) {
            $s_en = trim($rm[1]);
            $e_en = trim($rm[2]);
            $s_ur = $months_ur[$s_en] ?? $s_en;
            $e_ur = $months_ur[$e_en] ?? $e_en;
            return $s_ur . ' تا ' . $e_ur . ' ' . $year_part;
        }

        $m_ur = $months_ur[$month_part] ?? $month_part;
        return $m_ur . ' ' . $year_part;
    }
    return $payment_month;
}

// Handle Delete Request
if (isset($_GET['delete_month'])) {
    if (!has_permission('salaries_edit')) { 
        die("Access Denied to Delete."); 
    }
    $del_month = $_GET['delete_month'];
    $stmt_del = $pdo->prepare("DELETE FROM salary_payments WHERE payment_month = ?");
    $stmt_del->execute([$del_month]);
    echo "<script>alert('مہینہ " . addslashes($del_month) . " کا ریکارڈ کامیابی سے حذف ہو گیا۔'); window.location.href='salaries.php';</script>";
    exit;
}

// Filters & Search
$search = trim($_GET['search'] ?? '');
$filter_year = isset($_GET['year']) ? (int)$_GET['year'] : 0;
$limit = isset($_GET['limit']) ? max(5, min(100, (int)$_GET['limit'])) : 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

// Overall Statistics
$stats_stmt = $pdo->query("
    SELECT 
        COALESCE(SUM(amount), 0) as total_disbursed,
        COUNT(id) as total_slips_count,
        COUNT(DISTINCT payment_month) as total_distinct_months
    FROM salary_payments
");
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

$active_emp_count = (int)$pdo->query("SELECT COUNT(*) FROM salary_employees WHERE status='active'")->fetchColumn();

// Available Years
$years_stmt = $pdo->query("SELECT DISTINCT payment_year FROM salary_payments WHERE payment_year > 0 ORDER BY payment_year DESC");
$available_years = $years_stmt->fetchAll(PDO::FETCH_COLUMN);

// Build SQL
$where_clauses = [];
$where_params = [];

if ($filter_year > 0) {
    $where_clauses[] = "sp.payment_year = ?";
    $where_params[] = $filter_year;
}

if ($search !== '') {
    $where_clauses[] = "(sp.payment_month LIKE ? OR se.name LIKE ?)";
    $where_params[] = "%$search%";
    $where_params[] = "%$search%";
}

$where_sql = !empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "";

// Count for pagination
$count_query = "
    SELECT COUNT(DISTINCT sp.payment_month) 
    FROM salary_payments sp
    LEFT JOIN salary_employees se ON sp.employee_id = se.id
    $where_sql
";
$count_stmt = $pdo->prepare($count_query);
$count_stmt->execute($where_params);
$total_records = (int)$count_stmt->fetchColumn();

$total_pages = max(1, ceil($total_records / $limit));
if ($page > $total_pages) {
    $page = $total_pages;
}
$offset = ($page - 1) * $limit;

// Fetch Paginated Records
$records_query = "
    SELECT 
        sp.payment_month, 
        MAX(sp.payment_year) as payment_year,
        COUNT(sp.id) as total_slips, 
        SUM(sp.amount) as total_amount, 
        MAX(sp.created_at) as created_at,
        GROUP_CONCAT(DISTINCT CONCAT(se.name, ':', se.id) ORDER BY se.name ASC SEPARATOR ',') as employee_list
    FROM salary_payments sp
    LEFT JOIN salary_employees se ON sp.employee_id = se.id
    $where_sql
    GROUP BY sp.payment_month 
    ORDER BY MAX(sp.created_at) DESC, MAX(sp.id) DESC
    LIMIT $offset, $limit
";
$records_stmt = $pdo->prepare($records_query);
$records_stmt->execute($where_params);
$salary_months = $records_stmt->fetchAll(PDO::FETCH_ASSOC);

function build_pagination_url($target_page, $search, $filter_year, $limit) {
    $params = ['page' => $target_page];
    if ($search !== '') $params['search'] = $search;
    if ($filter_year > 0) $params['year'] = $filter_year;
    if ($limit != 10) $params['limit'] = $limit;
    return 'salaries.php?' . http_build_query($params);
}
?>

<div class="card p-3 shadow-sm" style="border-radius:10px; margin-bottom:25px; border:1px solid #e2e8f0;">
    <!-- Compact Top Bar: Title & Actions on Same Row -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-2 border-bottom">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="dashboard.php" class="btn btn-sm btn-outline-secondary tanzeem-back-btn">
                <i class="fas fa-arrow-right"></i> واپس (Back)
            </a>
            <div>
                <h4 class="m-0 fw-bold d-flex align-items-center gap-2 text-dark" style="font-size:20px;">
                    <i class="fas fa-money-check-alt text-primary"></i>
                    <span>تنخواہوں کا ریکارڈ</span>
                </h4>
                <small class="text-muted" style="font-size:12px;">ماہانہ و سہ ماہی واؤچرز اور ادائیگیوں کی فہرست</small>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if (has_permission('salaries_edit')): ?>
            <a href="generate_salary.php" class="btn btn-sm btn-success d-inline-flex align-items-center gap-1 shadow-sm" style="font-size:13px; padding:6px 14px;">
                <i class="fas fa-plus-circle"></i>
                <span>نئی تنخواہ جاری کریں</span>
            </a>
            <?php endif; ?>
            <a href="employees.php" class="btn btn-sm btn-outline-dark d-inline-flex align-items-center gap-1" style="font-size:13px; padding:6px 12px;">
                <i class="fas fa-users"></i>
                <span>ملازمین</span>
            </a>
            <a href="templates.php" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" style="font-size:13px; padding:6px 12px;">
                <i class="fas fa-file-invoice"></i>
                <span>ٹیمپلیٹس</span>
            </a>
        </div>
    </div>

    <!-- Compact Mini-Stats Strip (Sleek & Low Height) -->
    <div class="row g-2 mb-2 text-start">
        <div class="col-6 col-md-3">
            <div class="d-flex align-items-center p-2 rounded-2" style="background:#f0fdf4; border:1px solid #bbf7d0;">
                <div class="rounded-circle d-flex align-items-center justify-content-center me-2 ms-1" style="width:34px; height:34px; background:#dcfce7; color:#16a34a; font-size:15px; flex-shrink:0;">
                    <i class="fas fa-wallet"></i>
                </div>
                <div class="overflow-hidden">
                    <span class="text-muted d-block text-truncate" style="font-size:11px;">کل ادا شدہ رقم</span>
                    <strong style="font-size:15px; color:#15803d; font-family:'Segoe UI', Tahoma, sans-serif;">Rs. <?php echo number_format($stats['total_disbursed']); ?></strong>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="d-flex align-items-center p-2 rounded-2" style="background:#eff6ff; border:1px solid #bfdbfe;">
                <div class="rounded-circle d-flex align-items-center justify-content-center me-2 ms-1" style="width:34px; height:34px; background:#dbeafe; color:#2563eb; font-size:15px; flex-shrink:0;">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <div class="overflow-hidden">
                    <span class="text-muted d-block text-truncate" style="font-size:11px;">ماہانہ ادوار / سائیکلز</span>
                    <strong style="font-size:15px; color:#1d4ed8; font-family:'Segoe UI', Tahoma, sans-serif;"><?php echo number_format($stats['total_distinct_months']); ?> مہینے</strong>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="d-flex align-items-center p-2 rounded-2" style="background:#faf5ff; border:1px solid #e9d5ff;">
                <div class="rounded-circle d-flex align-items-center justify-content-center me-2 ms-1" style="width:34px; height:34px; background:#f3e8ff; color:#9333ea; font-size:15px; flex-shrink:0;">
                    <i class="fas fa-file-invoice"></i>
                </div>
                <div class="overflow-hidden">
                    <span class="text-muted d-block text-truncate" style="font-size:11px;">کل جاری شدہ رسیدیں</span>
                    <strong style="font-size:15px; color:#7e22ce; font-family:'Segoe UI', Tahoma, sans-serif;"><?php echo number_format($stats['total_slips_count']); ?> رسیدیں</strong>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="d-flex align-items-center p-2 rounded-2" style="background:#fffbeb; border:1px solid #fde68a;">
                <div class="rounded-circle d-flex align-items-center justify-content-center me-2 ms-1" style="width:34px; height:34px; background:#fef3c7; color:#d97706; font-size:15px; flex-shrink:0;">
                    <i class="fas fa-user-check"></i>
                </div>
                <div class="overflow-hidden">
                    <span class="text-muted d-block text-truncate" style="font-size:11px;">فعال ملازمین</span>
                    <strong style="font-size:15px; color:#b45309; font-family:'Segoe UI', Tahoma, sans-serif;"><?php echo number_format($active_emp_count); ?> افراد</strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Compact 1-Line Filter & Search Bar -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 mb-2 rounded-2" style="background:#f8fafc; border:1px solid #e2e8f0;">
        <form method="get" action="salaries.php" class="d-flex flex-wrap align-items-center gap-2 m-0 flex-grow-1">
            <div class="input-group input-group-sm" style="max-width:280px;">
                <span class="input-group-text bg-white" style="border-color:#cbd5e1;"><i class="fas fa-search text-muted fa-xs"></i></span>
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" class="form-control form-control-sm" placeholder="تلاش کریں..." style="font-size:12.5px;">
            </div>

            <select name="year" class="form-select form-select-sm" style="width:auto; font-size:12.5px;" onchange="this.form.submit()">
                <option value="0">تمام سال</option>
                <?php foreach ($available_years as $yr): ?>
                    <option value="<?php echo $yr; ?>" <?php echo ($filter_year === (int)$yr) ? 'selected' : ''; ?>>سال <?php echo $yr; ?></option>
                <?php endforeach; ?>
            </select>

            <select name="limit" class="form-select form-select-sm" style="width:auto; font-size:12.5px;" onchange="this.form.submit()">
                <option value="10" <?php echo ($limit == 10) ? 'selected' : ''; ?>>10 فی صفحہ</option>
                <option value="25" <?php echo ($limit == 25) ? 'selected' : ''; ?>>25 فی صفحہ</option>
                <option value="50" <?php echo ($limit == 50) ? 'selected' : ''; ?>>50 فی صفحہ</option>
            </select>

            <button type="submit" class="btn btn-sm btn-primary" style="font-size:12px; padding:4px 12px;">
                <i class="fas fa-filter fa-xs"></i> فلٹر
            </button>
            <?php if ($search !== '' || $filter_year > 0 || $limit != 10): ?>
                <a href="salaries.php" class="btn btn-sm btn-outline-secondary" style="font-size:12px; padding:4px 8px;" title="ری سیٹ">
                    <i class="fas fa-times"></i>
                </a>
            <?php endif; ?>
        </form>

        <div class="text-muted" style="font-size:12px;">
            کل ریکارڈز: <strong class="text-dark"><?php echo number_format($total_records); ?></strong>
        </div>
    </div>

    <!-- Crisp & Modern Table -->
    <div class="table-responsive" style="border:1px solid #e2e8f0; border-radius:8px;">
        <table class="table table-hover table-striped text-center align-middle mb-0" style="font-size:13.5px;" dir="rtl">
            <thead style="background:#0f172a; color:#ffffff;">
                <tr>
                    <th width="5%" style="padding:8px 6px;">#</th>
                    <th width="20%" style="padding:8px 10px; text-align:right;">مہینہ اور سال</th>
                    <th width="35%" style="padding:8px 10px; text-align:right;">ملازمین (Employees)</th>
                    <th width="10%" style="padding:8px 6px;">رسیدیں</th>
                    <th width="14%" style="padding:8px 8px;">کل رقم</th>
                    <th width="16%" style="padding:8px 6px;">ایکشن</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($salary_months) > 0): ?>
                    <?php 
                    $sr_no = $offset + 1;
                    foreach ($salary_months as $row): 
                        $formatted_date = !empty($row['created_at']) ? date('d M Y', strtotime($row['created_at'])) : '-';
                        $month_urdu_label = format_salary_month_ur($row['payment_month']);
                    ?>
                    <tr>
                        <td style="color:#64748b; font-weight:bold; font-size:12px;"><?php echo $sr_no++; ?></td>
                        <td style="text-align:right; padding:6px 10px;">
                            <div style="font-weight:bold; color:#0f172a; font-size:14px;">
                                <i class="fas fa-calendar-alt text-primary fa-xs me-1"></i>
                                <?php echo htmlspecialchars($month_urdu_label); ?>
                            </div>
                            <small class="text-muted" style="font-size:11px; display:block;">
                                اجراء: <span style="font-family:'Segoe UI', Tahoma, sans-serif;"><?php echo $formatted_date; ?></span>
                            </small>
                        </td>
                        <td style="text-align:right; padding:6px 10px;">
                            <?php 
                            if (!empty($row['employee_list'])) {
                                $emps = explode(',', $row['employee_list']);
                                echo '<div class="d-flex flex-wrap gap-1 align-items-center justify-content-start">';
                                foreach ($emps as $emp_item) {
                                    $parts = explode(':', $emp_item);
                                    if (count($parts) >= 2) {
                                        $emp_name = $parts[0];
                                        $emp_id = $parts[1];
                                        ?>
                                        <a href="print_salary_month.php?month=<?php echo urlencode($row['payment_month']); ?>&employee_id=<?php echo urlencode($emp_id); ?>" 
                                           onclick="return tanzeemPrintUrl(this.href, this, event);"
                                           class="badge text-decoration-none shadow-none" 
                                           style="background:#f1f5f9; color:#334155; border:1px solid #cbd5e1; padding:4px 8px; font-size:11.5px; font-weight:normal; border-radius:4px; display:inline-flex; align-items:center; gap:4px;"
                                           title="صرف <?php echo htmlspecialchars($emp_name); ?> کا واؤچر پرنٹ کریں (اسی صفحہ پر)">
                                            <i class="fas fa-user text-primary" style="font-size:9px;"></i>
                                            <span><?php echo htmlspecialchars($emp_name); ?></span>
                                            <i class="fas fa-print text-muted" style="font-size:9px;"></i>
                                        </a>
                                        <?php
                                    }
                                }
                                echo '</div>';
                            } else {
                                echo '<span class="text-muted" style="font-size:11px;">-</span>';
                            }
                            ?>
                        </td>
                        <td>
                            <span class="badge" style="background:#e0e7ff; color:#3730a3; font-size:11.5px; padding:4px 8px; border-radius:12px; font-weight:bold;">
                                <?php echo $row['total_slips']; ?> سلپس
                            </span>
                        </td>
                        <td>
                            <strong style="color:#15803d; font-size:14.5px; font-family:'Segoe UI', Tahoma, sans-serif;">
                                Rs. <?php echo number_format($row['total_amount']); ?>
                            </strong>
                        </td>
                        <td>
                            <div class="d-flex align-items-center justify-content-center gap-1">
                                <button type="button"
                                   onclick="tanzeemPrintUrl('print_salary_month.php?month=<?php echo urlencode($row['payment_month']); ?>', this, event)"
                                   class="btn btn-sm btn-warning d-inline-flex align-items-center gap-1" 
                                   style="font-size:11.5px; padding:3px 8px; font-weight:bold;"
                                   title="تمام رسیدیں ایک ساتھ پرنٹ کریں">
                                    <i class="fas fa-print"></i>
                                    <span>پرنٹ</span>
                                </button>
                                <a href="print_salary_month.php?month=<?php echo urlencode($row['payment_month']); ?>"
                                   class="btn btn-sm btn-outline-secondary"
                                   style="font-size:11.5px; padding:3px 7px;"
                                   title="دیکھیں (Preview)">
                                    <i class="fas fa-eye"></i>
                                </a>

                                <?php if (has_permission('salaries_edit')): ?>
                                <a href="edit_salary_month.php?month=<?php echo urlencode($row['payment_month']); ?>" 
                                   class="btn btn-sm btn-primary" 
                                   style="font-size:11.5px; padding:3px 7px;"
                                   title="ترمیم کریں">
                                    <i class="fas fa-edit"></i>
                                </a>

                                <a href="salaries.php?delete_month=<?php echo urlencode($row['payment_month']); ?>" 
                                   class="btn btn-sm btn-outline-danger" 
                                   style="font-size:11.5px; padding:3px 7px;"
                                   onclick="return confirm('کیا آپ واقعی اس مہینے کا مکمل ریکارڈ حذف کرنا چاہتے ہیں؟')"
                                   title="حذف کریں">
                                    <i class="fas fa-trash-alt"></i>
                                </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="p-4 text-center text-muted">
                            <i class="fas fa-folder-open fa-2x text-secondary mb-2 d-block"></i>
                            <div>کوئی ریکارڈ موجود نہیں ہے (No Records)</div>
                            <?php if (has_permission('salaries_edit')): ?>
                            <a href="generate_salary.php" class="btn btn-sm btn-primary mt-2">نئی تنخواہ جاری کریں</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Compact Pagination Footer -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top">
        <small class="text-muted" style="font-size:12px;">
            دکھائے جا رہے ہیں: <strong class="text-dark"><?php echo $total_records > 0 ? ($offset + 1) : 0; ?></strong> تا <strong class="text-dark"><?php echo min($total_records, $offset + count($salary_months)); ?></strong> (از <?php echo number_format($total_records); ?>)
        </small>

        <?php if ($total_pages > 1): ?>
        <nav aria-label="Pagination">
            <ul class="pagination pagination-sm m-0" style="direction:ltr;">
                <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo build_pagination_url($page - 1, $search, $filter_year, $limit); ?>" style="font-size:11px;">پچھلا</a>
                </li>

                <?php 
                $range = 2;
                $start_p = max(1, $page - $range);
                $end_p = min($total_pages, $page + $range);

                if ($start_p > 1): ?>
                    <li class="page-item"><a class="page-link" href="<?php echo build_pagination_url(1, $search, $filter_year, $limit); ?>" style="font-size:11px;">1</a></li>
                    <?php if ($start_p > 2): ?>
                        <li class="page-item disabled"><span class="page-link" style="font-size:11px;">...</span></li>
                    <?php endif; ?>
                <?php endif; ?>

                <?php for ($p = $start_p; $p <= $end_p; $p++): ?>
                    <li class="page-item <?php echo ($page === $p) ? 'active' : ''; ?>">
                        <a class="page-link" href="<?php echo build_pagination_url($p, $search, $filter_year, $limit); ?>" style="font-size:11px;">
                            <?php echo $p; ?>
                        </a>
                    </li>
                <?php endfor; ?>

                <?php if ($end_p < $total_pages): ?>
                    <?php if ($end_p < $total_pages - 1): ?>
                        <li class="page-item disabled"><span class="page-link" style="font-size:11px;">...</span></li>
                    <?php endif; ?>
                    <li class="page-item"><a class="page-link" href="<?php echo build_pagination_url($total_pages, $search, $filter_year, $limit); ?>" style="font-size:11px;"><?php echo $total_pages; ?></a></li>
                <?php endif; ?>

                <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo build_pagination_url($page + 1, $search, $filter_year, $limit); ?>" style="font-size:11px;">اگلا</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
    </div>
</div>

<?php include 'footer.php'; ?>
