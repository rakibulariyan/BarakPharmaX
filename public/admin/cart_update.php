<?php
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
requireStaff();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Location: index.php?p=sales'); exit; }
verifyCsrf();

$idx = postInt('idx', -1);
if ($idx < 0 || !isset($_SESSION['cart'][$idx])) {
    setFlash('danger', 'Cart item not found.');
    header('Location: index.php?p=sales');
    exit;
}

$item = $_SESSION['cart'][$idx];
$delta = postInt('delta', 0);
$newQty = $delta !== 0 ? ((int)$item['qty'] + $delta) : postInt('qty', 0);

if ($newQty < 1) {
    array_splice($_SESSION['cart'], $idx, 1);
    setFlash('success', 'Item removed from cart.');
    header('Location: index.php?p=sales');
    exit;
}

$mid = (int)($item['medicine_id'] ?? 0);
$bid = (int)($item['batch_id'] ?? 0);
$med   = $db->findOne('medicines', fn($m) => (int)$m['id'] === $mid);
$batch = $db->findOne('batches', fn($b) => (int)$b['id'] === $bid && (int)($b['medicine_id'] ?? 0) === $mid);

if (!$med || ($med['status'] ?? 'active') !== 'active' || !$batch || ($batch['expiry_date'] ?? '') < date('Y-m-d')) {
    array_splice($_SESSION['cart'], $idx, 1);
    setFlash('danger', 'Item is expired or inactive and was removed from cart.');
    header('Location: index.php?p=sales');
    exit;
}

$avail = (int)($batch['quantity'] ?? 0);
if ($newQty > $avail) {
    setFlash('danger', 'Insufficient stock for ' . e($med['name']) . '. Available: ' . $avail);
    header('Location: index.php?p=sales');
    exit;
}

$mrp = (float)($batch['mrp'] ?? 0);
$_SESSION['cart'][$idx]['qty']   = $newQty;
$_SESSION['cart'][$idx]['mrp']   = $mrp;
$_SESSION['cart'][$idx]['price'] = round($mrp * $newQty, 2);

header('Location: index.php?p=sales');
exit;
