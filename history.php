<?php
include 'config.php';
include_once 'auth_session.php';
require_once __DIR__ . '/access_helper.php';

if (!has_permission('ledger')) { 
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view the ledger history.</div>"); 
}

// AJAX Handler for history
if (isset($_POST['year'])) {
    $year = intval($_POST['year']);
    
    // Overall Yearly Totals for incomes and expenses
    $yi = $pdo->prepare("SELECT SUM(amount) as cash, SUM(dargah_fund) as dargah, SUM(qabristan_fund) as qabristan, SUM(masjid_fund) as masjid, SUM(urs_fund) as urs FROM incomes WHERE YEAR(income_date) = ?");
    $yi->execute([$year]);
    $tot_inc = $yi->fetch(PDO::FETCH_ASSOC);

    $ye = $pdo->prepare("SELECT SUM(amount) as cash, SUM(dargah_fund) as dargah, SUM(qabristan_fund) as qabristan, SUM(masjid_fund) as masjid, SUM(urs_fund) as urs FROM expenses WHERE YEAR(expense_date) = ?");
    $ye->execute([$year]);
    $tot_exp = $ye->fetch(PDO::FETCH_ASSOC);

    $net_cash = ($tot_inc['cash'] ?? 0) - ($tot_exp['cash'] ?? 0);
    $net_dargah = ($tot_inc['dargah'] ?? 0) - ($tot_exp['dargah'] ?? 0);
    $net_qabristan = ($tot_inc['qabristan'] ?? 0) - ($tot_exp['qabristan'] ?? 0);
    $net_masjid = ($tot_inc['masjid'] ?? 0) - ($tot_exp['masjid'] ?? 0);
    $net_urs = ($tot_inc['urs'] ?? 0) - ($tot_exp['urs'] ?? 0);
    $net_total = $net_cash + $net_dargah + $net_qabristan + $net_masjid + $net_urs;

    $months_ur = [
        1 => "جنوری", 2 => "فروری", 3 => "مارچ", 4 => "اپریل",
        5 => "مئی", 6 => "جون", 7 => "جولائی", 8 => "اگست",
        9 => "ستمبر", 10 => "اکتوبر", 11 => "نومبر", 12 => "دسمبر"
    ];

    $data = [];
    for ($m = 12; $m >= 1; $m--) {
        $m_padded = str_pad($m, 2, '0', STR_PAD_LEFT);
        $y = $year;
        
        // Income
        $si = $pdo->prepare("SELECT SUM(amount) as cash, SUM(dargah_fund) as dargah, SUM(qabristan_fund) as qabristan, SUM(masjid_fund) as masjid, SUM(urs_fund) as urs FROM incomes WHERE MONTH(income_date) = ? AND YEAR(income_date) = ?");
        $si->execute([$m, $y]);
        $inc = $si->fetch(PDO::FETCH_ASSOC);
        
        // Expense
        $se = $pdo->prepare("SELECT SUM(amount) as cash, SUM(dargah_fund) as dargah, SUM(qabristan_fund) as qabristan, SUM(masjid_fund) as masjid, SUM(urs_fund) as urs FROM expenses WHERE MONTH(expense_date) = ? AND YEAR(expense_date) = ?");
        $se->execute([$m, $y]);
        $exp = $se->fetch(PDO::FETCH_ASSOC);
        
        // Check count of actual non-carry-over entries + manual summary rows
        $chk_inc = $pdo->prepare("SELECT
            SUM(CASE WHEN COALESCE(category,'') NOT IN ('Carry Over','Manual Summary','Manual Fresh Summary') THEN 1 ELSE 0 END) as item_cnt,
            COUNT(*) as all_cnt
            FROM incomes WHERE MONTH(income_date) = ? AND YEAR(income_date) = ?");
        $chk_inc->execute([$m, $y]);
        $inc_counts = $chk_inc->fetch(PDO::FETCH_ASSOC);
        $inc_cnt = (int)($inc_counts['all_cnt'] ?? 0);
        $inc_item_cnt = (int)($inc_counts['item_cnt'] ?? 0);

        $chk_exp = $pdo->prepare("SELECT
            SUM(CASE WHEN COALESCE(category,'') NOT IN ('Carry Over','Manual Summary','Manual Fresh Summary') THEN 1 ELSE 0 END) as item_cnt,
            COUNT(*) as all_cnt
            FROM expenses WHERE MONTH(expense_date) = ? AND YEAR(expense_date) = ?");
        $chk_exp->execute([$m, $y]);
        $exp_counts = $chk_exp->fetch(PDO::FETCH_ASSOC);
        $exp_cnt = (int)($exp_counts['all_cnt'] ?? 0);
        $exp_item_cnt = (int)($exp_counts['item_cnt'] ?? 0);

        $has_records = ($inc_cnt > 0 || $exp_cnt > 0);
        $entry_info = '';
        if ($inc_item_cnt > 0 || $exp_item_cnt > 0) {
            $entry_info = $inc_item_cnt . ' آمدن / ' . $exp_item_cnt . ' خرچہ';
        } elseif ($has_records) {
            $entry_info = 'خلاصہ ریکارڈ (Summary)';
        }
        
        $m_cash = ($inc['cash'] ?? 0) - ($exp['cash'] ?? 0);
        $m_dargah = ($inc['dargah'] ?? 0) - ($exp['dargah'] ?? 0);
        $m_qabristan = ($inc['qabristan'] ?? 0) - ($exp['qabristan'] ?? 0);
        $m_masjid = ($inc['masjid'] ?? 0) - ($exp['masjid'] ?? 0);
        $m_urs = ($inc['urs'] ?? 0) - ($exp['urs'] ?? 0);
        $m_total = $m_cash + $m_dargah + $m_qabristan + $m_masjid + $m_urs;
        
        $m_name_ur = $months_ur[$m] ?? "Month $m";
        
        $data[] = [
            'm_label' => $m_name_ur . " " . $y,
            'month_name' => $m_name_ur,
            'cash' => number_format($m_cash),
            'cash_cls' => $m_cash >= 0 ? 'text-success' : 'text-danger',
            'dargah' => number_format($m_dargah),
            'dargah_cls' => $m_dargah >= 0 ? 'text-primary' : 'text-danger',
            'qabristan' => number_format($m_qabristan),
            'qabristan_cls' => $m_qabristan >= 0 ? 'text-dark' : 'text-danger',
            'masjid' => number_format($m_masjid),
            'masjid_cls' => $m_masjid >= 0 ? 'text-info' : 'text-danger',
            'urs' => number_format($m_urs),
            'urs_cls' => $m_urs >= 0 ? 'text-warning' : 'text-danger',
            'total' => number_format($m_total),
            'total_cls' => $m_total >= 0 ? 'text-success' : 'text-danger',
            'm' => $m_padded,
            'y' => $y,
            'raw_m' => $m,
            'has_records' => $has_records,
            'entry_info' => $entry_info
        ];
    }
    
    header('Content-Type: application/json');
    echo json_encode([
        'status' => 'success',
        'summary' => [
            'cash' => number_format($net_cash),
            'dargah' => number_format($net_dargah),
            'qabristan' => number_format($net_qabristan),
            'masjid' => number_format($net_masjid),
            'urs' => number_format($net_urs),
            'total' => number_format($net_total)
        ],
        'data' => $data
    ]);
    exit;
}

// Handle Delete Month
if (isset($_GET['delete_month']) && isset($_GET['delete_year'])) {
    if(!has_permission('ledger_edit')) { die("Access Denied to Delete Ledger."); }
    $m = intval($_GET['delete_month']);
    $y = intval($_GET['delete_year']);
    $pdo->prepare("DELETE FROM incomes WHERE MONTH(income_date) = ? AND YEAR(income_date) = ?")->execute([$m, $y]);
    $pdo->prepare("DELETE FROM expenses WHERE MONTH(expense_date) = ? AND YEAR(expense_date) = ?")->execute([$m, $y]);
    tanzeem_cascade_carry_over($pdo, 12, max($y, (int)date('Y')), true, false);
    header("Location: history.php?msg=deleted");
    exit;
}

include 'header.php';
?>

<style>
/* Clean, Compact, Professional Window-Fit Layout matching collections.php */
.history-wrapper {
    width: 100%;
    margin: 0 auto;
}

/* Compact Header Card */
.header-action-card {
    padding: 12px 18px !important;
    margin-bottom: 15px !important;
    border-radius: 8px !important;
}

.header-action-card .btn {
    padding: 5px 12px !important;
    font-size: 0.88rem !important;
    border-radius: 5px !important;
}

/* Compact Summary KPI Cards */
.kpi-card {
    padding: 10px 14px !important;
    border-radius: 8px !important;
    margin-bottom: 0 !important;
}

.kpi-title {
    font-size: 0.92rem;
    font-weight: 600;
}

.kpi-amount {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    font-variant-numeric: tabular-nums;
    font-weight: 700;
    font-size: 1.30rem;
    line-height: 1.2;
    margin-top: 4px;
    margin-bottom: 2px;
}

.kpi-subtitle {
    font-size: 0.76rem;
    opacity: 0.8;
}

/* Professional Table */
.table-ledger {
    width: 100% !important;
    margin-bottom: 0;
    border-collapse: separate;
    border-spacing: 0;
    border: 2px solid #cbd5e1;
    border-radius: 6px;
    overflow: hidden;
}

.table-ledger thead th {
    background-color: #1e293b;
    color: #ffffff;
    font-size: 1.00rem;
    font-weight: 700;
    padding: 9px 5px;
    border: 1px solid #334155;
    vertical-align: middle;
    text-align: center;
}

.table-ledger tbody td {
    padding: 8px 5px;
    font-size: 1.05rem;
    border-bottom: 1px solid #e2e8f0;
    border-left: 1px solid #f1f5f9;
    vertical-align: middle;
    text-align: center;
}

.table-ledger tbody tr:nth-child(even) {
    background-color: #f8fafc;
}

.table-ledger tbody tr:hover {
    background-color: #f1f5f9;
}

.table-ledger tfoot td {
    background-color: #0f172a;
    color: #ffffff;
    font-weight: bold;
    padding: 10px 5px;
    border: 1px solid #1e293b;
    vertical-align: middle;
    font-size: 1.10rem;
}

.num-cell {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    font-variant-numeric: tabular-nums;
    font-weight: 600;
    font-size: 1.05rem;
}

.action-btns {
    display: inline-flex;
    gap: 4px;
    justify-content: center;
}

.action-btns .btn {
    padding: 4px 8px;
    font-size: 0.82rem;
    line-height: 1;
    border-radius: 4px;
}
</style>

<div class="history-wrapper">
    <?php if(isset($_GET['msg']) && $_GET['msg'] == 'deleted'): ?>
        <div class="alert alert-success alert-dismissible fade show mb-3 py-2 px-3 fs-6" role="alert">
            <strong>کامیابی!</strong> مہینے کا ریکارڈ حذف کر دیا گیا (Record Deleted).
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" style="padding: 0.75rem;"></button>
        </div>
    <?php endif; ?>

    <!-- Compact Top Action Header -->
    <div class="card header-action-card border-0 shadow-sm" dir="rtl">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <a href="dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-right me-1"></i> ڈیش بورڈ</a>
                <div class="d-inline-flex align-items-center gap-2">
                    <h4 class="mb-0 fw-bold text-dark"><i class="fas fa-history text-primary me-1"></i> ماہانہ کھاتہ ریکارڈز</h4>
                    <span class="text-muted small" style="font-family: Arial, sans-serif;">(Monthly Ledger History)</span>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if(has_permission('ledger_edit')): ?>
                <a href="monthly_sheet.php" id="newLedgerLink" class="btn btn-success fw-bold"><i class="fas fa-plus-circle me-1"></i> نیا کھاتہ اندراج</a>
                <?php endif; ?>
                <a href="year_report.php" class="btn btn-primary"><i class="fas fa-file-invoice me-1"></i> سالانہ رپورٹ</a>
                <a href="multi_year_report.php" class="btn btn-outline-dark"><i class="fas fa-layer-group me-1"></i> کثیر سالانہ رپورٹ</a>
            </div>
        </div>
    </div>

    <!-- Compact Summary KPI Cards (RTL Layout) -->
    <div class="row g-2 mb-3" dir="rtl">
        <div class="col-lg-3 col-sm-6">
            <div class="card kpi-card border-0 shadow-sm text-white h-100" style="background: linear-gradient(135deg, #059669 0%, #10b981 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">خالص کیش بیلنس</span>
                    <i class="fas fa-money-bill-wave opacity-75"></i>
                </div>
                <div class="kpi-amount" id="stat_cash">Rs 0</div>
                <small class="kpi-subtitle" id="stat_year_label_1">سالانہ کیش میزان</small>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="card kpi-card border-0 shadow-sm text-white h-100" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">درگاہ فنڈ</span>
                    <i class="fas fa-mosque opacity-75"></i>
                </div>
                <div class="kpi-amount" id="stat_dargah">Rs 0</div>
                <small class="kpi-subtitle" id="stat_year_label_2">سالانہ درگاہ فنڈ</small>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="card kpi-card border-0 shadow-sm text-white h-100" style="background: linear-gradient(135deg, #d97706 0%, #f59e0b 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">قبرستان فنڈ</span>
                    <i class="fas fa-monument opacity-75"></i>
                </div>
                <div class="kpi-amount" id="stat_qabristan">Rs 0</div>
                <small class="kpi-subtitle" id="stat_year_label_3">سالانہ قبرستان فنڈ</small>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="card border-0 shadow-sm text-white h-100 kpi-card" style="background: linear-gradient(135deg, #0f172a 0%, #334155 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">کل خالص سالانہ بچت</span>
                    <i class="fas fa-coins text-warning opacity-75"></i>
                </div>
                <div class="kpi-amount text-warning" id="stat_total">Rs 0</div>
                <small class="kpi-subtitle" id="stat_year_label_4">کل مجموعی میزان</small>
            </div>
        </div>
    </div>

    <!-- Main Table Card -->
    <div class="card p-3 mb-4 shadow-sm border-0" dir="rtl">
        <!-- Toolbar: Year Selection & Live Table Search -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 bg-light p-2 rounded border">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <label class="fw-bold text-dark small text-nowrap"><i class="fas fa-calendar-alt text-primary me-1"></i> سال منتخب کریں:</label>
                <?php
                $hist_default_year = (int)date('Y');
                try {
                    $latest_y = $pdo->query("SELECT MAX(y) FROM (
                        SELECT YEAR(income_date) as y FROM incomes WHERE COALESCE(category,'') != 'Carry Over'
                        UNION
                        SELECT YEAR(expense_date) as y FROM expenses
                    ) yrs WHERE y >= 2024")->fetchColumn();
                    if ($latest_y) $hist_default_year = (int)$latest_y;
                } catch (Exception $e) {}
                ?>
                <select class="form-select form-select-sm fw-bold w-auto" id="yearSelect" onchange="loadHistory(this.value)" style="min-width: 100px;">
                    <?php 
                    foreach(tanzeem_get_available_years($pdo) as $y): ?>
                        <option value="<?php echo $y; ?>" <?php echo $y == $hist_default_year ? 'selected' : ''; ?>>
                            <?php echo $y; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="btn-group btn-group-sm" role="group">
                    <?php foreach([2024, 2025, 2026, 2027] as $qy): ?>
                    <button type="button" class="btn <?php echo $qy == $hist_default_year ? 'btn-primary' : 'btn-outline-primary'; ?> hist-quick-yr" data-yr="<?php echo $qy; ?>" onclick="loadHistory(<?php echo $qy; ?>)"><?php echo $qy; ?></button>
                    <?php endforeach; ?>
                </div>
                <span class="badge bg-secondary small px-2 py-1">ریکارڈز: <span id="recordCountBadge">12</span></span>
            </div>

            <div class="d-flex align-items-center">
                <div class="input-group input-group-sm" style="width: 220px;">
                    <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                    <input type="text" id="tableSearch" class="form-control" placeholder="تلاش کریں..." onkeyup="filterTable()">
                </div>
            </div>
        </div>

        <!-- Loading Spinner -->
        <div id="loader" class="text-center py-4" style="display:none;">
            <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
            <span class="ms-2 small text-muted fw-bold">لوڈ ہو رہا ہے...</span>
        </div>

        <!-- Table: 100% Width Fit, Normal-Large Fonts, Perfect Layout -->
        <div class="table-responsive">
        <table class="table table-ledger" id="histTable">
            <thead>
                <tr>
                    <th style="width: 5%;">شمار</th>
                    <th style="width: 14%;">مہینہ اور سال</th>
                    <th style="width: 13%;">کیش (Cash)</th>
                    <th style="width: 13%;">درگاہ فنڈ</th>
                    <th style="width: 13%;">قبرستان فنڈ</th>
                    <th style="width: 12%;">مسجد فنڈ</th>
                    <th style="width: 10%;">عرس فنڈ</th>
                    <th style="width: 12%; background-color:#334155; color:#fde047;">کل خالص بچت</th>
                    <th style="width: 8%;">ایکشن</th>
                </tr>
            </thead>
            <tbody id="tableBody">
                <!-- Dynamically Rendered -->
            </tbody>
            <tfoot id="tableFoot">
                <tr>
                    <td colspan="2" class="text-end pe-3 small">
                        <i class="fas fa-calculator text-warning me-1"></i> کل سالانہ میزان:
                    </td>
                    <td class="num-cell text-center text-success" id="foot_cash">0</td>
                    <td class="num-cell text-center text-primary" id="foot_dargah">0</td>
                    <td class="num-cell text-center text-warning" id="foot_qabristan">0</td>
                    <td class="num-cell text-center text-info" id="foot_masjid">0</td>
                    <td class="num-cell text-center text-secondary" id="foot_urs">0</td>
                    <td class="num-cell text-center text-warning fs-6" id="foot_total">0</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
        </div>
    </div>
</div>

<script>
let currentSelectedYear = '<?php echo $hist_default_year; ?>';
let rawHistoryData = [];

document.addEventListener('DOMContentLoaded', function() {
    const defaultYear = currentSelectedYear || 2026;
    const yearSelect = document.getElementById('yearSelect');
    if(yearSelect) {
        let optionExists = Array.from(yearSelect.options).some(opt => opt.value == defaultYear);
        if (optionExists) {
            yearSelect.value = defaultYear;
            loadHistory(defaultYear);
        } else {
            yearSelect.value = 2024;
            loadHistory(2024);
        }
    }
});

function loadHistory(year) {
    currentSelectedYear = year;
    document.querySelectorAll('.hist-quick-yr').forEach(function (b) {
        if (b.dataset.yr == String(year)) {
            b.classList.remove('btn-outline-primary');
            b.classList.add('btn-primary');
        } else {
            b.classList.remove('btn-primary');
            b.classList.add('btn-outline-primary');
        }
    });
    const yearSelect = document.getElementById('yearSelect');
    if (yearSelect && yearSelect.value != year) {
        yearSelect.value = year;
    }
    
    const newLedgerLink = document.getElementById('newLedgerLink');
    if (newLedgerLink) {
        newLedgerLink.href = `monthly_sheet.php?year=${year}`;
    }
    
    for(let i=1; i<=4; i++) {
        const lbl = document.getElementById('stat_year_label_' + i);
        if(lbl) lbl.innerText = 'سال ' + year;
    }

    const tbody = document.getElementById('tableBody');
    const loader = document.getElementById('loader');
    const tableSearch = document.getElementById('tableSearch');
    if (tableSearch) tableSearch.value = '';
    
    tbody.innerHTML = '';
    loader.style.display = 'block';
    
    const formData = new FormData();
    formData.append('year', year);
    
    fetch('history.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(resp => {
        loader.style.display = 'none';
        
        if (resp.status === 'success') {
            rawHistoryData = resp.data || [];
            document.getElementById('recordCountBadge').innerText = rawHistoryData.length;

            // Update Summary Cards
            if (resp.summary) {
                document.getElementById('stat_cash').innerText = 'Rs ' + resp.summary.cash;
                document.getElementById('stat_dargah').innerText = 'Rs ' + resp.summary.dargah;
                document.getElementById('stat_qabristan').innerText = 'Rs ' + resp.summary.qabristan;
                document.getElementById('stat_total').innerText = 'Rs ' + resp.summary.total;

                // Update Table Foot
                document.getElementById('foot_cash').innerText = resp.summary.cash;
                document.getElementById('foot_dargah').innerText = resp.summary.dargah;
                document.getElementById('foot_qabristan').innerText = resp.summary.qabristan;
                document.getElementById('foot_masjid').innerText = resp.summary.masjid;
                document.getElementById('foot_urs').innerText = resp.summary.urs;
                document.getElementById('foot_total').innerText = resp.summary.total;
            }

            renderTableRows(rawHistoryData);
        }
    })
    .catch(error => {
        console.error(error);
        loader.style.display = 'none';
        tbody.innerHTML = '<tr><td colspan="9" class="text-danger py-3">ڈیٹا لوڈ کرنے میں خرابی پیش آئی</td></tr>';
    });
}

function renderTableRows(data) {
    const tbody = document.getElementById('tableBody');
    tbody.innerHTML = '';
    
    if (!data || data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="9" class="text-muted py-4 small">اس سال کا کوئی ریکارڈ موجود نہیں</td></tr>';
        return;
    }

    const isEdit = <?php echo has_permission('ledger_edit') ? 'true' : 'false'; ?>;

    data.forEach((row, index) => {
        const tr = document.createElement('tr');
        
        let deleteBtn = '';
        if (isEdit && row.has_records) {
            deleteBtn = `<a href="history.php?delete_month=${row.raw_m}&delete_year=${row.y}" class="btn btn-outline-danger" title="حذف" onclick="return confirm('کیا آپ واقعی اس مکمل مہینے کا ریکارڈ حذف کرنا چاہتے ہیں؟')"><i class="fas fa-trash"></i></a>`;
        }
        
        const btnTitle = isEdit ? (row.has_records ? 'ترمیم کھاتہ' : 'نیا اندراج') : 'کھاتہ دیکھیں';
        const btnIcon = isEdit ? (row.has_records ? 'fa-edit' : 'fa-plus') : 'fa-eye';
        
        tr.innerHTML = `
            <td class="text-muted fw-bold">${index + 1}</td>
            <td class="fw-bold text-dark">${row.m_label}${row.entry_info ? `<div class="small text-muted fw-normal" style="font-size:0.75rem;">${row.entry_info}</div>` : ''}</td>
            <td class="num-cell ${row.cash_cls}">${row.cash}</td>
            <td class="num-cell ${row.dargah_cls}">${row.dargah}</td>
            <td class="num-cell ${row.qabristan_cls}">${row.qabristan}</td>
            <td class="num-cell ${row.masjid_cls}">${row.masjid}</td>
            <td class="num-cell ${row.urs_cls}">${row.urs}</td>
            <td class="num-cell fw-bold text-dark bg-warning bg-opacity-10">${row.total}</td>
            <td>
                <div class="action-btns">
                    <a href="monthly_sheet.php?month=${row.m}&year=${row.y}" class="btn btn-outline-primary" title="${btnTitle}"><i class="fas ${btnIcon}"></i></a>
                    <button type="button" onclick="tanzeemPrintUrl('monthly_sheet.php?month=${row.m}&year=${row.y}&print=1', this, event)" class="btn btn-outline-info" title="پرنٹ"><i class="fas fa-print"></i></button>
                    ${deleteBtn}
                </div>
            </td>
        `;
        tbody.appendChild(tr);
    });
}

function filterTable() {
    const q = (document.getElementById('tableSearch').value || '').trim().toLowerCase();
    if (!q) {
        renderTableRows(rawHistoryData);
        return;
    }
    
    const filtered = rawHistoryData.filter(row => {
        return (row.m_label && row.m_label.toLowerCase().includes(q)) ||
               (row.month_name && row.month_name.toLowerCase().includes(q)) ||
               (row.cash && row.cash.toLowerCase().includes(q)) ||
               (row.dargah && row.dargah.toLowerCase().includes(q)) ||
               (row.qabristan && row.qabristan.toLowerCase().includes(q)) ||
               (row.total && row.total.toLowerCase().includes(q));
    });
    
    renderTableRows(filtered);
}
</script>

<?php include 'footer.php'; ?>
