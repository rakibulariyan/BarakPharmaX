<?php
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT.'/config/app.php'; require_once ROOT.'/views/layout_admin.php'; requireStaff();
if(!isset($_SESSION['cart'])) $_SESSION['cart']=[];
$medicines=$db->find('medicines',fn($m)=>($m['status']??'active')==='active'); usort($medicines,fn($a,$b)=>strcasecmp($a['name'],$b['name']));
$customers=$db->table('customers'); usort($customers,fn($a,$b)=>strcasecmp($a['name'],$b['name']));
$discounts=$db->find('discounts',fn($d)=>($d['active']??false));
// Calculate cart totals using per-medicine GST
$cartSub=0; $cartGst=0;
$medMapS=[]; foreach($db->table('medicines') as $m) $medMapS[$m['id']]=$m;
foreach($_SESSION['cart'] as $ci){
    $med=$medMapS[$ci['medicine_id']??0]??null;
    $gPct=(float)($med['gst_percent']??18);
    $inclAmt=(float)$ci['price']; // MRP×qty, GST inclusive
    $base=round($inclAmt/(1+$gPct/100),2);
    $cartSub += $base;
    $cartGst += round($inclAmt-$base,2);
}
$cartSub=round($cartSub,2); $cartGst=round($cartGst,2);
// cartTotal = sum of inclusive prices (what customer pays)
$cartTotal=0; foreach($_SESSION['cart'] as $ci) $cartTotal+=(float)$ci['price']; $cartTotal=round($cartTotal,2);
// Persist discount in session
if(getInt('discount_id')!==0)$_SESSION['cart_disc']=getInt('discount_id');
if(getInt('clear_disc')===1){unset($_SESSION['cart_disc']);unset($_SESSION['cart_disc_name']);}
$selDisc=$_SESSION['cart_disc']??0;
$discAmt=0;
if($selDisc){
    $disc=$db->findOne('discounts',fn($d)=>$d['id']===$selDisc&&($d['active']??false));
    if($disc){
        $discName=$disc['name'].' ('.($disc['type']==='percent'?$disc['value'].'%':money($disc['value'])).')';
        $_SESSION['cart_disc_name']=$discName;
        if(($disc['type']??'')==='percent') $discAmt=round($cartTotal*($disc['value']/100),2);
        else $discAmt=min((float)$disc['value'],$cartTotal);
    }else{unset($_SESSION['cart_disc']);}
}
$finalTotal=max(0,$cartTotal-$discAmt);
adminHeader('New Sale / POS','sales');
?>
<div class="page-hdr"><div><div class="page-title">New Sale &mdash; POS</div><div class="page-sub"><?=date('d M Y, h:i A')?> &nbsp;|&nbsp; <span class="text-muted">Shortcuts: <kbd>F2</kbd> Medicine, <kbd>F4</kbd> Customer, <kbd>F6</kbd> Discount, <kbd>F8</kbd> Payment, <kbd>F9</kbd> Checkout</span></div></div>
<?php if(!empty($_SESSION['cart'])):?><span class="chip chip-blue"><?=count($_SESSION['cart'])?> item(s) in cart</span><?php endif;?></div>

<div class="pos-grid">
<div>
  <!-- Customer -->
  <div class="card mb-2"><div class="card-hdr"><div class="card-title">Customer <kbd style="font-size:.68rem;margin-left:6px">F4</kbd></div></div><div class="card-body">
    <form method="POST" action="index.php?p=cart_setcust" class="flex gap-2 flex-wrap items-end">
      <?=csrfField()?>
      <div class="form-group" style="flex:1;min-width:180px;margin:0">
        <label for="customer_id" class="visually-hidden">Customer</label>
        <select class="form-control" name="customer_id" id="customer_id" data-searchable data-placeholder="Select customer (Walk-in)">
          <option value="">Walk-in Customer</option>
          <?php foreach($customers as $c):?><option value="<?=e($c['id'])?>" <?=($_SESSION['cart_cust']??'')==$c['id']?'selected':''?>><?=e($c['name'])?> — <?=e($c['phone'])?></option><?php endforeach;?>
        </select>
      </div>
      <button type="submit" class="btn btn-ghost pos-set-btn">Set</button>
    </form>
    <?php if(!empty($_SESSION['cart_cust'])): $cc=$db->findOne('customers',fn($c)=>$c['id']==$_SESSION['cart_cust']);?>
      <?php if($cc):?><div class="alert alert-info mt-1" style="padding:6px 10px;font-size:.8rem"><span class="alert-body">Customer: <strong><?=e($cc['name'])?></strong> — <?=e($cc['phone'])?></span></div><?php endif;?>
    <?php endif;?>
  </div></div>

  <!-- Add medicine -->
  <div class="card"><div class="card-hdr"><div class="card-title">Add Medicine to Cart</div></div><div class="card-body">
    <form method="POST" action="index.php?p=cart_add">
      <?=csrfField()?>
      <div class="form-row-2">
        <div class="form-group"><label class="form-label" for="medicine_id">Medicine <kbd style="font-size:.66rem">F2</kbd></label>
          <select class="form-control" name="medicine_id" id="medicine_id" onchange="loadBatches()" required data-searchable data-placeholder="Search or select medicine">
            <option value="">— Select —</option>
            <?php foreach($medicines as $m):?><option value="<?=e($m['id'])?>"><?=e($m['name'])?></option><?php endforeach;?>
          </select>
        </div>
        <div class="form-group"><label class="form-label" for="batch_id">Batch</label>
          <select class="form-control" name="batch_id" id="batch_id" onchange="updateBatchInfo()" required data-searchable data-placeholder="Select batch">
            <option value="">Select medicine first</option>
          </select>
        </div>
      </div>
      <div aria-live="polite" style="display:flex;gap:20px;padding:10px 14px;background:var(--g1);border-radius:var(--rl);margin-bottom:12px;font-size:.83rem">
        <div><span class="text-muted">Stock:</span> <strong id="stock_display">—</strong></div>
        <div><span class="text-muted">MRP:</span> <strong id="mrp_display">—</strong></div>
      </div>
      <div class="form-row-2">
        <div class="form-group"><label class="form-label" for="qty">Quantity</label><input class="form-control" type="number" name="qty" id="qty" min="1" value="1" required></div>
        <div class="form-group"><label class="form-label" for="discount_id">Discount (applies to whole sale) <kbd style="font-size:.66rem">F6</kbd></label>
          <div class="flex gap-1">
            <select class="form-control" name="discount_id" id="discount_id">
              <option value="">No Discount</option>
              <?php foreach($discounts as $d):?><option value="<?=e($d['id'])?>" <?=$selDisc==$d['id']?'selected':''?>><?=e($d['name'])?> (<?=($d['type']??'')==='percent'?$d['value'].'%':money($d['value'])?>)</option><?php endforeach;?>
            </select>
            <?php if($selDisc):?><a href="index.php?p=sales&clear_disc=1" class="btn btn-ghost btn-sm pos-inline-btn">Clear</a><?php endif;?>
          </div>
          <?php if($discAmt>0):?><div class="form-hint" style="color:var(--green)">Discount applied: -<?=money($discAmt)?></div><?php endif;?>
        </div>
      </div>
      <div class="pos-add-actions">
        <button type="submit" class="btn btn-primary pos-add-btn">
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Add to Cart
        </button>
      </div>
    </form>
  </div></div>
</div>

<!-- Cart -->
<div class="pos-cart-sticky">
<div class="card"><div class="card-hdr"><div class="card-title">Cart</div>
  <?php if(!empty($_SESSION['cart'])):?><form method="POST" action="index.php?p=cart_clear" style="display:inline"><?=csrfField()?><button type="submit" class="btn btn-danger btn-sm" data-confirm="Clear cart?">Clear</button></form><?php endif;?>
</div>
<?php if(empty($_SESSION['cart'])):?>
  <div class="pos-empty-cart">
    <div class="pos-empty-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
    </div>
    <p class="pos-empty-title">Cart is empty</p>
    <p class="pos-empty-sub">Select a medicine and batch on the left to add items.</p>
  </div>
<?php else:?>
  <?php foreach($_SESSION['cart'] as $i=>$item):?>
  <div class="cart-row">
    <div style="flex:1;min-width:0"><div class="cart-name truncate"><?=e($item['name'])?></div><div class="cart-sub">Batch <?=e($item['batch'])?> | Qty <?=$item['qty']?> <?=money($item['mrp']??0)?></div></div>
    <div class="fw-600 text-sm" style="white-space:nowrap"><?=money($item['price'])?></div>
    <form method="POST" action="index.php?p=cart_remove" style="display:inline;margin-left:4px"><?=csrfField()?><input type="hidden" name="idx" value="<?=$i?>"><button type="submit" class="btn btn-danger btn-sm" aria-label="Remove <?=e($item['name'])?>">Remove</button></form>
  </div>
  <?php endforeach;?>
  <div class="cart-tots">
    <div class="cart-tot-row"><span>Subtotal</span><span><?=money($cartSub)?></span></div>
    <div class="cart-tot-row"><span>GST</span><span><?=money($cartGst)?></span></div>
    <?php if($discAmt>0):?><div class="cart-tot-row" style="color:var(--green)"><span>Discount</span><span>-<?=money($discAmt)?></span></div><?php endif;?>
    <div class="cart-tot-row grand"><span>Total</span><span><?=money($finalTotal)?></span></div>
  </div>
  <div style="padding:12px">
    <form method="POST" action="index.php?p=finalize">
      <?=csrfField()?>
      <input type="hidden" name="discount_id" value="<?=$selDisc?>">
      <div class="form-group"><label class="form-label" for="payment_method">Payment Method <kbd style="font-size:.66rem">F8</kbd></label>
        <select class="form-control" name="payment_method" id="payment_method" onchange="togglePayment()">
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
      <div class="form-group"><label class="form-label" for="paid_amount">Amount Paid (leave blank for full; enter 0 or partial for Credit)</label>
        <input class="form-control" type="number" step="0.01" min="0" name="paid_amount" id="paid_amount" placeholder="<?=number_format($finalTotal,2,'.','')?>">
      </div>
      <button type="submit" class="btn btn-primary btn-block pos-checkout-btn">Generate Invoice <kbd style="font-size:.66rem;margin-left:6px;opacity:.85">F9</kbd></button>
    </form>
  </div>
<?php endif;?>
</div></div>
</div>
<script>
// Discount applied via cart_add form submission
</script>
<?php adminFooter();?>
