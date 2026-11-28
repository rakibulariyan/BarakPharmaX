<?php
/**
 * BarakMediQ - Admin Dashboard
 * Developed by Rakibul Ariyan | psRakibul Ariyan@zohomail.in
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
require_once ROOT . '/views/layout_admin.php';
requireStaff();

// Send daily stock alert email (once per day)
if (($_SESSION['admin_role']??'') === 'admin') { sendStockAlertEmails(); }

$cfg       = getSettings();
$expDays   = max(1, (int)($cfg['expiry_days'] ?? EXPIRY_DAYS));
$today     = date('Y-m-d');
$thisMonth = date('Y-m');
$warnD     = date('Y-m-d', strtotime('+' . $expDays . ' days'));

$allSales    = $db->table('sales');
$todaySales  = array_filter($allSales, fn($s) => ($s['sale_date']??'') === $today);
$monthSales  = array_filter($allSales, fn($s) => strpos($s['sale_date']??'', $thisMonth) === 0);
$allReturns   = $db->table('returns');
$returnedToday= array_filter($allReturns, fn($r) => substr($r['created_at']??'',0,10) === $today && ($r['status']??'') === 'processed');
$returnedMonth= array_filter($allReturns, fn($r) => strpos($r['created_at']??'',$thisMonth)===0 && ($r['status']??'') === 'processed');

$totalRetRefund= (float)array_sum(array_column(array_filter($allReturns,fn($r)=>in_array($r['status']??'',['processed'])),'refund_amount'));
$todayRetRefund= (float)array_sum(array_column(array_values($returnedToday),'refund_amount'));
$monthRetRefund= (float)array_sum(array_column(array_values($returnedMonth),'refund_amount'));

$allBatches = $db->table('batches');
$allPOs     = $db->table('purchase_orders');
$lowQtyCfg  = max(1, (int)($cfg['low_qty'] ?? LOW_QTY));

$totalPOExpense= (float)array_sum(array_column(array_filter($allPOs, fn($p)=>($p['status']??'')==='received'), 'total'));

$totalRev    = max(0,(float)array_sum(array_column($allSales,'grand_total')) - $totalRetRefund);
$todayRev    = max(0,(float)array_sum(array_column(array_values($todaySales),'grand_total')) - $todayRetRefund);
$monthRev    = max(0,(float)array_sum(array_column(array_values($monthSales),'grand_total')) - $monthRetRefund);

// COGS-based Gross Profit (using sales_items.purchase_price, falling back to batch purchase_price)
$batchCostMap = [];
foreach ($allBatches as $bx) $batchCostMap[(int)$bx['id']] = (float)($bx['purchase_price'] ?? 0);
$allSaleItemsDash = $db->table('sales_items');
$totalCOGS = 0.0;
foreach ($allSaleItemsDash as $si_) {
    $pp_ = (float)($si_['purchase_price'] ?? 0);
    if ($pp_ <= 0) $pp_ = $batchCostMap[(int)($si_['batch_id'] ?? 0)] ?? 0.0;
    $totalCOGS += $pp_ * (int)($si_['quantity'] ?? 0);
}
$netProfit = round($totalRev - $totalCOGS, 2);

$totalMeds  = $db->count('medicines');
$totalStock = (int)array_sum(array_column($allBatches,'quantity'));
$totalCusts = $db->count('customers');
$totalSups  = $db->count('suppliers');

$lowStock  = array_values(array_filter($allBatches, fn($b)=>($b['quantity']??0)>0&&($b['quantity']??0)<$lowQtyCfg));
$expiring  = array_values(array_filter($allBatches, fn($b)=>($b['quantity']??0)>0&&($b['expiry_date']??'')>=$today&&($b['expiry_date']??'')<=$warnD));
$expired   = array_values(array_filter($allBatches, fn($b)=>($b['quantity']??0)>0&&($b['expiry_date']??'')<$today));

$medMap  = []; foreach($db->table('medicines') as $m) $medMap[$m['id']] = $m;
$custMap = []; foreach($db->table('customers') as $c) $custMap[$c['id']] = $c;

usort($allSales, fn($a,$b)=>($b['id']??0)<=>($a['id']??0));
$recentSales = array_slice($allSales, 0, 8);

// 7-day chart (computed from $allSales in memory — zero extra queries)
$salesByDate = [];
$sDateMap = [];
foreach ($allSales as $s) {
    $sd = $s['sale_date'] ?? '';
    $salesByDate[$sd] = ($salesByDate[$sd] ?? 0) + (float)($s['grand_total'] ?? 0);
    $sDateMap[$s['id']] = $sd;
}
$chart7 = []; $lbls7 = [];
for ($i=6; $i>=0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $lbls7[] = date('D', strtotime($d));
    $chart7[] = (int)($salesByDate[$d] ?? 0);
}

// Top 5 medicines (30d) + item counts per sale (1 pass over sales_items)
$since30 = date('Y-m-d', strtotime('-30 days'));
$medQty = [];
$saleItemCounts = [];
foreach($allSaleItemsDash as $si) {
    $sid = $si['sale_id'] ?? 0;
    $saleItemCounts[$sid] = ($saleItemCounts[$sid] ?? 0) + 1;
    if (($sDateMap[$sid] ?? '') >= $since30) {
        $mid = $si['medicine_id']??0;
        $medQty[$mid] = ($medQty[$mid]??0) + ($si['quantity']??0);
    }
}
arsort($medQty); $topMeds = array_slice($medQty, 0, 5, true);
$maxTop = !empty($topMeds) ? max(array_values($topMeds)) : 1;

// Aliases used in stats HTML
$todayNet    = $todayRev;
$monthNet    = $monthRev;
$totalNet    = $totalRev;
$todayRetAmt = (float)array_sum(array_column(array_values($returnedToday),'refund_amount'));
$monthRetAmt = (float)array_sum(array_column(array_values($returnedMonth),'refund_amount'));
$totalRetAmt = $totalRetRefund;
$totalPOExp  = $totalPOExpense;
$pendingPOs     = count(array_filter($allPOs, fn($p) => in_array($p['status']??'',['pending','price_updated'])));
$processingPOs  = count(array_filter($allPOs, fn($p) => in_array($p['status']??'', ['confirmed','shipped'])));
$cancelledPOs   = count(array_filter($allPOs, fn($p) => ($p['status']??'') === 'cancelled'));
$receivedPOsCnt = count(array_filter($allPOs, fn($p) => ($p['status']??'') === 'received'));
$grossProfit = $totalNet - $totalPOExp;

$totalBatchesCount = count($allBatches);
$outStock = array_values(array_filter($allBatches, fn($b) => ($b['quantity'] ?? 0) === 0));

adminHeader('Dashboard', 'dashboard');
?>

<div class="page-hdr">
  <div>
    <div class="page-title">Good <?= date('H')<12?'Morning':(date('H')<17?'Afternoon':'Evening') ?>, <?= e(explode(' ',$_SESSION['admin_name']??'Admin')[0]) ?></div>
    <div class="page-sub"><?= date('l, d F Y') ?> &nbsp;|&nbsp; 30-Day Analytics &amp; Live Inventory Overview</div>
  </div>
  <div class="page-actions">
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

<!-- Financial Metrics (4 equal columns desktop, 2 tablet, 1 mobile) -->
<div class="erp-section-label">Financial Overview</div>
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-green erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div><div class="stat-lbl">Net Revenue</div></div>
      <div><div class="stat-val"><?=money($totalRev)?></div><div class="stat-note">After <?=count(array_filter($allReturns,fn($r)=>($r['status']??'')==='processed'))?> processed return(s)</div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat <?=$netProfit>=0?'s-blue':'s-orange'?> erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></div><div class="stat-lbl">Gross Profit (COGS)</div></div>
      <div><div class="stat-val"><?=money($netProfit)?></div><div class="stat-note">COGS: <?=money($totalCOGS)?></div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-red erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13" rx="1"/><path d="M16 8h4l3 3v5h-7V8z"/></svg></div><div class="stat-lbl">Purchase Expenses</div></div>
      <div><div class="stat-val"><?=money($totalPOExpense)?></div><div class="stat-note"><?=$receivedPOsCnt?> received PO(s)</div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-orange erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/></svg></div><div class="stat-lbl">Returns</div></div>
      <div><div class="stat-val"><?=money($totalRetRefund)?></div><div class="stat-note"><?=count(array_filter($allReturns,fn($r)=>($r['status']??'')==='pending'))?> pending approval</div></div>
    </div>
  </div>
</div>

<!-- Operational Metrics (4 equal columns desktop, 2 tablet, 1 mobile) -->
<div class="erp-section-label">Operational Metrics</div>
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-orange erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8"/><line x1="12" y1="22" x2="12" y2="12"/></svg></div><div class="stat-lbl">Stock Units</div></div>
      <div><div class="stat-val"><?=number_format($totalStock)?></div><div class="stat-note"><?=count($lowStock)?> low, <?=count($outStock)?> out</div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-teal erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10.5 3.5a5 5 0 0 1 7.07 7.07l-7.5 7.5a5 5 0 0 1-7.07-7.07l7.5-7.5z"/></svg></div><div class="stat-lbl">Medicines</div></div>
      <div><div class="stat-val"><?=$totalMeds?></div><div class="stat-note"><?=$totalBatchesCount?> total batch(es)</div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-purple erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div><div class="stat-lbl">Customers</div></div>
      <div><div class="stat-val"><?=$totalCusts?></div><div class="stat-note">Registered patients</div></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat s-navy erp-kpi-card">
      <div><div class="stat-ico"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg></div><div class="stat-lbl">Suppliers</div></div>
      <div><div class="stat-val"><?=$totalSups?></div><div class="stat-note"><?=$pendingPOs?> pending PO(s)<?=$cancelledPOs>0?' &bull; '.$cancelledPOs.' cancelled':''?></div></div>
    </div>
  </div>
</div>

<!-- Period Sales Highlights -->
<div class="row g-3 mb-3">
  <div class="col-12 col-md-6">
    <div class="stat s-green erp-kpi-card">
      <div class="d-flex justify-content-between align-items-center">
        <div><div class="stat-lbl">Today Net Sales (<?= date('d M Y') ?>)</div><div class="stat-val"><?=money($todayNet)?></div></div>
        <div class="text-end"><span class="chip chip-green"><?=count($todaySales)?> sale(s)</span></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-6">
    <div class="stat s-blue erp-kpi-card">
      <div class="d-flex justify-content-between align-items-center">
        <div><div class="stat-lbl">Monthly Net Sales (<?= date('F Y') ?>)</div><div class="stat-val"><?=money($monthNet)?></div></div>
        <div class="text-end"><span class="chip chip-blue"><?=count($monthSales)?> sale(s)</span></div>
      </div>
    </div>
  </div>
</div>

<!-- Analytics Section (2 equal columns) -->
<div class="row g-3 mb-3">
  <div class="col-12 col-lg-6">
    <div class="card h-100">
      <div class="card-hdr"><div class="card-title">Revenue Analytics &mdash; Last 7 Days</div><span class="chip chip-blue"><?= money(array_sum($chart7)) ?></span></div>
      <div class="card-body">
        <div style="position:relative;height:210px">
          <canvas id="revChartCanvas" role="img" aria-label="Revenue for the last 7 days"></canvas>
        </div>
        <div id="revChartFallback" class="bar-chart" style="display:none;height:100px"></div>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <div class="card h-100">
      <div class="card-hdr"><div class="card-title">Top Medicines (Last 30 Days)</div><a href="index.php?p=reports" class="btn btn-ghost btn-sm">Full Report</a></div>
      <div class="card-body p0">
        <?php if (empty($topMeds)): ?>
          <div class="empty-state" style="padding:36px 20px"><p>No medicine sales recorded in the last 30 days.</p></div>
        <?php else: $ri=1; foreach($topMeds as $mid=>$units): $med=$medMap[$mid]??null; ?>
          <div class="flex items-center gap-2" style="padding:11px 16px;border-bottom:1px solid var(--g3)">
            <div style="width:24px;height:24px;border-radius:6px;background:var(--navy-lt);color:var(--navy);font-size:.72rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0"><?= $ri++ ?></div>
            <div style="flex:1;min-width:0">
              <div class="fw-600 truncate" style="font-size:.83rem"><?= e($med['name']??'Unknown') ?></div>
              <div class="prog" style="margin-top:4px"><div class="prog-bar" style="width:<?= round($units/$maxTop*100) ?>%"></div></div>
            </div>
            <span class="chip chip-blue"><?= (int)$units ?> units</span>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Inventory Intelligence (2 equal columns) -->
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
              <div class="fw-600 truncate" style="font-size:.83rem"><?= e($med['name']??'—') ?></div>
              <div class="text-xs text-muted">Batch: <?= e($b['batch_no']??'—') ?> &bull; Min threshold: <?= $lowQtyCfg ?></div>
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
              <div class="fw-600 truncate" style="font-size:.83rem"><?= e($med['name']??'—') ?></div>
              <div class="text-xs text-muted">Batch: <?= e($b['batch_no']??'—') ?> &bull; Qty: <?= (int)($b['quantity']??0) ?></div>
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
      <div class="card-hdr"><div class="card-title">Recent Sales</div><a href="index.php?p=sales_hist" class="btn btn-ghost btn-sm">View All Sales</a></div>
      <?php if (empty($recentSales)): ?>
        <div class="empty-state"><p>No sales yet.</p><a href="index.php?p=sales" class="btn btn-primary btn-sm">Start Billing</a></div>
      <?php else: ?>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Invoice</th><th>Date</th><th>Customer</th><th class="tc">Items</th><th>Payment</th><th class="tr">Total</th><th class="tr">Action</th></tr></thead>
          <tbody>
          <?php foreach($recentSales as $s):
            $cust  = $custMap[$s['customer_id']??0] ?? null;
            $ic    = $saleItemCounts[$s['id']] ?? 0;
            $grand = (float)($s['grand_total']??(($s['total_amount']??0)+($s['gst_amount']??0)));
            $pSt   = strtolower((string)($s['payment_status'] ?? 'paid'));
            $pChip = $pSt === 'paid' ? 'chip-green' : ($pSt === 'partial' ? 'chip-orange' : 'chip-red');
          ?>
          <tr>
            <td><span class="chip chip-blue"><?= invNo($s['id']) ?></span></td>
            <td class="text-sm"><?= dateF($s['sale_date']??'') ?></td>
            <td class="fw-600"><?= e($cust['name']??'Walk-in') ?></td>
            <td class="tc"><span class="chip chip-gray"><?= $ic ?></span></td>
            <td class="text-sm"><?= e(ucfirst($s['payment_method']??'cash')) ?> <span class="chip <?=$pChip?>" style="margin-left:4px"><?= e(strtoupper($pSt)) ?></span></td>
            <td class="tr fw-600 text-blue"><?= money($grand) ?></td>
            <td class="tr"><a href="index.php?p=view_inv&sale_id=<?= (int)$s['id'] ?>" class="btn btn-ghost btn-sm">View</a></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php adminFooter(); ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" crossorigin="anonymous"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var labels = <?= json_encode($lbls7) ?>;
  var values = <?= json_encode($chart7) ?>;
  var canvas = document.getElementById('revChartCanvas');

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
    var revChart = new Chart(canvas.getContext('2d'), {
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
      var nc = chartColors();
      revChart.data.datasets[0].backgroundColor = nc.bar;
      revChart.data.datasets[0].borderColor = nc.border;
      revChart.options.scales.x.ticks.color = nc.tick;
      revChart.options.scales.y.ticks.color = nc.tick;
      revChart.options.scales.y.grid.color = nc.grid;
      revChart.update('none');
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  } else if (typeof drawBarChart === 'function') {
    var fb = document.getElementById('revChartFallback');
    if (fb) { fb.style.display = 'flex'; drawBarChart('revChartFallback', values, '#0B2545'); }
  }
});
</script>
