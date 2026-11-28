<?php
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
require_once ROOT . '/views/layout_admin.php';
requireStaff();
if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

// Active medicines only for new POS sales; keep full map for existing cart/historical lookups
$medicines = $db->find('medicines', fn($m) => ($m['status'] ?? 'active') === 'active');
usort($medicines, fn($a, $b) => strcasecmp($a['name'], $b['name']));
$customers = $db->table('customers');
usort($customers, fn($a, $b) => strcasecmp($a['name'], $b['name']));
$discounts = $db->find('discounts', fn($d) => !empty($d['active']));

// Calculate cart totals using per-medicine GST (server-side)
$cartSub = 0.0;
$cartGst = 0.0;
$cartTotal = 0.0;
$medMapS = [];
foreach ($db->table('medicines') as $m) $medMapS[$m['id']] = $m;

foreach ($_SESSION['cart'] as $ci) {
    $med     = $medMapS[$ci['medicine_id'] ?? 0] ?? null;
    $gPct    = (float)($ci['gst_pct'] ?? $med['gst_percent'] ?? 18);
    $inclAmt = (float)($ci['price'] ?? 0);
    $base    = round($inclAmt / (1 + $gPct / 100), 2);
    $cartSub   += $base;
    $cartGst   += round($inclAmt - $base, 2);
    $cartTotal += $inclAmt;
}
$cartSub   = round($cartSub, 2);
$cartGst   = round($cartGst, 2);
$cartTotal = round($cartTotal, 2);

// Persist discount in session (server-validated)
if (getInt('discount_id') !== 0) $_SESSION['cart_disc'] = getInt('discount_id');
if (getInt('clear_disc') === 1) { unset($_SESSION['cart_disc'], $_SESSION['cart_disc_name']); }
$selDisc = (int)($_SESSION['cart_disc'] ?? 0);
$discAmt = 0.0;
if ($selDisc > 0) {
    $disc = $db->findOne('discounts', fn($d) => (int)$d['id'] === $selDisc && !empty($d['active']));
    if ($disc && $cartTotal >= (float)($disc['min_amount'] ?? 0)) {
        $discName = $disc['name'] . ' (' . (($disc['type'] ?? '') === 'percent' ? $disc['value'] . '%' : money($disc['value'])) . ')';
        $_SESSION['cart_disc_name'] = $discName;
        if (($disc['type'] ?? '') === 'percent') {
            $pct = max(0.0, min(100.0, (float)($disc['value'] ?? 0)));
            $discAmt = round($cartTotal * ($pct / 100), 2);
        } else {
            $discAmt = min((float)($disc['value'] ?? 0), $cartTotal);
        }
    } else {
        unset($_SESSION['cart_disc'], $_SESSION['cart_disc_name']);
        $selDisc = 0;
    }
}
$finalTotal = max(0.0, round($cartTotal - $discAmt, 2));
$cfg = getSettings();
$hasGstin = !empty($cfg['store_gst']);
$cgst = ($hasGstin && $cartGst > 0) ? round($cartGst / 2, 2) : 0.0;
$sgst = ($hasGstin && $cartGst > 0) ? round($cartGst - $cgst, 2) : 0.0;

// Selected customer + outstanding due balance
$selCust = null;
$custDue = 0.0;
if (!empty($_SESSION['cart_cust'])) {
    $selCust = $db->findOne('customers', fn($c) => (int)$c['id'] === (int)$_SESSION['cart_cust']);
    if ($selCust) {
        foreach ($db->find('sales', fn($s) => (int)($s['customer_id'] ?? 0) === (int)$selCust['id'] && (float)($s['due_amount'] ?? 0) > 0) as $ds) {
            $custDue += (float)$ds['due_amount'];
        }
    }
}

adminHeader('New Sale / POS', 'sales');
?>
<div class="page-hdr">
  <div>
    <div class="page-title">New Sale &mdash; POS</div>
    <div class="page-sub"><?= date('d M Y, h:i A') ?> &nbsp;|&nbsp; <span class="text-muted">Shortcuts: <kbd>F2</kbd> Medicine, <kbd>F4</kbd> Customer, <kbd>F6</kbd> Discount, <kbd>F8</kbd> Payment, <kbd>F9</kbd> Checkout</span></div>
  </div>
  <?php if (!empty($_SESSION['cart'])): ?>
    <span class="chip chip-blue"><?= count($_SESSION['cart']) ?> line(s) in cart</span>
  <?php endif; ?>
</div>

<div class="pos-grid">
<div>
  <!-- Customer Selection -->
  <div class="card mb-2">
    <div class="card-hdr"><div class="card-title">Customer <kbd style="font-size:.68rem;margin-left:6px">F4</kbd></div></div>
    <div class="card-body">
      <form method="POST" action="index.php?p=cart_setcust" id="custSelectForm" class="flex gap-2 flex-wrap items-end">
        <?= csrfField() ?>
        <div class="form-group" style="flex:1;min-width:180px;margin:0">
          <label for="customer_id" class="visually-hidden">Customer</label>
          <select class="form-control" name="customer_id" id="customer_id" data-searchable data-placeholder="Select customer (Walk-in)" onchange="this.form.submit()">
            <option value="">Walk-in Customer</option>
            <?php foreach ($customers as $c):
              $cSearch = trim(($c['name'] ?? '') . ' ' . ($c['phone'] ?? '') . ' #' . (int)$c['id']);
            ?>
              <option value="<?= (int)$c['id'] ?>" data-search="<?= e($cSearch) ?>" <?= ($_SESSION['cart_cust'] ?? '') == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?> — <?= e($c['phone'] ?: ('#' . (int)$c['id'])) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="btn btn-ghost pos-set-btn">Set</button>
      </form>
      <?php if ($selCust): ?>
        <div class="alert alert-info mt-1" style="padding:6px 10px;font-size:.8rem">
          <span class="alert-body">
            Customer: <strong><?= e($selCust['name']) ?></strong><?= !empty($selCust['phone']) ? ' — ' . e($selCust['phone']) : '' ?>
            <?php if ($custDue > 0): ?>
              &nbsp;|&nbsp; <strong style="color:var(--red)">Outstanding Due: <?= money($custDue) ?></strong>
            <?php endif; ?>
          </span>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Add Medicine to Cart -->
  <div class="card">
    <div class="card-hdr"><div class="card-title">Add Medicine to Cart</div></div>
    <div class="card-body">
      <form method="POST" action="index.php?p=cart_add" id="addCartForm">
        <?= csrfField() ?>
        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label" for="medicine_id">Medicine <kbd style="font-size:.66rem">F2</kbd></label>
            <select class="form-control" name="medicine_id" id="medicine_id" onchange="loadBatches()" required data-searchable data-placeholder="Search name, generic, composition or barcode">
              <option value="">— Select —</option>
              <?php foreach ($medicines as $m):
                $mSearch = trim(implode(' ', array_filter([$m['name'] ?? '', $m['generic_name'] ?? '', $m['composition'] ?? '', $m['strength'] ?? '', $m['company'] ?? '', $m['barcode'] ?? ''])));
                $mLabel  = $m['name'] . (!empty($m['strength']) ? ' (' . $m['strength'] . ')' : '');
              ?>
                <option value="<?= (int)$m['id'] ?>" data-search="<?= e($mSearch) ?>"><?= e($mLabel) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="batch_id">Batch (FEFO)</label>
            <select class="form-control" name="batch_id" id="batch_id" onchange="updateBatchInfo()" required data-searchable data-placeholder="Select batch">
              <option value="">Select medicine first</option>
            </select>
          </div>
        </div>

        <div class="pos-batch-info" aria-live="polite">
          <div><span class="text-muted">Batch:</span> <strong id="batch_display">—</strong></div>
          <div><span class="text-muted">Expiry:</span> <strong id="expiry_display">—</strong> <span id="exp_warn_badge" class="chip chip-orange" style="display:none;font-size:.65rem;padding:1px 5px">Expiring Soon</span></div>
          <div><span class="text-muted">Stock:</span> <strong id="stock_display">—</strong></div>
          <div><span class="text-muted">MRP:</span> <strong id="mrp_display">—</strong></div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label" for="qty">Quantity</label>
            <input class="form-control" type="number" name="qty" id="qty" min="1" step="1" value="1" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="discount_id">Discount (whole sale) <kbd style="font-size:.66rem">F6</kbd></label>
            <div class="flex gap-1">
              <select class="form-control" name="discount_id" id="discount_id">
                <option value="">No Discount</option>
                <?php foreach ($discounts as $d): ?>
                  <option value="<?= (int)$d['id'] ?>" <?= $selDisc === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?> (<?= ($d['type'] ?? '') === 'percent' ? $d['value'] . '%' : money($d['value']) ?>)</option>
                <?php endforeach; ?>
              </select>
              <?php if ($selDisc): ?>
                <a href="index.php?p=sales&amp;clear_disc=1" class="btn btn-ghost btn-sm pos-inline-btn">Clear</a>
              <?php endif; ?>
            </div>
            <?php if ($discAmt > 0): ?><div class="form-hint" style="color:var(--green)">Discount applied: -<?= money($discAmt) ?></div><?php endif; ?>
          </div>
        </div>

        <div class="pos-add-actions">
          <button type="submit" class="btn btn-primary pos-add-btn" id="addCartBtn">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            <span class="btn-lbl">Add to Cart</span>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Cart & Checkout -->
<div class="pos-cart-sticky">
<div class="card">
  <div class="card-hdr">
    <div class="card-title">Cart<?= !empty($_SESSION['cart']) ? ' (' . count($_SESSION['cart']) . ')' : '' ?></div>
    <?php if (!empty($_SESSION['cart'])): ?>
      <form method="POST" action="index.php?p=cart_clear" style="display:inline">
        <?= csrfField() ?>
        <button type="submit" class="btn btn-danger btn-sm" data-confirm="Clear all items from cart?">Clear</button>
      </form>
    <?php endif; ?>
  </div>

  <?php if (empty($_SESSION['cart'])): ?>
    <div class="pos-empty-cart">
      <div class="pos-empty-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
      </div>
      <p class="pos-empty-title">Your cart is empty</p>
      <p class="pos-empty-sub">Select a medicine and batch on the left to add items.</p>
    </div>
  <?php else: ?>
    <?php foreach ($_SESSION['cart'] as $i => $item):
      $med   = $medMapS[$item['medicine_id'] ?? 0] ?? null;
      $gPct  = (float)($item['gst_pct'] ?? $med['gst_percent'] ?? 18);
      $line  = (float)($item['price'] ?? 0);
      $taxB  = round($line / (1 + $gPct / 100), 2);
      $taxA  = round($line - $taxB, 2);
      $expS  = !empty($item['expiry_date']) ? dateF($item['expiry_date']) : '';
    ?>
    <div class="cart-row" style="align-items:flex-start;gap:8px">
      <div style="flex:1;min-width:0">
        <div class="cart-name truncate"><?= e($item['name']) ?></div>
        <div class="cart-sub">
          B: <?= e($item['batch']) ?><?= $expS ? ' | Exp: ' . e($expS) : '' ?> | <?= money($item['mrp'] ?? 0) ?> &times; <?= (int)$item['qty'] ?>
        </div>
        <div class="text-xs text-muted">Taxable <?= money($taxB) ?> + GST <?= $gPct ?>% (<?= money($taxA) ?>)</div>
      </div>
      <div class="pos-qty-ctrl">
        <form method="POST" action="index.php?p=cart_update" style="display:inline"><?= csrfField() ?><input type="hidden" name="idx" value="<?= $i ?>"><input type="hidden" name="delta" value="-1"><button type="submit" class="btn btn-ghost btn-sm pos-qty-btn" aria-label="Decrease quantity">&minus;</button></form>
        <span class="fw-600 text-sm" style="min-width:20px;text-align:center"><?= (int)$item['qty'] ?></span>
        <form method="POST" action="index.php?p=cart_update" style="display:inline"><?= csrfField() ?><input type="hidden" name="idx" value="<?= $i ?>"><input type="hidden" name="delta" value="1"><button type="submit" class="btn btn-ghost btn-sm pos-qty-btn" aria-label="Increase quantity">+</button></form>
      </div>
      <div class="tr" style="min-width:68px">
        <div class="fw-600 text-sm" style="white-space:nowrap"><?= money($line) ?></div>
        <form method="POST" action="index.php?p=cart_remove" style="display:inline"><?= csrfField() ?><input type="hidden" name="idx" value="<?= $i ?>"><button type="submit" class="btn btn-danger btn-sm" style="padding:2px 6px;font-size:.68rem;margin-top:3px" aria-label="Remove <?= e($item['name']) ?>">Remove</button></form>
      </div>
    </div>
    <?php endforeach; ?>

    <div class="cart-tots">
      <div class="cart-tot-row"><span>Taxable Amount</span><span><?= money($cartSub) ?></span></div>
      <?php if ($hasGstin && $cartGst > 0): ?>
        <div class="cart-tot-row text-xs text-muted"><span>CGST / SGST</span><span><?= money($cgst) ?> / <?= money($sgst) ?></span></div>
      <?php endif; ?>
      <div class="cart-tot-row"><span>Total GST</span><span><?= money($cartGst) ?></span></div>
      <?php if ($discAmt > 0): ?>
        <div class="cart-tot-row" style="color:var(--green)"><span>Discount</span><span>-<?= money($discAmt) ?></span></div>
      <?php endif; ?>
      <div class="cart-tot-row grand"><span>Grand Total</span><span id="posGrandVal" data-grand="<?= number_format($finalTotal, 2, '.', '') ?>"><?= money($finalTotal) ?></span></div>
    </div>

    <div style="padding:12px">
      <form method="POST" action="index.php?p=finalize" id="checkoutForm">
        <?= csrfField() ?>
        <input type="hidden" name="discount_id" value="<?= $selDisc ?>">
        <div class="form-group">
          <label class="form-label" for="payment_method">Payment Method <kbd style="font-size:.66rem">F8</kbd></label>
          <select class="form-control" name="payment_method" id="payment_method" onchange="togglePayment();updatePayPreview();">
            <option value="cash">Cash</option>
            <option value="upi">UPI</option>
            <option value="cheque">Cheque</option>
            <option value="card">Card</option>
            <option value="credit">Credit (Pay Later)</option>
          </select>
        </div>
        <div id="pay_upi" class="pay-detail" style="display:none">
          <div class="form-group"><label class="form-label" for="upi_ref">UPI Reference Number</label><input class="form-control" type="text" name="upi_ref" id="upi_ref" placeholder="UPI transaction ID"></div>
        </div>
        <div id="pay_cheque" class="pay-detail" style="display:none">
          <div class="form-row-2">
            <div class="form-group"><label class="form-label" for="cheque_no">Cheque Number</label><input class="form-control" type="text" name="cheque_no" id="cheque_no" placeholder="Cheque No."></div>
            <div class="form-group"><label class="form-label" for="cheque_bank">Bank Name</label><input class="form-control" type="text" name="cheque_bank" id="cheque_bank" placeholder="Bank"></div>
          </div>
          <div class="form-group"><label class="form-label" for="cheque_date">Cheque Date</label><input class="form-control" type="date" name="cheque_date" id="cheque_date"></div>
        </div>
        <div class="form-group">
          <label class="form-label" for="paid_amount">Amount Paid (blank = full; 0 or partial for Credit)</label>
          <input class="form-control" type="number" step="0.01" min="0" max="<?= number_format($finalTotal, 2, '.', '') ?>" name="paid_amount" id="paid_amount" placeholder="<?= number_format($finalTotal, 2, '.', '') ?>" oninput="updatePayPreview()">
          <div class="form-hint" id="payPreviewHint">Payable now: <strong><?= money($finalTotal) ?></strong></div>
        </div>
        <button type="submit" class="btn btn-primary btn-block pos-checkout-btn" id="checkoutBtn">
          <span class="btn-lbl">Generate Invoice</span> <kbd style="font-size:.66rem;margin-left:6px;opacity:.85">F9</kbd>
        </button>
      </form>
    </div>
  <?php endif; ?>
</div>
</div>
</div>

<script>
function updatePayPreview() {
  var grandEl = document.getElementById('posGrandVal');
  var paidEl  = document.getElementById('paid_amount');
  var pmEl    = document.getElementById('payment_method');
  var hint    = document.getElementById('payPreviewHint');
  if (!grandEl || !hint) return;
  var grand = parseFloat(grandEl.dataset.grand || '0');
  var raw   = paidEl ? paidEl.value.trim() : '';
  var paid  = raw !== '' ? Math.max(0, Math.min(grand, parseFloat(raw) || 0)) : ((pmEl && pmEl.value === 'credit') ? 0 : grand);
  var due   = Math.max(0, grand - paid);
  hint.innerHTML = 'Paid: <strong>\u20b9' + paid.toFixed(2) + '</strong>' + (due > 0 ? ' | <span style="color:var(--red)">Due: <strong>\u20b9' + due.toFixed(2) + '</strong></span>' : '');
}
document.addEventListener('DOMContentLoaded', function () {
  var addForm = document.getElementById('addCartForm');
  var addBtn  = document.getElementById('addCartBtn');
  if (addForm && addBtn) {
    addForm.addEventListener('submit', function () {
      addBtn.disabled = true;
      var lbl = addBtn.querySelector('.btn-lbl');
      if (lbl) lbl.textContent = 'Adding\u2026';
    });
  }
  var coForm = document.getElementById('checkoutForm');
  var coBtn  = document.getElementById('checkoutBtn');
  if (coForm && coBtn) {
    coForm.addEventListener('submit', function () {
      coBtn.disabled = true;
      var lbl = coBtn.querySelector('.btn-lbl');
      if (lbl) lbl.textContent = 'Processing\u2026';
    });
  }
  updatePayPreview();
});
</script>
<?php adminFooter(); ?>
