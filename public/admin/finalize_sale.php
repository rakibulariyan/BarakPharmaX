<?php
/**
 * BarakMediQ - Finalize Sale
 * Server-side price/GST/discount calculation, DB transaction + FOR UPDATE stock locking
 * Developed by Rakibul Ariyan
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT.'/config/app.php';
requireStaff();
verifyCsrf();

if (empty($_SESSION['cart'])) {
    setFlash('danger', 'Cart is empty.');
    header('Location: index.php?p=sales'); exit;
}

$cart  = $_SESSION['cart'];
$today = date('Y-m-d');

$custId     = !empty($_SESSION['cart_cust']) ? (int)$_SESSION['cart_cust'] : null;
$allowedPay = ['cash', 'upi', 'cheque', 'card', 'credit'];
$pmeth      = strtolower(trim(post('payment_method', $cart[0]['payment_method'] ?? 'cash')));
if (!in_array($pmeth, $allowedPay, true)) $pmeth = 'cash';

$upiRef     = post('upi_ref', $cart[0]['upi_ref'] ?? '');
$chequeNo   = post('cheque_no', $cart[0]['cheque_no'] ?? '');
$chequeBank = post('cheque_bank', $cart[0]['cheque_bank'] ?? '');
$chequeDate = post('cheque_date', $cart[0]['cheque_date'] ?? '') ?: null;

$discId  = postInt('discount_id') ?: (int)($_SESSION['cart_disc'] ?? 0);
$discId  = $discId > 0 ? $discId : null;
$discPct = 0.0; // Never accept arbitrary client-supplied discount percentages

$saleId    = 0;
$sub       = 0.0;
$gstAmt    = 0.0;
$inclTotal = 0.0;
$discAmt   = 0.0;
$discName  = '';
$grand     = 0.0;
$paidAmt   = 0.0;
$dueAmt    = 0.0;
$payStatus = 'paid';
$rawPaid   = post('paid_amount', '');

$runSale = function() use (
    $db, &$cart, $today, $custId, $pmeth, $upiRef, $chequeNo, $chequeBank, $chequeDate,
    &$discId, $discPct, &$saleId, &$sub, &$gstAmt, &$inclTotal, &$discAmt, &$discName, &$grand,
    &$paidAmt, &$dueAmt, &$payStatus, $rawPaid
) {
    // 1. Lock all involved batches FOR UPDATE and aggregate quantities per batch
    $batchRows = [];
    $neededByBatch = [];
    foreach ($cart as $idx => $item) {
        $bid = (int)($item['batch_id'] ?? 0);
        $mid = (int)($item['medicine_id'] ?? 0);
        $qty = (int)($item['qty'] ?? 0);
        if ($bid <= 0 || $mid <= 0 || $qty < 1) {
            throw new RuntimeException('Invalid cart item.');
        }
        if (!isset($batchRows[$bid])) {
            $b = method_exists($db, 'lockForUpdate')
                ? $db->lockForUpdate('batches', $bid)
                : $db->findOne('batches', fn($bx) => (int)$bx['id'] === $bid);
            if (!$b) {
                throw new RuntimeException(($item['name'] ?? 'Item') . ' batch not found.');
            }
            $batchRows[$bid] = $b;
        }
        $b = $batchRows[$bid];
        if ((int)($b['medicine_id'] ?? 0) !== $mid) {
            throw new RuntimeException('Medicine and batch mismatch for ' . ($item['name'] ?? 'item') . '.');
        }
        if (($b['expiry_date'] ?? '') < $today) {
            throw new RuntimeException(($item['name'] ?? 'Item') . ' is expired.');
        }
        $neededByBatch[$bid] = ($neededByBatch[$bid] ?? 0) + $qty;
        if ((int)($b['quantity'] ?? 0) < $neededByBatch[$bid]) {
            throw new RuntimeException('Insufficient stock for ' . ($item['name'] ?? 'item') . '.');
        }
    }

    // 2. Server-side price, GST, and subtotal calculation
    $sub       = 0.0;
    $gstAmt    = 0.0;
    $inclTotal = 0.0;
    foreach ($cart as &$item) {
        $bid     = (int)$item['batch_id'];
        $mid     = (int)$item['medicine_id'];
        $qty     = (int)$item['qty'];
        $mrp     = (float)($batchRows[$bid]['mrp'] ?? 0);
        if ($mrp <= 0) {
            throw new RuntimeException('Invalid MRP for ' . ($item['name'] ?? 'item') . '.');
        }
        $med     = $db->findOne('medicines', fn($m) => (int)$m['id'] === $mid);
        if (!$med || ($med['status'] ?? 'active') !== 'active') {
            throw new RuntimeException(($item['name'] ?? 'Item') . ' is inactive or unavailable for sale.');
        }
        $gstPct  = (float)($med['gst_percent'] ?? 18);
        $inclAmt = round($mrp * $qty, 2);
        $baseAmt = round($inclAmt / (1 + $gstPct / 100), 2);
        $itemGst = round($inclAmt - $baseAmt, 2);

        $item['mrp']         = $mrp;
        $item['price']       = $inclAmt;
        $item['gst_pct']     = $gstPct;
        $item['gst_amt']     = $itemGst;
        $item['expiry_date'] = $batchRows[$bid]['expiry_date'] ?? ($item['expiry_date'] ?? '');

        $inclTotal += $inclAmt;
        $sub       += $baseAmt;
        $gstAmt    += $itemGst;
    }
    unset($item);
    $inclTotal = round($inclTotal, 2);
    $sub       = round($sub, 2);
    $gstAmt    = round($gstAmt, 2);

    // 3. Server-side discount recalculation (never trust client discount_amt)
    $discAmt  = 0.0;
    $discName = '';
    if ($discId) {
        $disc = $db->findOne('discounts', fn($d) => (int)$d['id'] === $discId && !empty($d['active']));
        if ($disc && $inclTotal >= (float)($disc['min_amount'] ?? 0)) {
            if (($disc['type'] ?? '') === 'percent') {
                $pct = max(0.0, min(100.0, (float)($disc['value'] ?? 0)));
                $discAmt = round($inclTotal * ($pct / 100), 2);
            } else {
                $discAmt = max(0.0, round((float)($disc['value'] ?? 0), 2));
            }
            $discAmt  = min($discAmt, $inclTotal);
            $discName = $disc['name'] . ' (' . (($disc['type'] ?? '') === 'percent' ? $disc['value'] . '%' : money($disc['value'])) . ')';
        } else {
            $discId = null;
        }
    }
    $grand = max(0.0, round($inclTotal - $discAmt, 2));
    if ($rawPaid !== '' && is_numeric($rawPaid)) {
        $paidAmt = max(0.0, min($grand, round((float)$rawPaid, 2)));
    } else {
        $paidAmt = ($pmeth === 'credit') ? 0.0 : $grand;
    }
    $dueAmt    = max(0.0, round($grand - $paidAmt, 2));
    $payStatus = ($dueAmt <= 0.0) ? 'paid' : (($paidAmt > 0.0) ? 'partial' : 'due');

    // 4. Insert sale
    $saleId = $db->insert('sales', [
        'customer_id'     => $custId,
        'sale_date'       => $today,
        'total_amount'    => $sub,
        'gst_amount'      => $gstAmt,
        'discount_amount' => $discAmt,
        'discount_id'     => $discId,
        'grand_total'     => $grand,
        'paid_amount'     => $paidAmt,
        'due_amount'      => $dueAmt,
        'payment_status'  => $payStatus,
        'payment_method'  => $pmeth,
        'upi_ref'         => $upiRef,
        'cheque_no'       => $chequeNo,
        'cheque_bank'     => $chequeBank,
        'cheque_date'     => $chequeDate,
        'created_by'      => $_SESSION['admin_id'] ?? 0,
        'created_at'      => date('Y-m-d H:i:s'),
    ]);

    // 5. Insert items and deduct stock atomically
    foreach ($cart as $item) {
        $bid   = (int)$item['batch_id'];
        $mid   = (int)$item['medicine_id'];
        $qty   = (int)$item['qty'];

        $db->insert('sales_items', [
            'sale_id'        => $saleId,
            'medicine_id'    => $mid,
            'batch_id'       => $bid,
            'quantity'       => $qty,
            'purchase_price' => (float)($batchRows[$bid]['purchase_price'] ?? 0),
            'gst_percent'    => $item['gst_pct'],
            'mrp'            => $item['mrp'],
            'price'          => $item['price'],
        ]);

        $batchQtyOld = (int)($batchRows[$bid]['quantity'] ?? 0);
        $batchQtyNew = $batchQtyOld - $qty;
        if ($batchQtyNew < 0) {
            throw new RuntimeException('Insufficient stock for ' . ($item['name'] ?? 'item') . '.');
        }
        $batchRows[$bid]['quantity'] = $batchQtyNew;

        $totalMedBefore = (int)array_sum(array_column($db->find('batches', fn($b) => (int)($b['medicine_id'] ?? 0) === $mid), 'quantity'));
        $totalMedAfter  = max(0, $totalMedBefore - $qty);

        $db->update('batches', fn($b) => (int)$b['id'] === $bid, [
            'quantity'   => $batchQtyNew,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $db->insert('stock_adjustments', [
            'batch_id'    => $bid,
            'medicine_id' => $mid,
            'type'        => 'remove',
            'quantity'    => $qty,
            'reason'      => 'Sale: ' . invNo($saleId),
            'old_qty'     => $totalMedBefore,
            'new_qty'     => $totalMedAfter,
            'user_id'     => $_SESSION['admin_id'] ?? 0,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }

    if ($custId) {
        $db->insert('customer_purchase_log', [
            'customer_id' => $custId,
            'sale_id'     => $saleId,
            'amount'      => $grand,
            'date'        => $today,
        ]);
    }
};

try {
    if (method_exists($db, 'transaction')) {
        $db->transaction($runSale);
    } else {
        $runSale();
    }
} catch (Throwable $e) {
    setFlash('danger', $e->getMessage());
    header('Location: index.php?p=sales'); exit;
}

// Email receipt after transaction commits
if ($custId) {
    $cust = $db->findOne('customers', fn($c) => (int)$c['id'] === $custId);
    if ($cust && !empty($cust['email'])) {
        $store    = storeName();
        $itemRows = '';
        foreach ($cart as $ci) {
            $itemRows .= "<tr><td style='padding:6px 10px;border-bottom:1px solid #e4e7ed'>" . e($ci['name']) . "</td><td style='padding:6px 10px;border-bottom:1px solid #e4e7ed;text-align:center'>" . (int)$ci['qty'] . "</td><td style='padding:6px 10px;border-bottom:1px solid #e4e7ed;text-align:right'>" . money($ci['price']) . "</td></tr>";
        }
        $body = mailTemplate("Purchase Receipt", "
            <p>Dear <strong>" . e($cust['name']) . "</strong>,</p>
            <p>Thank you for your purchase at <strong>" . e($store) . "</strong>.</p>
            <table style='width:100%;border-collapse:collapse;margin:12px 0;font-size:13px'>
              <thead><tr style='background:#f1f3f6'><th style='padding:6px 10px;text-align:left'>Medicine</th><th style='padding:6px 10px'>Qty</th><th style='padding:6px 10px;text-align:right'>Amount</th></tr></thead>
              <tbody>{$itemRows}</tbody>
            </table>
            <p>Subtotal: <strong>" . money($sub) . "</strong><br>GST: <strong>" . money($gstAmt) . "</strong>" . ($discAmt > 0 ? "<br>Discount: <strong>-" . money($discAmt) . "</strong>" : "") . "<br><strong style='font-size:15px'>Grand Total: " . money($grand) . "</strong></p>
            <p>Invoice: <strong>" . invNo($saleId) . "</strong> | Payment: " . e(ucfirst($pmeth)) . "</p>
            <p>Visit us again soon!</p>");
        sendMail($cust['email'], "Purchase Receipt — " . invNo($saleId) . " | {$store}", $body);
    }
}

$_SESSION['last_invoice'] = [
    'sale_id'    => $saleId,
    'cart'       => $cart,
    'sub'        => $sub,
    'gst'        => $gstAmt,
    'disc'       => $discAmt,
    'disc_name'  => $discName,
    'disc_pct'   => $discPct,
    'grand'          => $grand,
    'paid_amount'    => $paidAmt,
    'due_amount'     => $dueAmt,
    'payment_status' => $payStatus,
    'customer_id'    => $custId,
    'payment'    => $pmeth,
    'upi_ref'    => $upiRef,
    'cheque_no'  => $chequeNo,
    'cheque_bank'=> $chequeBank,
    'cheque_date'=> $chequeDate ?: '',
    'date'       => $today,
    'time'       => date('h:i A'),
    'datetime'   => date('Y-m-d H:i:s'),
];
$_SESSION['cart'] = [];
unset($_SESSION['cart_cust'], $_SESSION['cart_disc'], $_SESSION['cart_disc_name']);

header('Location: index.php?p=invoice'); exit;
