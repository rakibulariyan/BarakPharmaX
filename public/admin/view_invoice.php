<?php
/**
 * BarakMediQ - View Invoice from History (Enterprise Tax Invoice)
 * Developed by Rakibul Ariyan
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT.'/config/app.php';
require_once ROOT.'/views/layout_admin.php';
requireStaff();

$sid  = getInt('sale_id');
$sale = $db->findOne('sales', fn($s) => $s['id'] === $sid);
if (!$sale) { setFlash('danger', 'Invoice not found.'); header('Location: index.php?p=sales_hist'); exit; }

$cust      = !empty($sale['customer_id']) ? $db->findOne('customers', fn($c) => $c['id'] == $sale['customer_id']) : null;
$items     = $db->find('sales_items', fn($si) => ($si['sale_id'] ?? 0) === $sid);
$medMap    = []; foreach ($db->table('medicines') as $m) $medMap[$m['id']] = $m;
$batMap    = []; foreach ($db->table('batches')   as $b) $batMap[$b['id']] = $b;
$cfg       = getSettings();
$currency  = currencySymbol();
$isThermal = (($_GET['mode'] ?? '') === 'thermal');

// Use stored gst_percent snapshot captured at sale time; fallback to medicine setting only if missing
$totalTaxable = 0.0;
$totalGst     = 0.0;
$docItems     = [];
foreach ($items as $si) {
    $med     = $medMap[$si['medicine_id'] ?? 0] ?? null;
    $bat     = $batMap[$si['batch_id'] ?? 0] ?? null;
    $gstPct  = (float)(!empty($si['gst_percent']) ? $si['gst_percent'] : ($med['gst_percent'] ?? 18));
    $lineTot = (float)($si['price'] ?? 0);
    $base    = round($lineTot / (1 + $gstPct / 100), 2);
    $gst     = round($lineTot - $base, 2);
    $totalTaxable += $base;
    $totalGst     += $gst;

    $docItems[] = [
        'name'     => $med['name'] ?? '—',
        'generic'  => $med['generic_name'] ?? '',
        'hsn'      => $med['hsn_code'] ?? '',
        'batch_no' => $bat['batch_no'] ?? '',
        'expiry'   => $bat['expiry_date'] ?? '',
        'qty'      => (int)($si['quantity'] ?? 0),
        'mrp'      => (float)($si['mrp'] ?? 0),
        'gst_pct'  => $gstPct,
        'taxable'  => $base,
        'gst_amt'  => $gst,
        'total'    => $lineTot,
    ];
}

$discAmt = (float)($sale['discount_amount'] ?? 0);
$grand   = (float)($sale['grand_total'] ?? ($totalTaxable + $totalGst - $discAmt));

$discName = '';
if (!empty($sale['discount_id'])) {
    $disc = $db->findOne('discounts', fn($d) => $d['id'] == $sale['discount_id']);
    if ($disc) $discName = $disc['name'] . ' (' . ($disc['type'] === 'percent' ? $disc['value'] . '%' : money($disc['value'])) . ')';
}

$invDoc = [
    'sale_id'        => $sid,
    'cfg'            => $cfg,
    'currency'       => $currency,
    'thermal'        => $isThermal,
    'date'           => $sale['sale_date'] ?? '',
    'time'           => !empty($sale['created_at']) ? date('h:i A', strtotime($sale['created_at'])) : date('h:i A'),
    'customer'       => $cust,
    'payment_method' => $sale['payment_method'] ?? 'cash',
    'payment_status' => $sale['payment_status'] ?? 'paid',
    'paid_amount'    => $sale['paid_amount'] ?? null,
    'due_amount'     => $sale['due_amount'] ?? 0,
    'upi_ref'        => $sale['upi_ref'] ?? '',
    'cheque_no'      => $sale['cheque_no'] ?? '',
    'cheque_bank'    => $sale['cheque_bank'] ?? '',
    'cheque_date'    => $sale['cheque_date'] ?? '',
    'items'          => $docItems,
    'total_taxable'  => round($totalTaxable, 2),
    'total_gst'      => round($totalGst, 2),
    'disc_amt'       => $discAmt,
    'disc_name'      => $discName,
    'grand'          => $grand,
];

adminHeader('Invoice ' . invNo($sid), 'sales_hist');
?>
<div class="page-hdr no-print">
  <div><div class="page-title">Invoice <?= invNo($sid) ?></div></div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" onclick="window.print()">Print A5 Invoice <kbd style="font-size:.66rem;margin-left:4px;opacity:.85">Alt+Shift+P</kbd></button>
    <a href="index.php?p=thermal_receipt&sale_id=<?= $sid ?>&width=80&autoprint=1" target="_blank" rel="noopener" class="btn btn-ghost">Print Thermal Receipt</a>
    <a href="index.php?p=sales_hist" class="btn btn-ghost">Back to History</a>
  </div>
</div>

<?php require ROOT . '/views/invoice_document.php'; ?>
<?php adminFooter(); ?>
