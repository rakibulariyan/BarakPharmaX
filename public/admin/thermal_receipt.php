<?php
/**
 * BarakMediQ — Dedicated Monochrome Thermal POS Receipt (80mm / 58mm)
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
requireStaff();

$sid = getInt('sale_id');
if ($sid <= 0 && !empty($_SESSION['last_invoice']['sale_id'])) {
    $sid = (int)$_SESSION['last_invoice']['sale_id'];
}
$sale = $sid > 0 ? $db->findOne('sales', fn($s) => (int)$s['id'] === $sid) : null;
if (!$sale) {
    setFlash('danger', 'Receipt not found.');
    header('Location: index.php?p=sales_hist');
    exit;
}

$widthParam = (string)($_GET['width'] ?? '80');
$paperWidth = $widthParam === '58' ? 58 : 80;
$autoPrint  = !empty($_GET['autoprint']);

$cust   = !empty($sale['customer_id']) ? $db->findOne('customers', fn($c) => (int)$c['id'] === (int)$sale['customer_id']) : null;
$items  = $db->find('sales_items', fn($si) => (int)($si['sale_id'] ?? 0) === $sid);
$medMap = []; foreach ($db->table('medicines') as $m) $medMap[$m['id']] = $m;
$batMap = []; foreach ($db->table('batches')   as $b) $batMap[$b['id']] = $b;

$cfg       = getSettings();
$currency  = currencySymbol();
$storeName = $cfg['store_name'] ?? APP_NAME;
$invNoStr  = invNo($sid);

// Preserve original sale tax calculations; never recalculate historical GST from current medicine settings
$subtotalIncl    = 0.0;
$totalTaxable    = 0.0;
$totalGst        = 0.0;
$allHaveSnapshot = !empty($items);
$rcptItems       = [];

foreach ($items as $si) {
    $med     = $medMap[$si['medicine_id'] ?? 0] ?? null;
    $bat     = $batMap[$si['batch_id'] ?? 0] ?? null;
    $lineTot = (float)($si['price'] ?? 0);
    $subtotalIncl += $lineTot;

    $hasSnap = isset($si['gst_percent']) && $si['gst_percent'] !== '' && $si['gst_percent'] !== null;
    if ($hasSnap) {
        $gstPct = (float)$si['gst_percent'];
        $base   = round($lineTot / (1 + $gstPct / 100), 2);
        $gst    = round($lineTot - $base, 2);
        $totalTaxable += $base;
        $totalGst     += $gst;
    } else {
        $allHaveSnapshot = false;
        $gstPct = null;
    }

    $rcptItems[] = [
        'name'     => $med['name'] ?? '—',
        'batch_no' => $bat['batch_no'] ?? '',
        'expiry'   => $bat['expiry_date'] ?? '',
        'qty'      => (int)($si['quantity'] ?? 0),
        'mrp'      => (float)($si['mrp'] ?? 0),
        'gst_pct'  => $gstPct,
        'total'    => $lineTot,
    ];
}

$subtotalIncl = round($subtotalIncl, 2);
if (!$allHaveSnapshot) {
    $totalGst     = round((float)($sale['gst_amount'] ?? 0), 2);
    $totalTaxable = round(max(0.0, $subtotalIncl - $totalGst), 2);
} else {
    $totalTaxable = round($totalTaxable, 2);
    $totalGst     = round($totalGst, 2);
}

$discAmt = round((float)($sale['discount_amount'] ?? 0), 2);
$grand   = round((float)($sale['grand_total'] ?? max(0.0, $subtotalIncl - $discAmt)), 2);

$hasGstin = !empty($cfg['store_gst']);
$cgst     = ($hasGstin && $totalGst > 0) ? round($totalGst / 2, 2) : 0.0;
$sgst     = ($hasGstin && $totalGst > 0) ? round($totalGst - $cgst, 2) : 0.0;

$pSt     = strtoupper((string)($sale['payment_status'] ?? 'paid'));
$dueAmt  = round((float)($sale['due_amount'] ?? 0), 2);
$paidAmt = array_key_exists('paid_amount', $sale) && $sale['paid_amount'] !== null
    ? round((float)$sale['paid_amount'], 2)
    : ($pSt === 'PAID' ? $grand : round(max(0.0, $grand - $dueAmt), 2));

$pmRaw   = strtolower((string)($sale['payment_method'] ?? 'cash'));
$pmLabel = $pmRaw === 'upi' ? 'UPI' : ucfirst($pmRaw);

$discName = '';
if (!empty($sale['discount_id'])) {
    $disc = $db->findOne('discounts', fn($d) => (int)$d['id'] === (int)$sale['discount_id']);
    if ($disc) {
        $discName = $disc['name'] . ' (' . (($disc['type'] ?? '') === 'percent' ? $disc['value'] . '%' : money($disc['value'])) . ')';
    }
}

$saleDate = $sale['sale_date'] ?? '';
$saleTime = !empty($sale['created_at']) ? date('h:i A', strtotime($sale['created_at'])) : date('h:i A');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Thermal Receipt <?= e($invNoStr) ?> (<?= $paperWidth ?>mm)</title>
  <link rel="stylesheet" href="<?= assetUrl('assets/css/thermal-receipt.css') ?>">
  <style media="print">
    @page {
      size: <?= $paperWidth ?>mm auto;
      margin: 2mm <?= $paperWidth === 58 ? '2mm' : '3mm' ?>;
    }
  </style>
</head>
<body class="thermal-<?= $paperWidth ?>">

<div class="rcpt-toolbar no-print">
  <a href="index.php?p=thermal_receipt&sale_id=<?= $sid ?>&width=80" class="rcpt-btn <?= $paperWidth === 80 ? 'active' : '' ?>">80mm Paper</a>
  <a href="index.php?p=thermal_receipt&sale_id=<?= $sid ?>&width=58" class="rcpt-btn <?= $paperWidth === 58 ? 'active' : '' ?>">58mm Paper</a>
  <button type="button" class="rcpt-btn primary" onclick="window.print()">Print Receipt</button>
  <a href="index.php?p=view_inv&sale_id=<?= $sid ?>" class="rcpt-btn">Back to A4 Invoice</a>
</div>

<div class="rcpt-stage">
  <article class="receipt-sheet" aria-label="Thermal Sales Receipt">
    <!-- HEADER -->
    <header class="rcpt-hdr">
      <?php if (!empty($cfg['store_logo'])): ?>
        <img src="<?= e($cfg['store_logo']) ?>" alt="<?= e($storeName) ?>" class="rcpt-logo">
      <?php endif; ?>
      <h1 class="rcpt-store"><?= e($storeName) ?></h1>
      <?php if (!empty($cfg['store_address'])): ?><p class="rcpt-hdr-line"><?= e($cfg['store_address']) ?></p><?php endif; ?>
      <?php if (!empty($cfg['store_phone'])): ?><p class="rcpt-hdr-line">Tel: <?= e($cfg['store_phone']) ?></p><?php endif; ?>
      <?php if (!empty($cfg['store_email'])): ?><p class="rcpt-hdr-line"><?= e($cfg['store_email']) ?></p><?php endif; ?>
      <?php if (!empty($cfg['store_gst'])): ?><p class="rcpt-hdr-line rcpt-bold">GSTIN: <?= e($cfg['store_gst']) ?></p><?php endif; ?>
      <?php if (!empty($cfg['store_dl'])): ?><p class="rcpt-hdr-line">DL: <?= e($cfg['store_dl']) ?></p><?php endif; ?>
    </header>

    <hr class="rcpt-hr">
    <div class="rcpt-title">TAX INVOICE / SALES RECEIPT</div>
    <hr class="rcpt-hr">

    <!-- INVOICE & CUSTOMER META -->
    <div class="rcpt-kv"><span class="rcpt-kv-lbl">Invoice:</span><span class="rcpt-kv-val rcpt-bold"><?= e($invNoStr) ?></span></div>
    <div class="rcpt-kv"><span class="rcpt-kv-lbl">Date:</span><span class="rcpt-kv-val"><?= dateF($saleDate) ?> <?= e($saleTime) ?></span></div>
    <div class="rcpt-kv"><span class="rcpt-kv-lbl">Customer:</span><span class="rcpt-kv-val"><?= $cust ? e($cust['name'] ?? '') : 'Walk-in Customer' ?></span></div>
    <?php if ($cust && !empty($cust['phone'])): ?>
      <div class="rcpt-kv"><span class="rcpt-kv-lbl">Phone:</span><span class="rcpt-kv-val"><?= e($cust['phone']) ?></span></div>
    <?php endif; ?>
    <div class="rcpt-kv"><span class="rcpt-kv-lbl">Payment:</span><span class="rcpt-kv-val"><?= e($pmLabel) ?> (<?= e($pSt) ?>)</span></div>
    <?php if ($pmRaw === 'upi' && !empty($sale['upi_ref'])): ?>
      <div class="rcpt-kv"><span class="rcpt-kv-lbl">UPI Ref:</span><span class="rcpt-kv-val"><?= e($sale['upi_ref']) ?></span></div>
    <?php elseif ($pmRaw === 'cheque' && !empty($sale['cheque_no'])): ?>
      <div class="rcpt-kv"><span class="rcpt-kv-lbl">Cheque:</span><span class="rcpt-kv-val"><?= e($sale['cheque_no']) ?></span></div>
    <?php endif; ?>

    <hr class="rcpt-hr-solid">
    <div class="rcpt-items-hdr"><span>ITEM / QTY x RATE</span><span>AMOUNT</span></div>
    <hr class="rcpt-hr">

    <!-- MEDICINE ITEMS -->
    <?php foreach ($rcptItems as $idx => $it): ?>
      <div class="rcpt-item">
        <div class="rcpt-item-name"><?= $idx + 1 ?>. <?= e($it['name']) ?></div>
        <?php if ($it['batch_no'] !== '' || $it['expiry'] !== ''): ?>
          <div class="rcpt-item-meta">
            <?= $it['batch_no'] !== '' ? 'B:' . e($it['batch_no']) : '' ?>
            <?= ($it['batch_no'] !== '' && $it['expiry'] !== '') ? ' | ' : '' ?>
            <?= $it['expiry'] !== '' ? 'Exp:' . dateF($it['expiry']) : '' ?>
          </div>
        <?php endif; ?>
        <div class="rcpt-item-calc">
          <span class="rcpt-item-qty">
            <?= (int)$it['qty'] ?> x <?= $currency ?><?= number_format($it['mrp'], 2) ?>
            <?= $it['gst_pct'] !== null ? ' (GST ' . (floor($it['gst_pct']) == $it['gst_pct'] ? (int)$it['gst_pct'] : number_format($it['gst_pct'], 2)) . '%)' : ' (GST —)' ?>
          </span>
          <span class="rcpt-item-amt"><?= $currency ?><?= number_format($it['total'], 2) ?></span>
        </div>
      </div>
    <?php endforeach; ?>

    <hr class="rcpt-hr-solid">

    <!-- FINANCIAL SUMMARY -->
    <section class="rcpt-totals">
      <div class="rcpt-kv"><span class="rcpt-kv-lbl">Subtotal (Incl. GST)</span><span class="rcpt-kv-val"><?= $currency ?><?= number_format($subtotalIncl, 2) ?></span></div>
      <?php if ($discAmt > 0): ?>
        <div class="rcpt-kv"><span class="rcpt-kv-lbl">Discount<?= $discName !== '' ? ' (' . e($discName) . ')' : '' ?></span><span class="rcpt-kv-val">-<?= $currency ?><?= number_format($discAmt, 2) ?></span></div>
      <?php endif; ?>
      <div class="rcpt-kv"><span class="rcpt-kv-lbl">Taxable Amount</span><span class="rcpt-kv-val"><?= $currency ?><?= number_format($totalTaxable, 2) ?></span></div>
      <?php if ($hasGstin && $totalGst > 0): ?>
        <div class="rcpt-kv"><span class="rcpt-kv-lbl">CGST</span><span class="rcpt-kv-val"><?= $currency ?><?= number_format($cgst, 2) ?></span></div>
        <div class="rcpt-kv"><span class="rcpt-kv-lbl">SGST</span><span class="rcpt-kv-val"><?= $currency ?><?= number_format($sgst, 2) ?></span></div>
      <?php endif; ?>
      <div class="rcpt-kv"><span class="rcpt-kv-lbl">Total GST</span><span class="rcpt-kv-val"><?= $currency ?><?= number_format($totalGst, 2) ?></span></div>

      <div class="rcpt-grand"><span>GRAND TOTAL</span><span><?= $currency ?><?= number_format($grand, 2) ?></span></div>

      <div class="rcpt-kv"><span class="rcpt-kv-lbl">Amount Paid</span><span class="rcpt-kv-val"><?= $currency ?><?= number_format($paidAmt, 2) ?></span></div>
      <?php if ($dueAmt > 0): ?>
        <div class="rcpt-kv rcpt-bold"><span class="rcpt-kv-lbl">Balance Due</span><span class="rcpt-kv-val"><?= $currency ?><?= number_format($dueAmt, 2) ?></span></div>
      <?php endif; ?>
      <div class="rcpt-words">In Words: <?= e(amountInWords($grand)) ?> only</div>
    </section>

    <hr class="rcpt-hr">

    <!-- COMPACT FOOTER -->
    <footer class="rcpt-footer">
      <p class="rcpt-bold">Payment Status: <?= e($pSt) ?></p>
      <p>Thank you for choosing <?= e($storeName) ?>!</p>
      <?php if (!empty($cfg['store_phone'])): ?><p>Contact: <?= e($cfg['store_phone']) ?></p><?php endif; ?>
      <?php if (!empty($cfg['store_website'])): ?><p><?= e($cfg['store_website']) ?></p><?php endif; ?>
      <p>Returns subject to store policy &amp; original receipt.</p>
      <p>Computer-generated receipt.</p>
    </footer>
  </article>
</div>

<?php if ($autoPrint): ?>
<script>
window.addEventListener('load', function () {
  setTimeout(function () { window.print(); }, 150);
});
</script>
<?php endif; ?>
</body>
</html>
