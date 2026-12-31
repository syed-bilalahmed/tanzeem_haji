<?php
include 'config.php';
include_once 'auth_session.php';
if (!has_permission('funeral')) {
    die("<div style='text-align:center;margin-top:50px;font-size:18px;font-family:Arial;'>Access Denied.</div>");
}

$year = isset($_GET['year']) ? $_GET['year'] : date('Y');

// Fetch records
if ($year === 'overall') {
    $stmt = $pdo->prepare("SELECT * FROM funeral_records ORDER BY year ASC, death_date ASC, id ASC");
    $stmt->execute();
} else {
    $stmt = $pdo->prepare("SELECT * FROM funeral_records WHERE year = ? ORDER BY death_date ASC, id ASC");
    $stmt->execute([$year]);
}
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch summary (returned amounts)
if ($year === 'overall') {
    $stmt2 = $pdo->prepare("SELECT SUM(ret_digging) as ret_digging, SUM(ret_tea) as ret_tea, SUM(ret_truck) as ret_truck, SUM(ret_other) as ret_other FROM funeral_year_summary");
    $stmt2->execute();
} else {
    $stmt2 = $pdo->prepare("SELECT * FROM funeral_year_summary WHERE year = ?");
    $stmt2->execute([$year]);
}
$summary = $stmt2->fetch(PDO::FETCH_ASSOC);
if (!$summary) {
    $summary = ['ret_digging'=>0,'ret_tea'=>0,'ret_truck'=>0,'ret_other'=>0];
} else {
    foreach (['ret_digging','ret_tea','ret_truck','ret_other'] as $k) {
        $summary[$k] = $summary[$k] ?: 0;
    }
}

// Fetch org name from settings
$org_name_ur = 'تنظیم اولاد حضرت حاجی بہادرؒ، کوہاٹ';
$org_name_en = 'TANZEEM-E-AULAAD HAZRAT HAJI BAHADAR, KOHAT';
try {
    $s = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('org_name','org_name_en')");
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($row['setting_key'] === 'org_name' && trim((string)$row['setting_value']) !== '') {
            $org_name_ur = trim((string)$row['setting_value']);
        }
        if ($row['setting_key'] === 'org_name_en' && trim((string)$row['setting_value']) !== '') {
            $org_name_en = strtoupper(trim((string)$row['setting_value']));
        }
    }
} catch (Exception $e) {}

// Totals
$grand_total_expenses = 0;
$grand_total_returned = 0;
foreach ($records as $r) {
    $total_exp = (float)$r['digging'] + (float)$r['tea'] + (float)$r['truck'] + (float)$r['other'];
    $total_ret = (float)$r['ret_digging'] + (float)$r['ret_tea'] + (float)$r['ret_truck'] + (float)$r['ret_other'];
    if (isset($r['is_returned']) && $r['is_returned'] && $total_ret == 0) { $total_ret = $total_exp; }
    $grand_total_expenses += $total_exp;
    $grand_total_returned += $total_ret;
}
$grand_net = $grand_total_expenses - $grand_total_returned;

$year_label = ($year === 'overall') ? 'Overall (All Years)' : $year;
$print_date = date('d/m/Y');
$is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
$scheme = $is_https ? 'https' : 'http';
$current_page_url = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($_SERVER['REQUEST_URI'] ?? '/tanzeem/print_funeral_records.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<title>Funeral Records – <?php echo htmlspecialchars($year_label); ?></title>
<link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet"/>
<script src="print_helper.js?v=1"></script>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }

  body {
    font-family: 'Inter', Arial, sans-serif;
    font-size: 11px;
    color: #1a1a1a;
    background: #fff;
    padding: 20px;
  }

  /* ── HEADER ── */
  .doc-header {
    text-align: center;
    border-bottom: 3px solid #004d40;
    padding-bottom: 14px;
    margin-bottom: 18px;
  }
  .org-name-ur {
    font-family: 'Noto Nastaliq Urdu', serif;
    font-size: 22px;
    font-weight: 700;
    color: #004d40;
    direction: rtl;
    line-height: 1.4;
  }
  .org-name-en {
    font-size: 14px;
    font-weight: 700;
    color: #004d40;
    letter-spacing: 1px;
    text-transform: uppercase;
  }
  .doc-title {
    font-size: 16px;
    font-weight: 700;
    color: #1a1a1a;
    margin-top: 8px;
    text-transform: uppercase;
    letter-spacing: 1px;
  }
  .doc-subtitle {
    font-size: 12px;
    color: #555;
    margin-top: 4px;
  }
  .doc-meta {
    display: flex;
    justify-content: space-between;
    font-size: 10px;
    color: #666;
    margin-bottom: 14px;
  }

  /* ── TABLE ── */
  table {
    width: 100%;
    border-collapse: collapse;
    font-size: 10px;
  }
  thead tr {
    background: #004d40;
    color: #fff;
  }
  thead th {
    padding: 7px 5px;
    text-align: center;
    font-weight: 600;
    border: 1px solid #003d33;
    white-space: nowrap;
  }
  tbody tr { border-bottom: 1px solid #e0e0e0; }
  tbody tr:nth-child(even) { background: #f4faf9; }
  tbody tr.returned-row { background: #f0fff4; }
  tbody td {
    padding: 6px 5px;
    text-align: center;
    border: 1px solid #e0e0e0;
    vertical-align: middle;
  }
  td.sno-col { width: 20px; min-width: 20px; max-width: 24px; padding: 4px 2px; font-size: 8.5px; color: #555; }
  td.name-col { text-align: left; font-weight: 700; font-size: 11.5px; min-width: 185px; max-width: 250px; word-break: break-word; }
  td.remarks-col { text-align: left; max-width: 100px; word-break: break-word; color: #555; }

  .status-returned {
    background: #d4edda;
    color: #155724;
    border-radius: 4px;
    padding: 2px 6px;
    font-size: 9px;
    font-weight: 600;
    white-space: nowrap;
  }
  .status-pending {
    background: #fff3cd;
    color: #856404;
    border-radius: 4px;
    padding: 2px 6px;
    font-size: 9px;
    font-weight: 600;
    white-space: nowrap;
  }

  /* ── TOTALS ROW ── */
  tfoot tr {
    background: #004d40;
    color: #fff;
    font-weight: 700;
  }
  tfoot td {
    padding: 7px 5px;
    border: 1px solid #003d33;
    text-align: center;
  }

  /* ── SUMMARY BOX ── */
  .summary-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 10px;
    margin-top: 18px;
    margin-bottom: 14px;
  }
  .summary-card {
    border: 1px solid #b2dfdb;
    border-radius: 8px;
    padding: 10px 12px;
    text-align: center;
    background: #f4faf9;
  }
  .summary-card .sc-label { font-size: 10px; color: #555; margin-bottom: 4px; }
  .summary-card .sc-value { font-size: 15px; font-weight: 700; color: #004d40; }

  .summary-net {
    border: 2px solid #004d40;
    background: #004d40;
    color: #fff;
    border-radius: 8px;
    padding: 12px 18px;
    text-align: center;
    grid-column: span 4;
    display: flex;
    justify-content: space-around;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
  }
  .summary-net .sn-item .sn-label { font-size: 10px; opacity: 0.8; }
  .summary-net .sn-item .sn-value { font-size: 16px; font-weight: 800; }

  /* ── EMPTY STATE ── */
  .empty-msg {
    text-align: center;
    padding: 30px;
    color: #888;
    font-size: 13px;
  }

  /* ── FOOTER ── */
  .doc-footer {
    margin-top: 24px;
    border-top: 2px solid #004d40;
    padding-top: 10px;
    display: flex;
    justify-content: space-between;
    font-size: 9px;
    color: #777;
  }

  /* ── PRINT BUTTON (hidden on print) ── */
  .no-print {
    text-align: center;
    margin-bottom: 16px;
  }
  .btn-print {
    background: #004d40;
    color: #fff;
    border: none;
    padding: 10px 30px;
    font-size: 14px;
    font-weight: 600;
    border-radius: 8px;
    cursor: pointer;
    letter-spacing: 0.5px;
  }
  .btn-print:hover { background: #00695c; }
  .btn-back {
    background: #f0f0f0;
    color: #333;
    border: none;
    padding: 10px 20px;
    font-size: 14px;
    font-weight: 600;
    border-radius: 8px;
    cursor: pointer;
    margin-right: 10px;
    text-decoration: none;
    display: inline-block;
  }

  @media print {
    body { padding: 0; font-size: 10px; background: #fff !important; }
    .no-print { display: none !important; }
    @page { size: 13in 8.5in; margin: 6mm 12mm; }
    table { font-size: 9px; width: 100% !important; border-collapse: collapse !important; border: 2px solid #000 !important; }
    thead th { font-size: 9px; padding: 5px 3px; border: 1px solid #000 !important; border-bottom: 2px solid #000 !important; background: #fff !important; color: #000 !important; }
    tbody td { padding: 4px 3px; border: 1px solid #000 !important; }
    tbody tr:last-child td { border-bottom: 2px solid #000 !important; }
  }
</style>
</head>
<body>

<!-- Print / Back Buttons -->
<div class="no-print">
  <a href="funeral_record.php?year=<?php echo urlencode($year); ?>" onclick="return tanzeemGoBack('funeral_record.php?year=<?php echo urlencode($year); ?>', event)" class="btn-back">← واپس (Back)</a>
  <button type="button" class="btn-print" onclick="tanzeemPrintCurrentPage()">🖨 پرنٹ / Print / Save as PDF</button>
</div>

<!-- Document Header -->
<div class="doc-header">
  <?php if ($org_name_ur): ?>
    <div class="org-name-ur"><?php echo htmlspecialchars($org_name_ur); ?></div>
  <?php endif; ?>
  <div class="org-name-en"><?php echo htmlspecialchars($org_name_en); ?></div>
  <div class="doc-title">Funeral &amp; Burial Records — تجہیز و تکفین ریکارڈ</div>
  <div class="doc-subtitle">Year / سال: <strong><?php echo htmlspecialchars($year_label); ?></strong></div>
</div>

<div class="doc-meta">
  <span>Printed: <?php echo $print_date; ?></span>
  <span>Total Records: <?php echo count($records); ?></span>
  <span>Year: <?php echo htmlspecialchars($year_label); ?></span>
</div>

<?php if (empty($records)): ?>
  <div class="empty-msg">No funeral records found for <?php echo htmlspecialchars($year_label); ?>.</div>
<?php else: ?>

<!-- Records Table -->
<table>
  <thead>
    <tr>
      <th style="width:20px; min-width:20px; padding:4px 2px; font-size:9px;">#</th>
      <?php if ($year === 'overall'): ?><th>Year</th><?php endif; ?>
      <th style="min-width:185px;">Name / نام</th>
      <th>Death Date</th>
      <th>Place</th>
      <th>Kafan Kit</th>
      <th>Digging (Rs.)</th>
      <th>Tea (Rs.)</th>
      <th>Truck (Rs.)</th>
      <th>Other (Rs.)</th>
      <th>Total Expense</th>
      <th>Returned</th>
      <th>Net Balance</th>
      <th>Status</th>
      <th style="min-width:80px">Remarks</th>
    </tr>
  </thead>
  <tbody>
    <?php
    $sno = 0;
    $gt_exp = 0; $gt_ret = 0;
    foreach ($records as $r):
        $sno++;
        $total_exp = (float)$r['digging'] + (float)$r['tea'] + (float)$r['truck'] + (float)$r['other'];
        $total_ret = (float)$r['ret_digging'] + (float)$r['ret_tea'] + (float)$r['ret_truck'] + (float)$r['ret_other'];
        if (isset($r['is_returned']) && $r['is_returned'] && $total_ret == 0) { $total_ret = $total_exp; }
        $net = max(0, $total_exp - $total_ret);
        $is_fully_returned = ($net == 0 && $total_ret > 0);
        $gt_exp += $total_exp;
        $gt_ret += $total_ret;
    ?>
    <tr class="<?php echo $is_fully_returned ? 'returned-row' : ''; ?>">
      <td class="sno-col"><?php echo $sno; ?></td>
      <?php if ($year === 'overall'): ?><td><?php echo htmlspecialchars((string)($r['year'] ?? '')); ?></td><?php endif; ?>
      <td class="name-col"><?php echo htmlspecialchars((string)($r['name'] ?? '—')); ?></td>
      <td><?php $dd_raw = (string)($r['death_date'] ?? ''); echo ($dd_raw !== '' && $dd_raw !== '0000-00-00' && strtotime($dd_raw) > 0) ? date('d/m/Y', strtotime($dd_raw)) : '—'; ?></td>
      <td><?php echo htmlspecialchars((string)($r['place'] ?? '—')); ?></td>
      <td><?php echo htmlspecialchars((string)($r['kafan_kit'] ?? '—')); ?></td>
      <td><?php echo $r['digging'] > 0 ? number_format((float)$r['digging'], 0) : '—'; ?></td>
      <td><?php echo $r['tea'] > 0 ? number_format((float)$r['tea'], 0) : '—'; ?></td>
      <td><?php echo $r['truck'] > 0 ? number_format((float)$r['truck'], 0) : '—'; ?></td>
      <td><?php echo $r['other'] > 0 ? number_format((float)$r['other'], 0) : '—'; ?></td>
      <td style="font-weight:700; color:#004d40;"><?php echo number_format($total_exp, 0); ?></td>
      <td style="color:#2e7d32;"><?php echo $total_ret > 0 ? number_format($total_ret, 0) : '—'; ?></td>
      <td style="font-weight:600; color:<?php echo $net > 0 ? '#c62828' : '#2e7d32'; ?>">
        <?php echo $net > 0 ? number_format($net, 0) : '✔'; ?>
      </td>
      <td>
        <?php if ($is_fully_returned || (isset($r['is_returned']) && $r['is_returned'])): ?>
          <span class="status-returned">Returned ✔</span>
        <?php elseif ($total_ret > 0): ?>
          <span class="status-pending">Partial</span>
        <?php else: ?>
          <span class="status-pending">Pending</span>
        <?php endif; ?>
      </td>
      <td class="remarks-col"><?php echo htmlspecialchars($r['remarks'] ?? ''); ?></td>
    </tr>
    <?php endforeach; ?>
  </tbody>
  <tfoot>
    <tr>
      <td colspan="<?php echo ($year === 'overall') ? '6' : '5'; ?>" style="text-align:right; font-weight:700;">GRAND TOTAL →</td>
      <td colspan="4" style="font-size:9px; color: rgba(255,255,255,0.7);">—</td>
      <td><?php echo number_format($gt_exp, 0); ?> Rs.</td>
      <td><?php echo number_format($gt_ret, 0); ?> Rs.</td>
      <td><?php echo number_format(max(0,$gt_exp-$gt_ret), 0); ?> Rs.</td>
      <td colspan="2"></td>
    </tr>
  </tfoot>
</table>

<!-- Summary Cards -->
<div class="summary-grid">
  <div class="summary-card">
    <div class="sc-label">Total Records</div>
    <div class="sc-value"><?php echo count($records); ?></div>
  </div>
  <div class="summary-card">
    <div class="sc-label">Total Expenses (Rs.)</div>
    <div class="sc-value"><?php echo number_format($gt_exp, 0); ?></div>
  </div>
  <div class="summary-card">
    <div class="sc-label">Total Returned (Rs.)</div>
    <div class="sc-value" style="color:#2e7d32"><?php echo number_format($gt_ret, 0); ?></div>
  </div>
  <div class="summary-card">
    <div class="sc-label">Net Outstanding (Rs.)</div>
    <div class="sc-value" style="color:#c62828"><?php echo number_format(max(0,$gt_exp-$gt_ret), 0); ?></div>
  </div>
</div>

<?php endif; ?>

<!-- Document Footer -->
<div class="doc-footer">
  <span><?php echo htmlspecialchars($org_name_en); ?> — Funeral &amp; Burial Records</span>
  <span>URL: <?php echo htmlspecialchars($current_page_url, ENT_QUOTES, 'UTF-8'); ?></span>
  <span>Year: <?php echo htmlspecialchars($year_label); ?> | Printed on: <?php echo $print_date; ?></span>
</div>

<script>
  // Auto-prompt print on load (optional — remove if you don't want this)
  // window.onload = function() { window.print(); };
</script>
</body>
</html>
