<?php
/**
 * BarakMediQ - Invoice (Enterprise Tax Invoice)
 * Developed by Rakibul Ariyan
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT.'/config/app.php';
require_once ROOT.'/views/layout_admin.php';
requireStaff();

if (empty($_SESSION['last_invoice'])) {
    setFlash('danger', 'No invoice data found.');
    header('Location: index.php?p=sales'); exit;
}
$inv      = $_SESSION['last_invoice'];
$cust     = !empty($inv['customer_id']) ? $db->findOne('customers', fn($c) => $c['id'] == $inv['customer_id']) : null;
$cfg      = getSettings();
$currency = currencySymbol();
$isThermal = (($_GET['mode'] ?? '') === 'thermal');

$medMapI = []; foreach ($db->table('medicines') as $m) $medMapI[$m['id']] = $m;
$batMapI = []; foreach ($db->table('batches') as $b) $batMapI[$b['id']] = $b;

$totalTaxable = 0.0;
$totalGstAmt  = 0.0;
$docItems     = [];
foreach ($inv['cart'] as $item) {
    $med     = $medMapI[$item['medicine_id'] ?? 0] ?? null;
    $bat     = !empty($item['batch_id']) ? ($batMapI[$item['batch_id']] ?? null) : null;
    $gstPct  = (float)($item['gst_pct'] ?? $med['gst_percent'] ?? 18);
    $lineTot = (float)($item['price'] ?? 0);
    $baseAmt = round($lineTot / (1 + $gstPct / 100), 2);
    $gstAmt  = round($lineTot - $baseAmt, 2);
    $totalTaxable += $baseAmt;
    $totalGstAmt  += $gstAmt;

    $docItems[] = [
        'name'     => $item['name'] ?? ($med['name'] ?? '—'),
        'generic'  => $med['generic_name'] ?? '',
        'hsn'      => $med['hsn_code'] ?? '',
        'batch_no' => $item['batch'] ?? ($bat['batch_no'] ?? ''),
        'expiry'   => $item['expiry_date'] ?? ($bat['expiry_date'] ?? ''),
        'qty'      => (int)($item['qty'] ?? 0),
        'mrp'      => (float)($item['mrp'] ?? 0),
        'gst_pct'  => $gstPct,
        'taxable'  => $baseAmt,
        'gst_amt'  => $gstAmt,
        'total'    => $lineTot,
    ];
}

$invDoc = [
    'sale_id'        => $inv['sale_id'],
    'cfg'            => $cfg,
    'currency'       => $currency,
    'thermal'        => $isThermal,
    'date'           => $inv['date'] ?? '',
    'time'           => $inv['time'] ?? date('h:i A'),
    'customer'       => $cust,
    'payment_method' => $inv['payment'] ?? 'cash',
    'payment_status' => $inv['payment_status'] ?? 'paid',
    'paid_amount'    => $inv['paid_amount'] ?? null,
    'due_amount'     => $inv['due_amount'] ?? 0,
    'upi_ref'        => $inv['upi_ref'] ?? '',
    'cheque_no'      => $inv['cheque_no'] ?? '',
    'cheque_bank'    => $inv['cheque_bank'] ?? '',
    'cheque_date'    => $inv['cheque_date'] ?? '',
    'items'          => $docItems,
    'total_taxable'  => round($totalTaxable, 2),
    'total_gst'      => round($totalGstAmt, 2),
    'disc_amt'       => (float)($inv['disc'] ?? 0),
    'disc_name'      => $inv['disc_name'] ?? '',
    'grand'          => (float)($inv['grand'] ?? 0),
];

adminHeader('Invoice ' . invNo($inv['sale_id']), 'sales');
?>
<div class="page-hdr no-print">
  <div><div class="page-title">Invoice <?= invNo($inv['sale_id']) ?></div></div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" onclick="window.print()">Print A5 Invoice <kbd style="font-size:.66rem;margin-left:4px;opacity:.85">Alt+Shift+P</kbd></button>
    <a href="index.php?p=thermal_receipt&sale_id=<?= (int)$inv['sale_id'] ?>&width=80&autoprint=1" target="_blank" rel="noopener" class="btn btn-ghost">Print Thermal Receipt</a>
    <a href="index.php?p=sales" class="btn btn-ghost">+ New Sale</a>
    <a href="index.php?p=sales_hist" class="btn btn-ghost">Sales History</a>
  </div>
</div>

<?php require ROOT . '/views/invoice_document.php'; ?>
<?php adminFooter(); ?>
