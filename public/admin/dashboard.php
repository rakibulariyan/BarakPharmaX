<?php
/**
 * BarakMediQ - Admin Dashboard
 * Developed by Rakibul Ariyan | psRakibul Ariyan@zohomail.in
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
require_once ROOT . '/helpers/dashboard_analytics.php';
require_once ROOT . '/views/layout_admin.php';
requireStaff();

// Send daily stock alert email (once per day)
if (($_SESSION['admin_role'] ?? '') === 'admin') { sendStockAlertEmails(); }

$cfg       = getSettings();
$expDays   = max(1, (int)($cfg['expiry_days'] ?? EXPIRY_DAYS));
$lowQtyCfg = max(1, (int)($cfg['low_qty'] ?? LOW_QTY));
$today     = date('Y-m-d');
$thisMonth = date('Y-m');
$warnD     = date('Y-m-d', strtotime('+' . $expDays . ' days'));

// ── 1. Compact Date Range Parsing (Default: Today) ──────────────────────────
$hasCustom = (isset($_GET['start_date']) && isset($_GET['end_date']) && ($_GET['preset'] ?? '') === 'custom');
$rangeInput = $hasCustom ? $_GET : ['preset' => 'today'];
$range = parseDashboardDateRange($rangeInput, 'today');
$activeBadgeText = ($range['preset'] === 'custom')
    ? 'Custom: ' . date('d M', strtotime($range['start'])) . ' – ' . date('d M', strtotime($range['end']))
    : 'Today';

$periodData = getDashboardPeriodData($db, $range, 1, 8);

// ── 2. AJAX JSON endpoint for Apply / Reset without full-page reload ────────
if (($_GET['ajax'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $plain = fn(string $html): string => html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $fin   = $periodData['financial'];
    $ss    = $periodData['sales_summary'];
    $rs    = $periodData['recent_sales'];
    $tops  = $periodData['top_medicines'];
    $maxU  = !empty($tops) ? max(1, max(array_map(fn($x) => (int)$x['units_sold'], $tops))) : 1;

    $topOut = [];
    foreach ($tops as $tm) {
        $u = (int)$tm['units_sold'];
        $topOut[] = ['name' => (string)$tm['med_name'], 'units' => $u, 'pct' => round($u / $maxU * 100)];
    }

    $recentOut = [];
    foreach ($rs['rows'] as $s) {
        $sid   = (int)$s['id'];
        $grand = (float)($s['grand_total'] ?? (($s['total_amount'] ?? 0) + ($s['gst_amount'] ?? 0)));
        $pSt   = strtolower((string)($s['payment_status'] ?? 'paid'));
        $recentOut[] = [
            'id'             => $sid,
            'inv_no'         => invNo($sid),
            'sale_date_fmt'  => $plain(dateF((string)($s['sale_date'] ?? ''))),
            'customer_name'  => (string)($s['customer_name'] ?? 'Walk-in'),
            'item_count'     => (int)($s['item_count'] ?? 0),
            'payment_method' => ucfirst((string)($s['payment_method'] ?? 'cash')),
            'payment_status' => strtoupper($pSt),
            'status_chip'    => $pSt === 'paid' ? 'chip-green' : ($pSt === 'partial' ? 'chip-orange' : 'chip-red'),
            'grand_fmt'      => $plain(money($grand)),
        ];
    }

    echo json_encode([
        'ok'               => $range['ok'],
        'error'            => $range['error'],
        'badge_text'       => $activeBadgeText,
        'range'            => $range,
        'financial' => [
            'net_revenue_fmt'      => $plain(money($fin['net_revenue'])),
            'returns_count'        => (int)$fin['returns_count'],
            'gross_profit'         => $fin['gross_profit'],
            'gross_profit_fmt'     => $plain(money($fin['gross_profit'])),
            'cogs_fmt'             => $plain(money($fin['cogs'])),
            'operating_exp_fmt'    => $plain(money($fin['operating_expense'] ?? 0)),
            'purchase_expense_fmt' => $plain(money($fin['purchase_expense'])),
            'received_pos'         => (int)$fin['received_pos'],
            'returns_refund_fmt'   => $plain(money($fin['returns_refund'])),
            'pending_returns'      => (int)$fin['pending_returns'],
        ],
        'period_sales' => [
            'net_sales_fmt' => $plain(money($fin['net_revenue'])),
            'sale_count'    => (int)$ss['sale_count'],
        ],
        'charts'        => $periodData['charts'],
        'top_medicines' => $topOut,
        'recent_sales'  => $recentOut,
    ]);
    exit;
}

// ── 3. Current-State Operational Metrics (NEVER date-filtered) ──────────────
$totalMeds  = $db->count('medicines', fn($m) => empty($m['deleted_at']));
$totalCusts = $db->count('customers');
$totalSups  = $db->count('suppliers');

$allBatches = $db->table('batches');
$totalBatchesCount = count($allBatches);
$totalStock = (int)array_sum(array_column($allBatches, 'quantity'));
$lowStock   = array_values(array_filter($allBatches, fn($b) => ($b['quantity'] ?? 0) > 0 && ($b['quantity'] ?? 0) < $lowQtyCfg));
$expiring   = array_values(array_filter($allBatches, fn($b) => ($b['quantity'] ?? 0) > 0 && ($b['expiry_date'] ?? '') >= $today && ($b['expiry_date'] ?? '') <= $warnD));
$expired    = array_values(array_filter($allBatches, fn($b) => ($b['quantity'] ?? 0) > 0 && ($b['expiry_date'] ?? '') < $today));
$outStock   = array_values(array_filter($allBatches, fn($b) => (int)($b['quantity'] ?? 0) === 0));

$allPOs     = $db->table('purchase_orders');
$pendingPOs   = count(array_filter($allPOs, fn($p) => in_array($p['status'] ?? '', ['pending', 'price_updated'])));
$cancelledPOs = count(array_filter($allPOs, fn($p) => ($p['status'] ?? '') === 'cancelled'));

// Monthly Net Sales card (current calendar month reference)
$monthRange = parseDashboardDateRange(['preset' => 'this_month'], 'this_month');
$monthData  = getDashboardPeriodData($db, $monthRange, 1, 1);
$monthNet   = $monthData['financial']['net_revenue'];
$monthCount = $monthData['sales_summary']['sale_count'];

$medMap = [];
foreach ($db->table('medicines') as $m) $medMap[$m['id']] = $m;

$fin    = $periodData['financial'];
$ss     = $periodData['sales_summary'];
$charts = $periodData['charts'];
$tops   = $periodData['top_medicines'];
$recent = $periodData['recent_sales']['rows'];
$maxTop = !empty($tops) ? max(1, max(array_map(fn($x) => (int)$x['units_sold'], $tops))) : 1;

adminHeader('Dashboard', 'dashboard');
?>

<div class="page-hdr dash-page-hdr">
  <div style="min-width:0">
    <div class="page-title">Good <?= date('H')<12?'Morning':(date('H')<17?'Afternoon':'Evening') ?>, <?= e(explode(' ',$_SESSION['admin_name']??'Admin')[0]) ?></div>
    <div class="page-sub"><?= date('l, d F Y') ?> &nbsp;|&nbsp; <span id="dashPeriodSub"><?= e($activeBadgeText) ?></span> &amp; Live Inventory Overview</div>
  </div>
  <div class="page-actions">
    <div class="dash-date-wrap" id="dashDateWrap">
      <button type="button" class="btn btn-ghost dash-date-trigger" id="dashDateBtn" aria-expanded="false" aria-controls="dashDatePopover">
        <i class="fa-regular fa-calendar"></i>
        <span id="dashDateBtnLbl"><?= e($activeBadgeText) ?></span>
        <i class="fa-solid fa-chevron-down" style="font-size:.65rem;opacity:.7"></i>
      </button>
      <div class="dash-date-popover" id="dashDatePopover" role="dialog" aria-label="Custom Date Filter" style="display:none">
        <form id="dashDateForm" method="GET" action="index.php">
          <input type="hidden" name="p" value="dashboard">
          <input type="hidden" name="preset" value="custom">
          <div class="form-group">
            <label class="form-label" for="dashFromDate">From Date</label>
            <input class="form-control form-control-sm" type="date" id="dashFromDate" name="start_date" value="<?= e($range['start']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="dashToDate">To Date</label>
            <input class="form-control form-control-sm" type="date" id="dashToDate" name="end_date" value="<?= e($range['end']) ?>" required>
          </div>
          <div id="dashDateErr" class="text-xs text-danger mb-2" style="<?= $range['error'] ? '' : 'display:none' ?>"><?= e((string)($range['error'] ?? '')) ?></div>
          <div class="flex gap-2 justify-end">
            <button type="button" class="btn btn-ghost btn-sm" id="dashDateReset">Reset</button>
            <button type="submit" class="btn btn-primary btn-sm" id="dashDateApply">Apply</button>
          </div>
        </form>
      </div>
    </div>
    <a href="index.php?p=batches" class="btn btn-ghost"><i class="fa-solid fa-boxes-stacked me-1"></i> + Add Stock</a>
    <a href="index.php?p=sales" class="btn btn-primary"><i class="fa-solid fa-cash-register me-1"></i> + New Sale</a>
  </div>
</div>

<?php if (!empty($expired)): ?>
<div class="alert alert-danger" role="alert"><span class="alert-body"><strong><?= count($expired) ?> expired batch(es)</strong> still have stock. <a href="index.php?p=expiry" style="color:inherit;font-weight:700">Review</a></span><button type="button" class="alert-close" aria-label="Close alert" onclick="this.parentElement.remove()">&#x2715;</button></div>
<?php endif; ?>
<?php if (!empty($lowStock)): ?>
<div class="alert alert-warning" role="alert"><span class="alert-body"><strong><?= count($lowStock) ?> item(s)</strong> below minimum stock threshold (<?= $lowQtyCfg ?> units). <a href="index.php?p=batches" style="color:inherit;font-weight:700">Reorder</a></span><button type="button" class="alert-close" aria-label="Close alert" onclick="this.parentElement.remove()">&#x2715;</button></div>
<?php endif; ?>

<div id="dashScope">
<!-- Financial Metrics (4 equal columns desktop, 2 tablet, 1 mobile) -->
<div class="erp-section-label">Financial Overview &mdash; <span id="dashFinLbl"><?= e($activeBadgeText) ?></span></div>
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-green erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div><div class="stat-lbl">Net Revenue</div></div>
      <div><div class="stat-val" id="kpiNetRev"><?= money($fin['net_revenue']) ?></div><div class="stat-note" id="kpiNetRevNote">After <?= (int)$fin['returns_count'] ?> processed return(s)</div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat <?= $fin['gross_profit'] >= 0 ? 's-blue' : 's-orange' ?> erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></div><div class="stat-lbl">Gross Profit (COGS)</div></div>
      <div><div class="stat-val" id="kpiGrossProfit"><?= money($fin['gross_profit']) ?></div><div class="stat-note" id="kpiCogsNote">COGS: <?= money($fin['cogs']) ?><?= ($fin['operating_expense'] ?? 0) > 0 ? ' &bull; OpEx: ' . money($fin['operating_expense']) : '' ?></div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-red erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13" rx="1"/><path d="M16 8h4l3 3v5h-7V8z"/></svg></div><div class="stat-lbl">Purchase Expenses</div></div>
      <div><div class="stat-val" id="kpiPurchExp"><?= money($fin['purchase_expense']) ?></div><div class="stat-note" id="kpiPurchExpNote"><?= (int)$fin['received_pos'] ?> received PO(s)</div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-orange erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/></svg></div><div class="stat-lbl">Returns</div></div>
      <div><div class="stat-val" id="kpiReturns"><?= money($fin['returns_refund']) ?></div><div class="stat-note" id="kpiReturnsNote"><?= (int)$fin['pending_returns'] ?> pending approval</div></div>
    </div>
  </div>
</div>

<!-- Operational Metrics (4 equal columns desktop, 2 tablet, 1 mobile — Current State) -->
<div class="erp-section-label">Operational Metrics</div>
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-orange erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8"/><line x1="12" y1="22" x2="12" y2="12"/></svg></div><div class="stat-lbl">Stock Units</div></div>
      <div><div class="stat-val"><?= number_format($totalStock) ?></div><div class="stat-note"><?= count($lowStock) ?> low, <?= count($outStock) ?> out</div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-teal erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10.5 3.5a5 5 0 0 1 7.07 7.07l-7.5 7.5a5 5 0 0 1-7.07-7.07l7.5-7.5z"/></svg></div><div class="stat-lbl">Medicines</div></div>
      <div><div class="stat-val"><?= $totalMeds ?></div><div class="stat-note"><?= $totalBatchesCount ?> total batch(es)</div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-purple erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div><div class="stat-lbl">Customers</div></div>
      <div><div class="stat-val"><?= $totalCusts ?></div><div class="stat-note">Registered patients</div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-navy erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg></div><div class="stat-lbl">Suppliers</div></div>
      <div><div class="stat-val"><?= $totalSups ?></div><div class="stat-note"><?= $pendingPOs ?> pending PO(s)<?= $cancelledPOs > 0 ? ' &bull; ' . $cancelledPOs . ' cancelled' : '' ?></div></div>
    </div>
  </div>
</div>

<!-- Period Sales Highlights -->
<div class="row g-3 mb-3">
  <div class="col-12 col-md-6">
    <div class="stat s-green erp-kpi-card">
      <div class="d-flex justify-content-between align-items-center">
        <div><div class="stat-lbl" id="periodSalesLbl">Selected Net Sales (<?= e($activeBadgeText) ?>)</div><div class="stat-val" id="periodSalesVal"><?= money($fin['net_revenue']) ?></div></div>
        <div class="text-end"><span class="chip chip-green" id="periodSalesCnt"><?= (int)$ss['sale_count'] ?> sale(s)</span></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-6">
    <div class="stat s-blue erp-kpi-card">
      <div class="d-flex justify-content-between align-items-center">
        <div><div class="stat-lbl">Monthly Net Sales (<?= date('F Y') ?>)</div><div class="stat-val"><?= money($monthNet) ?></div></div>
        <div class="text-end"><span class="chip chip-blue"><?= (int)$monthCount ?> sale(s)</span></div>
      </div>
    </div>
  </div>
</div>

<!-- Analytics Section (2 equal columns) -->
<div class="row g-3 mb-3">
  <div class="col-12 col-lg-6">
    <div class="card h-100">
      <div class="card-hdr"><div class="card-title">Revenue Analytics &mdash; <span id="chartTitleLbl"><?= e($activeBadgeText) ?></span></div><span class="chip chip-blue" id="chartSumChip"><?= money(array_sum($charts['revenue'])) ?></span></div>
      <div class="card-body">
        <div style="position:relative;height:210px">
          <canvas id="revChartCanvas" role="img" aria-label="Revenue analytics chart"></canvas>
        </div>
        <div id="revChartFallback" class="bar-chart" style="display:none;height:100px"></div>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <div class="card h-100">
      <div class="card-hdr"><div class="card-title">Top Medicines (<span id="topMedsLbl"><?= e($activeBadgeText) ?></span>)</div><a href="index.php?p=reports" class="btn btn-ghost btn-sm">Full Report</a></div>
      <div class="card-body p0" id="topMedsBody">
        <?php if (empty($tops)): ?>
          <div class="empty-state" style="padding:36px 20px"><p>No medicine sales recorded in this period.</p></div>
        <?php else: $ri = 1; foreach ($tops as $tm): $units = (int)$tm['units_sold']; ?>
          <div class="flex items-center gap-2" style="padding:11px 16px;border-bottom:1px solid var(--g3)">
            <div style="width:24px;height:24px;border-radius:6px;background:var(--navy-lt);color:var(--navy);font-size:.72rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0"><?= $ri++ ?></div>
            <div style="flex:1;min-width:0">
              <div class="fw-600 truncate" style="font-size:.83rem"><?= e($tm['med_name']) ?></div>
              <div class="prog" style="margin-top:4px"><div class="prog-bar" style="width:<?= round($units / $maxTop * 100) ?>%"></div></div>
            </div>
            <span class="chip chip-blue"><?= $units ?> units</span>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Inventory Intelligence (2 equal columns — Current State) -->
<div class="row g-3 mb-3">
  <div class="col-12 col-lg-6">
    <div class="card h-100">
      <div class="card-hdr"><div class="card-title">Low / Out of Stock</div><a href="index.php?p=batches" class="btn btn-ghost btn-sm">Manage Inventory</a></div>
      <div class="card-body p0">
        <?php
        $alerts = array_merge(
          array_map(fn($b)=>array_merge($b,['_t'=>'out']),$outStock),
          array_map(fn($b)=>array_merge($b,['_t'=>'low']),$lowStock)
        );
        if (empty($alerts)): ?>
          <div class="empty-state" style="padding:28px"><p>All stock levels are healthy.</p></div>
        <?php else: foreach(array_slice($alerts,0,6) as $b): $med=$medMap[$b['medicine_id']??0]??null; ?>
          <div class="flex items-center gap-2" style="padding:10px 16px;border-bottom:1px solid var(--g3)">
            <span class="status-dot <?= $b['_t']==='out'?'dot-red':'dot-orange' ?>"></span>
            <div style="flex:1;min-width:0">
              <div class="fw-600 truncate" style="font-size:.83rem"><?= e($med['name']??'&mdash;') ?></div>
              <div class="text-xs text-muted">Batch: <?= e($b['batch_no']??'&mdash;') ?> &bull; Min threshold: <?= $lowQtyCfg ?></div>
            </div>
            <?= $b['_t']==='out' ? '<span class="chip chip-red">Out of Stock</span>' : '<span class="chip chip-orange">'.(int)$b['quantity'].' left</span>' ?>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <div class="card h-100">
      <div class="card-hdr"><div class="card-title">Expiry Alerts</div><a href="index.php?p=expiry" class="btn btn-ghost btn-sm">Expiry Report</a></div>
      <div class="card-body p0">
        <?php
        $allExp = array_merge(
          array_map(fn($b)=>array_merge($b,['_exp'=>true]),$expired),
          array_map(fn($b)=>array_merge($b,['_exp'=>false]),$expiring)
        );
        if (empty($allExp)): ?>
          <div class="empty-state" style="padding:28px"><p>No expired or near-expiry batches.</p></div>
        <?php else: foreach(array_slice($allExp,0,6) as $b): $med=$medMap[$b['medicine_id']??0]??null; ?>
          <div class="flex items-center gap-2" style="padding:10px 16px;border-bottom:1px solid var(--g3)">
            <span class="status-dot <?= $b['_exp']?'dot-red':'dot-orange' ?>"></span>
            <div style="flex:1;min-width:0">
              <div class="fw-600 truncate" style="font-size:.83rem"><?= e($med['name']??'&mdash;') ?></div>
              <div class="text-xs text-muted">Batch: <?= e($b['batch_no']??'&mdash;') ?> &bull; Qty: <?= (int)($b['quantity']??0) ?></div>
            </div>
            <?= expiryChip($b['expiry_date']??'') ?>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Recent Sales (Full Width 12-column) -->
<div class="row g-3">
  <div class="col-12">
    <div class="card">
      <div class="card-hdr"><div class="card-title">Recent Sales (<span id="recentSalesLbl"><?= e($activeBadgeText) ?></span>)</div><a href="index.php?p=sales_hist" class="btn btn-ghost btn-sm">View All Sales</a></div>
      <div id="recentSalesBody">
      <?php if (empty($recent)): ?>
        <div class="empty-state"><p>No sales recorded for this period.</p><a href="index.php?p=sales" class="btn btn-primary btn-sm">Start Billing</a></div>
      <?php else: ?>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Invoice</th><th>Date</th><th>Customer</th><th class="tc">Items</th><th>Payment</th><th class="tr">Total</th><th class="tr">Action</th></tr></thead>
          <tbody>
          <?php foreach ($recent as $s):
            $sid   = (int)$s['id'];
            $grand = (float)($s['grand_total'] ?? (($s['total_amount'] ?? 0) + ($s['gst_amount'] ?? 0)));
            $pSt   = strtolower((string)($s['payment_status'] ?? 'paid'));
            $pChip = $pSt === 'paid' ? 'chip-green' : ($pSt === 'partial' ? 'chip-orange' : 'chip-red');
          ?>
          <tr>
            <td><span class="chip chip-blue"><?= invNo($sid) ?></span></td>
            <td class="text-sm"><?= dateF((string)($s['sale_date'] ?? '')) ?></td>
            <td class="fw-600"><?= e($s['customer_name'] ?? 'Walk-in') ?></td>
            <td class="tc"><span class="chip chip-gray"><?= (int)($s['item_count'] ?? 0) ?></span></td>
            <td class="text-sm"><?= e(ucfirst($s['payment_method'] ?? 'cash')) ?> <span class="chip <?= $pChip ?>" style="margin-left:4px"><?= e(strtoupper($pSt)) ?></span></td>
            <td class="tr fw-600 text-blue"><?= money($grand) ?></td>
            <td class="tr"><a href="index.php?p=view_inv&sale_id=<?= $sid ?>" class="btn btn-ghost btn-sm">View</a></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
      </div>
    </div>
  </div>
</div>
</div><!-- /#dashScope -->

<?php adminFooter(); ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" crossorigin="anonymous"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var labels = <?= json_encode($charts['labels']) ?>;
  var values = <?= json_encode($charts['revenue']) ?>;
  var canvas = document.getElementById('revChartCanvas');
  var revChart = null;

  function chartColors() {
    var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    return {
      bar: isDark ? 'rgba(56, 189, 248, 0.85)' : 'rgba(22, 136, 212, 0.85)',
      border: isDark ? '#38BDF8' : '#0B2545',
      tick: isDark ? '#A8B8CC' : '#64748B',
      grid: isDark ? 'rgba(148, 190, 230, 0.12)' : 'rgba(229, 231, 235, 0.8)'
    };
  }

  if (canvas && window.Chart) {
    var c = chartColors();
    revChart = new Chart(canvas.getContext('2d'), {
      type: 'bar',
      data: {
        labels: labels,
        datasets: [{
          label: 'Revenue',
          data: values,
          backgroundColor: c.bar,
          borderColor: c.border,
          borderWidth: 1,
          borderRadius: 6,
          maxBarThickness: 36
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { grid: { display: false }, ticks: { color: c.tick } },
          y: { beginAtZero: true, grid: { color: c.grid }, ticks: { color: c.tick } }
        }
      }
    });

    new MutationObserver(function () {
      if (!revChart) return;
      var nc = chartColors();
      revChart.data.datasets[0].backgroundColor = nc.bar;
      revChart.data.datasets[0].borderColor = nc.border;
      revChart.options.scales.x.ticks.color = nc.tick;
      revChart.options.scales.y.ticks.color = nc.tick;
      revChart.options.scales.y.grid.color = nc.grid;
      revChart.update('none');
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  }

  // ── Compact Custom Date Popover ──
  var btn  = document.getElementById('dashDateBtn');
  var pop  = document.getElementById('dashDatePopover');
  var wrap = document.getElementById('dashDateWrap');
  var form = document.getElementById('dashDateForm');
  var errEl= document.getElementById('dashDateErr');
  var todayStr = <?= json_encode($today) ?>;

  function setPop(open) {
    if (!pop || !btn) return;
    pop.classList.toggle('open', open);
    pop.style.display = open ? 'block' : 'none';
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) document.getElementById('dashFromDate').focus();
  }

  if (btn) btn.addEventListener('click', function (e) { e.stopPropagation(); setPop(!pop.classList.contains('open')); });
  document.addEventListener('click', function (e) { if (wrap && !wrap.contains(e.target)) setPop(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setPop(false); });

  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  function applyRange(qsParams, isReset) {
    var scope = document.getElementById('dashScope');
    if (scope) scope.classList.add('dash-scope-loading');
    if (errEl) errEl.style.display = 'none';

    fetch('index.php?' + qsParams.toString() + '&ajax=1', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (scope) scope.classList.remove('dash-scope-loading');
        if (!res.ok && res.error) {
          if (errEl) { errEl.textContent = res.error; errEl.style.display = ''; }
          return;
        }
        setPop(false);
        window.history.replaceState({}, '', 'index.php?' + qsParams.toString());

        var lbl = res.badge_text || 'Today';
        document.getElementById('dashDateBtnLbl').textContent = lbl;
        document.getElementById('dashPeriodSub').textContent  = lbl;
        document.getElementById('dashFinLbl').textContent     = lbl;
        document.getElementById('periodSalesLbl').textContent = 'Selected Net Sales (' + lbl + ')';
        document.getElementById('chartTitleLbl').textContent  = lbl;
        document.getElementById('topMedsLbl').textContent     = lbl;
        document.getElementById('recentSalesLbl').textContent = lbl;

        var f = res.financial;
        document.getElementById('kpiNetRev').textContent      = f.net_revenue_fmt;
        document.getElementById('kpiNetRevNote').textContent  = 'After ' + f.returns_count + ' processed return(s)';
        document.getElementById('kpiGrossProfit').textContent = f.gross_profit_fmt;
        document.getElementById('kpiCogsNote').textContent    = 'COGS: ' + f.cogs_fmt + (f.operating_exp_fmt && f.operating_exp_fmt !== '₹0.00' ? ' • OpEx: ' + f.operating_exp_fmt : '');
        document.getElementById('kpiPurchExp').textContent    = f.purchase_expense_fmt;
        document.getElementById('kpiPurchExpNote').textContent= f.received_pos + ' received PO(s)';
        document.getElementById('kpiReturns').textContent     = f.returns_refund_fmt;
        document.getElementById('kpiReturnsNote').textContent = f.pending_returns + ' pending approval';

        document.getElementById('periodSalesVal').textContent = res.period_sales.net_sales_fmt;
        document.getElementById('periodSalesCnt').textContent = res.period_sales.sale_count + ' sale(s)';

        var sumRev = (res.charts.revenue || []).reduce(function (a, b) { return a + Number(b || 0); }, 0);
        document.getElementById('chartSumChip').textContent = '₹' + sumRev.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        if (revChart) {
          revChart.data.labels = res.charts.labels;
          revChart.data.datasets[0].data = res.charts.revenue;
          revChart.update();
        }

        var topBox = document.getElementById('topMedsBody');
        if (!res.top_medicines || res.top_medicines.length === 0) {
          topBox.innerHTML = '<div class="empty-state" style="padding:36px 20px"><p>No medicine sales recorded in this period.</p></div>';
        } else {
          topBox.innerHTML = res.top_medicines.map(function (tm, i) {
            return '<div class="flex items-center gap-2" style="padding:11px 16px;border-bottom:1px solid var(--g3)">'
              + '<div style="width:24px;height:24px;border-radius:6px;background:var(--navy-lt);color:var(--navy);font-size:.72rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0">' + (i + 1) + '</div>'
              + '<div style="flex:1;min-width:0"><div class="fw-600 truncate" style="font-size:.83rem">' + esc(tm.name) + '</div>'
              + '<div class="prog" style="margin-top:4px"><div class="prog-bar" style="width:' + tm.pct + '%"></div></div></div>'
              + '<span class="chip chip-blue">' + tm.units + ' units</span></div>';
          }).join('');
        }

        var recBox = document.getElementById('recentSalesBody');
        if (!res.recent_sales || res.recent_sales.length === 0) {
          recBox.innerHTML = '<div class="empty-state"><p>No sales recorded for this period.</p><a href="index.php?p=sales" class="btn btn-primary btn-sm">Start Billing</a></div>';
        } else {
          recBox.innerHTML = '<div class="table-wrap"><table class="tbl"><thead><tr><th>Invoice</th><th>Date</th><th>Customer</th><th class="tc">Items</th><th>Payment</th><th class="tr">Total</th><th class="tr">Action</th></tr></thead><tbody>'
            + res.recent_sales.map(function (r) {
              return '<tr><td><span class="chip chip-blue">' + esc(r.inv_no) + '</span></td>'
                + '<td class="text-sm">' + esc(r.sale_date_fmt) + '</td>'
                + '<td class="fw-600">' + esc(r.customer_name) + '</td>'
                + '<td class="tc"><span class="chip chip-gray">' + r.item_count + '</span></td>'
                + '<td class="text-sm">' + esc(r.payment_method) + ' <span class="chip ' + esc(r.status_chip) + '" style="margin-left:4px">' + esc(r.payment_status) + '</span></td>'
                + '<td class="tr fw-600 text-blue">' + esc(r.grand_fmt) + '</td>'
                + '<td class="tr"><a href="index.php?p=view_inv&sale_id=' + r.id + '" class="btn btn-ghost btn-sm">View</a></td></tr>';
            }).join('') + '</tbody></table></div>';
        }
      });
  }

  if (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = document.getElementById('dashFromDate').value;
      var td = document.getElementById('dashToDate').value;
      if (!fd || !td) { errEl.textContent = 'Select both From and To dates.'; errEl.style.display = ''; return; }
      if (fd > td) { errEl.textContent = 'From Date cannot be later than To Date.'; errEl.style.display = ''; return; }
      applyRange(new URLSearchParams({ p: 'dashboard', preset: 'custom', start_date: fd, end_date: td }), false);
    });
  }

  var resetBtn = document.getElementById('dashDateReset');
  if (resetBtn) {
    resetBtn.addEventListener('click', function () {
      document.getElementById('dashFromDate').value = todayStr;
      document.getElementById('dashToDate').value   = todayStr;
      applyRange(new URLSearchParams({ p: 'dashboard' }), true);
    });
  }
});
</script>
