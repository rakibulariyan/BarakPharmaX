<?php
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
requireStaff();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Location: index.php?p=sales'); exit; }
verifyCsrf();

$mid = postInt('medicine_id');
$bid = postInt('batch_id');
$qty = postInt('qty');

if (isset($_POST['discount_id'])) {
    $discVal = (int)$_POST['discount_id'];
    if ($discVal > 0) $_SESSION['cart_disc'] = $discVal;
    elseif ($discVal === 0) { unset($_SESSION['cart_disc'], $_SESSION['cart_disc_name']); }
}

if (!$mid || !$bid || $qty < 1) {
    setFlash('danger', 'Please select a valid medicine, batch, and positive quantity.');
    header('Location: index.php?p=sales');
    exit;
}

$med   = $db->findOne('medicines', fn($m) => (int)$m['id'] === $mid);
$batch = $db->findOne('batches', fn($b) => (int)$b['id'] === $bid && (int)($b['medicine_id'] ?? 0) === $mid);

if (!$med || !$batch) {
    setFlash('danger', 'Medicine or batch not found.');
    header('Location: index.php?p=sales');
    exit;
}
if (($med['status'] ?? 'active') !== 'active') {
    setFlash('danger', e($med['name']) . ' is inactive and cannot be added to a new sale.');
    header('Location: index.php?p=sales');
    exit;
}

$today = date('Y-m-d');
if (($batch['expiry_date'] ?? '') < $today) {
    setFlash('danger', 'Selected batch is expired.');
    header('Location: index.php?p=sales');
    exit;
}
if ((float)($batch['mrp'] ?? 0) <= 0) {
    setFlash('danger', 'MRP not set for this batch. Please update the batch MRP before selling.');
    header('Location: index.php?p=sales');
    exit;
}

$inCart = 0;
$existingIdx = null;
foreach ($_SESSION['cart'] as $idx => $ci) {
    if ((int)($ci['batch_id'] ?? 0) === $bid) {
        $inCart += (int)$ci['qty'];
        $existingIdx = $idx;
    }
}
$avail = (int)($batch['quantity'] ?? 0);
if ($avail < ($qty + $inCart)) {
    setFlash('danger', 'Insufficient stock. Available: ' . max(0, $avail - $inCart));
    header('Location: index.php?p=sales');
    exit;
}

$mrp = (float)$batch['mrp'];
if ($existingIdx !== null) {
    $newQty = (int)$_SESSION['cart'][$existingIdx]['qty'] + $qty;
    $_SESSION['cart'][$existingIdx]['qty']         = $newQty;
    $_SESSION['cart'][$existingIdx]['mrp']         = $mrp;
    $_SESSION['cart'][$existingIdx]['price']       = round($mrp * $newQty, 2);
    $_SESSION['cart'][$existingIdx]['expiry_date'] = $batch['expiry_date'] ?? '';
    $_SESSION['cart'][$existingIdx]['gst_pct']     = (float)($med['gst_percent'] ?? 18);
} else {
    $_SESSION['cart'][] = [
        'medicine_id'    => $mid,
        'batch_id'       => $bid,
        'name'           => $med['name'],
        'generic_name'   => $med['generic_name'] ?? '',
        'strength'       => $med['strength'] ?? '',
        'batch'          => $batch['batch_no'],
        'expiry_date'    => $batch['expiry_date'] ?? '',
        'gst_pct'        => (float)($med['gst_percent'] ?? 18),
        'qty'            => $qty,
        'mrp'            => $mrp,
        'price'          => round($mrp * $qty, 2),
        'payment_method' => post('payment_method', 'cash'),
        'upi_ref'        => post('upi_ref'),
        'cheque_no'      => post('cheque_no'),
        'cheque_bank'    => post('cheque_bank'),
        'cheque_date'    => post('cheque_date'),
    ];
}

setFlash('success', e($med['name']) . ' added to cart.');
header('Location: index.php?p=sales');
exit;
