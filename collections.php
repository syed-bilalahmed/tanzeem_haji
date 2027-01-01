<?php
include __DIR__ . '/config.php';
include_once __DIR__ . '/auth_session.php';
require_once __DIR__ . '/access_helper.php';
require_once __DIR__ . '/finance_helper.php';

if (!has_permission('collections')) { 
    die("<div style='text-align:center; margin-top:50px; font-size:20px; font-family:Arial;'>Access Denied. You do not have permission to view collections.</div>"); 
}

// AJAX Handler for fetching collection records and summary
if (isset($_POST['year'])) {
    $year = (int)$_POST['year'];
    
    // Use date range instead of YEAR() to keep the collection_date index sargable
    $date_from = "$year-01-01";
    $date_to   = ($year + 1) . "-01-01";
    $stmt = $pdo->prepare("SELECT * FROM collections WHERE collection_date >= ? AND collection_date < ? ORDER BY collection_date DESC, id DESC");
    $stmt->execute([$date_from, $date_to]);
    $cols = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $months_ur = [
        1 => "جنوری", 2 => "فروری", 3 => "مارچ", 4 => "اپریل",
        5 => "مئی", 6 => "جون", 7 => "جولائی", 8 => "اگست",
        9 => "ستمبر", 10 => "اکتوبر", 11 => "نومبر", 12 => "دسمبر"
    ];

    $data = [];
    $total_count = count($cols);
    
    foreach($cols as $index => $col) {
        $calc_darbar = (($col['darbar_5000'] ?? 0)*5000) + (($col['darbar_1000'] ?? 0)*1000) + (($col['darbar_500'] ?? 0)*500) + (($col['darbar_100'] ?? 0)*100) + (($col['darbar_500'] ?? 0)*50) + (($col['darbar_20'] ?? 0)*20) + (($col['darbar_10'] ?? 0)*10);
        $calc_indoor = (($col['andron_5000'] ?? 0)*5000) + (($col['andron_1000'] ?? 0)*1000) + (($col['andron_500'] ?? 0)*500) + (($col['andron_100'] ?? 0)*100) + (($col['andron_50'] ?? 0)*50) + (($col['andron_20'] ?? 0)*20) + (($col['andron_10'] ?? 0)*10);
        $calc_outdoor = (($col['beron_5000'] ?? 0)*5000) + (($col['beron_1000'] ?? 0)*1000) + (($col['beron_500'] ?? 0)*500) + (($col['beron_100'] ?? 0)*100) + (($col['beron_50'] ?? 0)*50) + (($col['beron_20'] ?? 0)*20) + (($col['beron_10'] ?? 0)*10);

        $darbar_val = ($calc_darbar > 0 && $calc_darbar >= ($col['darbar_total'] ?? 0)) ? $calc_darbar : ($col['darbar_total'] ?? 0);
        $indoor_val = ($calc_indoor > 0 && $calc_indoor >= ($col['andron_total'] ?? 0)) ? $calc_indoor : ($col['andron_total'] ?? 0);
        $outdoor_val = ($calc_outdoor > 0 && $calc_outdoor >= ($col['beron_total'] ?? 0)) ? $calc_outdoor : ($col['beron_total'] ?? 0);

        $grand_total = $darbar_val + $indoor_val + $outdoor_val;
        
        $m_num = intval(date('n', strtotime($col['collection_date'])));
        $m_name = $months_ur[$m_num] ?? "Month $m_num";
        
        $data[] = [
            'sr_no' => $total_count - $index,
            'month_num' => $m_num,
            'month_name' => $m_name,
            'date_raw' => $col['collection_date'],
            'date' => date('d-m-Y', strtotime($col['collection_date'])),
            'darbar' => number_format($darbar_val),
            'indoor' => number_format($indoor_val),
            'outdoor' => number_format($outdoor_val),
            'amount' => number_format($grand_total),
            'raw_darbar' => $darbar_val,
            'raw_indoor' => $indoor_val,
            'raw_outdoor' => $outdoor_val,
            'raw_amount' => $grand_total,
            'id' => $col['id'],
            'can_edit' => has_permission('collections_edit')
        ];
    }
    
    // Overall Yearly Summary
    $summary = tanzeem_collection_summary($pdo, "YEAR(collection_date) = ?", [$year]);

    // Monthly breakdown for modal popup
    $monthly_breakdown = [];
    for ($m = 1; $m <= 12; $m++) {
        $m_sum = tanzeem_collection_summary($pdo, "MONTH(collection_date) = ? AND YEAR(collection_date) = ?", [$m, $year]);
        if ($m_sum['total'] > 0) {
            $monthly_breakdown[] = [
                'month_num' => $m,
                'month_name' => $months_ur[$m] ?? "Month $m",
                'darbar' => number_format($m_sum['darbar']),
                'indoor' => number_format($m_sum['indoor']),
                'outdoor' => number_format($m_sum['outdoor']),
                'total' => number_format($m_sum['total'])
            ];
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode([
        'status' => 'success',
        'record_count' => count($data),
        'summary' => [
            'darbar' => number_format($summary['darbar']),
            'indoor' => number_format($summary['indoor']),
            'outdoor' => number_format($summary['outdoor']),
            'total' => number_format($summary['total'])
        ],
        'monthly_breakdown' => $monthly_breakdown,
        'data' => $data
    ]);
    exit;
}

// Handle Delete
if (isset($_GET['delete'])) {
    if(!has_permission('collections_edit')) { die("Access Denied to Delete."); }
    $id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM collections WHERE id = ?");
    $stmt->execute([$id]);
    header("Location: collections.php?msg=deleted");
    exit;
}

include 'header.php';
?>

<style>
/* Clean, Compact, Professional Window-Fit Layout */
.collections-wrapper {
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
    font-size: 1.02rem;
    font-weight: 700;
    padding: 10px 6px;
    border: 1px solid #334155;
    vertical-align: middle;
    text-align: center;
}

.table-ledger tbody td {
    padding: 8px 6px;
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
    padding: 10px 6px;
    border: 1px solid #1e293b;
    vertical-align: middle;
    font-size: 1.10rem;
}

.num-cell {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    font-variant-numeric: tabular-nums;
    font-weight: 600;
    font-size: 1.08rem;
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

<div class="collections-wrapper">
    <?php if(isset($_GET['msg'])): ?>
        <div class="alert alert-success alert-dismissible fade show mb-3 py-2 px-3 fs-6" role="alert">
            <?php 
            if($_GET['msg'] == 'saved') echo "<strong>کامیابی!</strong> نیا ریکارڈ محفوظ ہو گیا (New Record Saved).";
            if($_GET['msg'] == 'added') echo "<strong>کامیابی!</strong> نیا ریکارڈ شامل کر لیا گیا (New Record Added).";
            if($_GET['msg'] == 'updated') echo "<strong>کامیابی!</strong> ریکارڈ اپ ڈیٹ ہو گیا (Record Updated).";
            if($_GET['msg'] == 'deleted') echo "<strong>کامیابی!</strong> ریکارڈ حذف کر دیا گیا (Record Deleted).";
            ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" style="padding: 0.75rem;"></button>
        </div>
    <?php endif; ?>

    <!-- Compact Top Action Header -->
    <div class="card header-action-card border-0 shadow-sm" dir="rtl">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <a href="dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-right me-1"></i> ڈیش بورڈ</a>
                <div class="d-inline-flex align-items-center gap-2">
                    <h4 class="mb-0 fw-bold text-dark"><i class="fas fa-hand-holding-heart text-success me-1"></i> چندہ ریکارڈز</h4>
                    <span class="text-muted small" style="font-family: Arial, sans-serif;">(Collections)</span>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if(has_permission('collections_edit')): ?>
                <a href="add_collection.php" class="btn btn-success fw-bold"><i class="fas fa-plus-circle me-1"></i> نیا چندہ اینٹری</a>
                <?php endif; ?>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#summaryModal"><i class="fas fa-chart-pie me-1"></i> سالانہ خلاصہ</button>
                <a href="print_collection_manual.php" class="btn btn-info text-white"><i class="fas fa-file-invoice me-1"></i> مینوئل رسید</a>
                <button type="button" onclick="printAllCollections(this, event)" class="btn btn-warning"><i class="fas fa-print me-1"></i> تمام پرنٹ کریں</button>
                <a href="print_collections_yearly_summary.php" class="btn btn-outline-dark"><i class="fas fa-layer-group me-1"></i> تمام سالوں کا خلاصہ</a>
            </div>
        </div>
    </div>

    <!-- Compact Summary KPI Cards (RTL Layout) -->
    <div class="row g-2 mb-3" dir="rtl">
        <div class="col-lg-3 col-sm-6">
            <div class="card kpi-card border-0 shadow-sm text-white h-100" style="background: linear-gradient(135deg, #059669 0%, #10b981 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">دربار معہ صندوق</span>
                    <i class="fas fa-box-open opacity-75"></i>
                </div>
                <div class="kpi-amount" id="stat_darbar">Rs 0</div>
                <small class="kpi-subtitle" id="stat_year_label_1">سالانہ فنڈ</small>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="card kpi-card border-0 shadow-sm text-white h-100" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">مسجد اندرون</span>
                    <i class="fas fa-mosque opacity-75"></i>
                </div>
                <div class="kpi-amount" id="stat_indoor">Rs 0</div>
                <small class="kpi-subtitle" id="stat_year_label_2">سالانہ فنڈ</small>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="card kpi-card border-0 shadow-sm text-white h-100" style="background: linear-gradient(135deg, #d97706 0%, #f59e0b 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">مسجد بیرون</span>
                    <i class="fas fa-archway opacity-75"></i>
                </div>
                <div class="kpi-amount" id="stat_outdoor">Rs 0</div>
                <small class="kpi-subtitle" id="stat_year_label_3">سالانہ فنڈ</small>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="card kpi-card border-0 shadow-sm text-white h-100" style="background: linear-gradient(135deg, #0f172a 0%, #334155 100%);">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="kpi-title">کل سالانہ چندہ</span>
                    <i class="fas fa-coins text-warning opacity-75"></i>
                </div>
                <div class="kpi-amount text-warning" id="stat_total">Rs 0</div>
                <small class="kpi-subtitle" id="stat_year_label_4">کل میزان</small>
            </div>
        </div>
    </div>

    <!-- Main Table Card -->
    <div class="card p-3 mb-4 shadow-sm border-0" dir="rtl">
        <!-- Toolbar: Year Selection & Live Table Search -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 bg-light p-2 rounded border">
            <div class="d-flex align-items-center gap-2">
                <label class="fw-bold text-dark small text-nowrap"><i class="fas fa-calendar-alt text-primary me-1"></i> سال منتخب کریں:</label>
                <select class="form-select form-select-sm fw-bold w-auto" id="yearSelect" onchange="loadYear(this.value)" style="min-width: 100px;">
                    <?php 
                    $current_year = date('Y');
                    foreach(tanzeem_get_available_years($pdo) as $y): ?>
                        <option value="<?php echo $y; ?>" <?php echo $y == $current_year ? 'selected' : ''; ?>>
                            <?php echo $y; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="badge bg-secondary small px-2 py-1">ریکارڈز: <span id="recordCountBadge">0</span></span>
            </div>

            <div class="d-flex align-items-center flex-grow-1 flex-sm-grow-0">
                <div class="input-group input-group-sm" style="width: 100%; max-width: 240px;">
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
        <table class="table table-ledger" id="colTable">
            <thead>
                <tr>
                    <th style="width: 5%;">شمار</th>
                    <th style="width: 13%;">مہینہ</th>
                    <th style="width: 13%;">تاریخ</th>
                    <th style="width: 16%;">دربار معہ صندوق</th>
                    <th style="width: 15%;">مسجد اندرون</th>
                    <th style="width: 15%;">مسجد بیرون</th>
                    <th style="width: 15%; background-color:#334155; color:#fde047;">کل رقم</th>
                    <th style="width: 8%;">ایکشن</th>
                </tr>
            </thead>
            <tbody id="tableBody">
                <!-- Dynamically Rendered -->
            </tbody>
            <tfoot id="tableFoot">
                <tr>
                    <td colspan="3" class="text-end pe-3 small">
                        <i class="fas fa-calculator text-warning me-1"></i> کل سالانہ میزان:
                    </td>
                    <td class="num-cell text-center text-success" id="foot_darbar">0</td>
                    <td class="num-cell text-center text-info" id="foot_indoor">0</td>
                    <td class="num-cell text-center text-warning" id="foot_outdoor">0</td>
                    <td class="num-cell text-center text-warning fs-6" id="foot_total">0</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
        </div>
    </div>
</div>

<!-- Summary Modal Popup -->
<div class="modal fade" id="summaryModal" tabindex="-1" aria-labelledby="summaryModalLabel" aria-hidden="true" dir="rtl">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white py-3">
                <h5 class="modal-title fw-bold" id="summaryModalLabel">
                    <i class="fas fa-chart-pie text-warning me-2"></i>سالانہ خلاصہ برائے سال (<span id="modalSelectedYear"><?php echo $current_year; ?></span>)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 p-md-4">
                <div class="table-responsive mb-4">
                <table class="table table-bordered text-center align-middle mb-0">
                    <thead class="table-light fs-6 fw-bold">
                        <tr>
                            <th class="py-2">دربار معہ صندوق</th>
                            <th class="py-2">مسجد اندرون</th>
                            <th class="py-2">مسجد بیرون</th>
                            <th class="py-2 table-dark text-white">کل میزان (Total)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="fw-bold num-cell fs-5">
                            <td class="text-success py-3" id="m_darbar">Rs 0</td>
                            <td class="text-primary py-3" id="m_indoor">Rs 0</td>
                            <td class="text-warning py-3" id="m_outdoor">Rs 0</td>
                            <td class="table-warning text-dark py-3" id="m_total">Rs 0</td>
                        </tr>
                    </tbody>
                </table>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover text-center align-middle mb-0">
                        <thead class="table-secondary fs-6 fw-bold">
                            <tr>
                                <th class="py-2">مہینہ</th>
                                <th class="py-2">دربار معہ صندوق</th>
                                <th class="py-2">مسجد اندرون</th>
                                <th class="py-2">مسجد بیرون</th>
                                <th class="py-2 table-dark text-white">کل رقم</th>
                            </tr>
                        </thead>
                        <tbody id="modalMonthlyBody" class="fs-6">
                            <!-- Populated dynamically via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary px-4 fs-6" data-bs-dismiss="modal">بند کریں (Close)</button>
            </div>
        </div>
    </div>
</div>

<script>
let currentSelectedYear = '<?php echo $current_year; ?>';
let rawCollectionData = [];

document.addEventListener('DOMContentLoaded', () => {
    loadYear(currentSelectedYear);
});

function printAllCollections(triggerBtn, e) {
    tanzeemPrintUrl('print_all_collections.php?year=' + encodeURIComponent(currentSelectedYear), triggerBtn, e);
}

function loadYear(year) {
    currentSelectedYear = year;
    
    const yearSelect = document.getElementById('yearSelect');
    if (yearSelect && yearSelect.value != year) {
        yearSelect.value = year;
    }
    
    document.getElementById('modalSelectedYear').innerText = year;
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
    
    fetch('collections.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(resp => {
        loader.style.display = 'none';
        
        if (resp.status === 'success') {
            rawCollectionData = resp.data || [];
            document.getElementById('recordCountBadge').innerText = resp.record_count || 0;

            // Update Summary Cards
            document.getElementById('stat_darbar').innerText = 'Rs ' + resp.summary.darbar;
            document.getElementById('stat_indoor').innerText = 'Rs ' + resp.summary.indoor;
            document.getElementById('stat_outdoor').innerText = 'Rs ' + resp.summary.outdoor;
            document.getElementById('stat_total').innerText = 'Rs ' + resp.summary.total;

            // Update Table Foot
            document.getElementById('foot_darbar').innerText = resp.summary.darbar;
            document.getElementById('foot_indoor').innerText = resp.summary.indoor;
            document.getElementById('foot_outdoor').innerText = resp.summary.outdoor;
            document.getElementById('foot_total').innerText = resp.summary.total;

            // Update Modal Category Summary
            document.getElementById('m_darbar').innerText = 'Rs ' + resp.summary.darbar;
            document.getElementById('m_indoor').innerText = 'Rs ' + resp.summary.indoor;
            document.getElementById('m_outdoor').innerText = 'Rs ' + resp.summary.outdoor;
            document.getElementById('m_total').innerText = 'Rs ' + resp.summary.total;

            // Update Modal Monthly Table
            const modalBody = document.getElementById('modalMonthlyBody');
            modalBody.innerHTML = '';
            if (resp.monthly_breakdown && resp.monthly_breakdown.length > 0) {
                resp.monthly_breakdown.forEach(m => {
                    const mtr = document.createElement('tr');
                    mtr.innerHTML = `
                        <td class="fw-bold fs-6">${m.month_name}</td>
                        <td class="num-cell">${m.darbar}</td>
                        <td class="num-cell">${m.indoor}</td>
                        <td class="num-cell">${m.outdoor}</td>
                        <td class="fw-bold num-cell table-light text-primary">${m.total}</td>
                    `;
                    modalBody.appendChild(mtr);
                });
            } else {
                modalBody.innerHTML = '<tr><td colspan="5" class="text-muted py-3 fs-6">کوئی ماہانہ ڈیٹا موجود نہیں</td></tr>';
            }

            // Render Table Rows
            renderTableRows(rawCollectionData);
        } else {
            alert('Error loading data');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        loader.style.display = 'none';
        tbody.innerHTML = '<tr><td colspan="8" class="text-danger py-3 fs-6">ڈیٹا لوڈ کرنے میں خرابی پیش آئی</td></tr>';
    });
}

function renderTableRows(data) {
    const tbody = document.getElementById('tableBody');
    tbody.innerHTML = '';
    
    if (!data || data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-muted py-4 fs-6">اس سال کا کوئی چندہ ریکارڈ موجود نہیں (No Records Found)</td></tr>';
        return;
    }

    data.forEach(row => {
        const tr = document.createElement('tr');
        
        let deleteBtn = '';
        if (row.can_edit) {
            deleteBtn = `<a href="collections.php?delete=${row.id}" class="btn btn-outline-danger" title="حذف" onclick="return confirm('کیا آپ واقعی یہ ریکارڈ حذف کرنا چاہتے ہیں؟')"><i class="fas fa-trash"></i></a>`;
        }
        
        tr.innerHTML = `
            <td class="text-muted fw-bold">${row.sr_no}</td>
            <td class="fw-bold text-dark">${row.month_name}</td>
            <td class="num-cell text-muted" style="font-size:0.98rem;">${row.date}</td>
            <td class="num-cell text-success">${row.darbar}</td>
            <td class="num-cell text-primary">${row.indoor}</td>
            <td class="num-cell text-warning">${row.outdoor}</td>
            <td class="num-cell fw-bold text-dark bg-warning bg-opacity-10">${row.amount}</td>
            <td>
                <div class="action-btns">
                    <button type="button" onclick="tanzeemPrintUrl('view_report.php?id=${row.id}', this, event)" class="btn btn-outline-primary" title="فوری پرنٹ (Print)"><i class="fas fa-print"></i></button>
                    <a href="view_report.php?id=${row.id}" class="btn btn-outline-info" title="رسید دیکھیں (View)"><i class="fas fa-file-invoice"></i></a>
                    <a href="edit_collection.php?id=${row.id}" class="btn btn-outline-warning text-dark" title="ترمیم"><i class="fas fa-edit"></i></a>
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
        renderTableRows(rawCollectionData);
        return;
    }
    
    const filtered = rawCollectionData.filter(row => {
        return (row.month_name && row.month_name.toLowerCase().includes(q)) ||
               (row.date && row.date.toLowerCase().includes(q)) ||
               (row.darbar && row.darbar.toLowerCase().includes(q)) ||
               (row.indoor && row.indoor.toLowerCase().includes(q)) ||
               (row.outdoor && row.outdoor.toLowerCase().includes(q)) ||
               (row.amount && row.amount.toLowerCase().includes(q));
    });
    
    renderTableRows(filtered);
}
</script>

<?php include 'footer.php'; ?>
