<?php
/**
 * Shared Enterprise Pharmacy Tax Invoice / Thermal Receipt Document
 * Expects $invDoc array populated by invoice.php or view_invoice.php.
 */
if (!isset($invDoc) || !is_array($invDoc)) return;

$cfg      = $invDoc['cfg'];
$currency = $invDoc['currency'];
$saleId   = (int)$invDoc['sale_id'];
$invNoStr = invNo($saleId);
$storeName = $cfg['store_name'] ?? APP_NAME;
$initials = '';
foreach (preg_split('/\s+/', trim($storeName)) as $w) {
    if ($w !== '') $initials .= strtoupper(mb_substr($w, 0, 1));
    if (mb_strlen($initials) >= 2) break;
}
if ($initials === '') $initials = 'Rx';

$isThermal = !empty($invDoc['thermal']);
$pSt       = strtoupper((string)($invDoc['payment_status'] ?? 'paid'));
$pBadgeCls = $pSt === 'PAID' ? 'inv-status-paid' : ($pSt === 'PARTIAL' ? 'inv-status-partial' : 'inv-status-due');
$grand     = (float)$invDoc['grand'];
$paidAmt   = $invDoc['paid_amount'];
$dueAmt    = (float)$invDoc['due_amount'];
if ($paidAmt === null) {
    $paidAmt = $pSt === 'PAID' ? $grand : max(0.0, $grand - $dueAmt);
} else {
    $paidAmt = (float)$paidAmt;
}

$totalTaxable = (float)$invDoc['total_taxable'];
$totalGst     = (float)$invDoc['total_gst'];
$subtotalIncl = round($totalTaxable + $totalGst, 2);
$discAmt      = (float)$invDoc['disc_amt'];
$hasGstin     = !empty($cfg['store_gst']);
$cgst         = $hasGstin && $totalGst > 0 ? round($totalGst / 2, 2) : 0.0;
$sgst         = $hasGstin && $totalGst > 0 ? round($totalGst - $cgst, 2) : 0.0;

$termsText = trim((string)($cfg['invoice_terms'] ?? ''));
?>
<div class="inv-wrap <?= $isThermal ? 'inv-thermal' : 'inv-a5' ?>">
  <!-- INVOICE HEADER -->
  <header class="inv-doc-hdr">
    <div class="inv-brand-col">
      <div class="inv-brand-row">
        <?php if (!empty($cfg['store_logo'])): ?>
          <img src="<?= e($cfg['store_logo']) ?>" alt="<?= e($storeName) ?> logo" class="inv-logo-img">
        <?php else: ?>
          <div class="inv-logo-mark" aria-hidden="true">
            <svg viewBox="0 0 36 36" width="36" height="36" fill="none">
              <rect width="36" height="36" rx="8" fill="#F8FAFC"/>
              <rect x="0.75" y="0.75" width="34.5" height="34.5" rx="7.25" stroke="#E5E7EB" stroke-width="1.5"/>
              <path d="M18 10v16M10 18h16" stroke="#1688D4" stroke-width="2.6" stroke-linecap="round"/>
            </svg>
          </div>
        <?php endif; ?>
        <div>
          <h1 class="inv-store-name"><?= e($storeName) ?></h1>
          <?php if (!empty($cfg['store_address'])): ?><p class="inv-store-line"><?= e($cfg['store_address']) ?></p><?php endif; ?>
          <p class="inv-store-line">
            <?php if (!empty($cfg['store_phone'])): ?>Tel: <?= e($cfg['store_phone']) ?><?php endif; ?>
            <?php if (!empty($cfg['store_phone']) && !empty($cfg['store_email'])): ?> &nbsp;|&nbsp; <?php endif; ?>
            <?php if (!empty($cfg['store_email'])): ?>Email: <?= e($cfg['store_email']) ?><?php endif; ?>
          </p>
          <?php if (!empty($cfg['store_website'])): ?><p class="inv-store-line">Web: <?= e($cfg['store_website']) ?></p><?php endif; ?>
        </div>
      </div>
      <?php if (!empty($cfg['store_gst']) || !empty($cfg['store_dl'])): ?>
      <div class="inv-reg-row">
        <?php if (!empty($cfg['store_gst'])): ?><span class="inv-reg-pill"><strong>GSTIN:</strong> <?= e($cfg['store_gst']) ?></span><?php endif; ?>
        <?php if (!empty($cfg['store_dl'])): ?><span class="inv-reg-pill"><strong>DL No:</strong> <?= e($cfg['store_dl']) ?></span><?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <div class="inv-meta-col">
      <div class="inv-doc-type">TAX INVOICE</div>
      <dl class="inv-meta-list">
        <div><dt>Invoice No</dt><dd><?= e($invNoStr) ?></dd></div>
        <div><dt>Date</dt><dd><?= dateF($invDoc['date'] ?? '') ?></dd></div>
        <div><dt>Time</dt><dd><?= e($invDoc['time'] ?? '') ?></dd></div>
        <div><dt>Status</dt><dd><span class="inv-status-badge <?= $pBadgeCls ?>"><?= e($pSt) ?></span></dd></div>
        <?php if (($invDoc['payment_method'] ?? '') === 'upi' && !empty($invDoc['upi_ref'])): ?>
          <div><dt>UPI Ref</dt><dd class="mono"><?= e($invDoc['upi_ref']) ?></dd></div>
        <?php elseif (($invDoc['payment_method'] ?? '') === 'cheque' && !empty($invDoc['cheque_no'])): ?>
          <div><dt>Cheque</dt><dd class="mono"><?= e($invDoc['cheque_no']) ?></dd></div>
        <?php endif; ?>
      </dl>
    </div>
  </header>

  <div class="inv-doc-body">
    <!-- CUSTOMER & PAYMENT GRID -->
    <section class="inv-info-grid">
      <div class="inv-info-box">
        <div class="inv-info-label">Bill To</div>
        <?php if (!empty($invDoc['customer'])): $cust = $invDoc['customer']; ?>
          <div class="inv-info-primary"><?= e($cust['name'] ?? '') ?></div>
          <?php if (!empty($cust['id'])): ?><div class="inv-info-line">Customer ID: <span class="mono">#<?= (int)$cust['id'] ?></span></div><?php endif; ?>
          <?php if (!empty($cust['phone'])): ?><div class="inv-info-line">Phone: <?= e($cust['phone']) ?></div><?php endif; ?>
          <?php if (!empty($cust['email'])): ?><div class="inv-info-line">Email: <?= e($cust['email']) ?></div><?php endif; ?>
          <?php if (!empty($cust['address'])): ?><div class="inv-info-line"><?= e($cust['address']) ?></div><?php endif; ?>
        <?php else: ?>
          <div class="inv-info-primary">Walk-in Customer</div>
          <div class="inv-info-line">Retail / OTC Sale</div>
        <?php endif; ?>
      </div>

      <div class="inv-info-box inv-info-pay">
        <div class="inv-info-label">Payment Details</div>
        <?php $pmRaw = strtolower((string)($invDoc['payment_method'] ?? 'cash')); $pmLabel = $pmRaw === 'upi' ? 'UPI' : ucfirst($pmRaw); ?>
        <div class="inv-pay-row"><span>Method</span><strong><?= e($pmLabel) ?></strong></div>
        <div class="inv-pay-row"><span>Status</span><span class="inv-status-badge <?= $pBadgeCls ?>"><?= e($pSt) ?></span></div>
        <div class="inv-pay-row"><span>Paid Amount</span><strong><?= $currency ?><?= number_format($paidAmt, 2) ?></strong></div>
        <?php if ($dueAmt > 0): ?>
          <div class="inv-pay-row inv-pay-due"><span>Balance Due</span><strong><?= $currency ?><?= number_format($dueAmt, 2) ?></strong></div>
        <?php endif; ?>
        <?php if (($invDoc['payment_method'] ?? '') === 'cheque' && !empty($invDoc['cheque_bank'])): ?>
          <div class="inv-info-line" style="margin-top:4px">Bank: <?= e($invDoc['cheque_bank']) ?><?= !empty($invDoc['cheque_date']) ? ' (' . dateF($invDoc['cheque_date']) . ')' : '' ?></div>
        <?php endif; ?>
      </div>
    </section>

    <!-- ITEMS TABLE (Optimized for A5 Portrait) -->
    <div class="inv-table-wrap">
      <table class="inv-table">
        <thead>
          <tr>
            <th class="col-idx">#</th>
            <th class="col-med">Medicine Name</th>
            <th class="col-batch">Batch</th>
            <th class="col-qty tc">Qty</th>
            <th class="col-num tr">Unit Price</th>
            <th class="col-gst tr">GST %</th>
            <th class="col-num col-gst-amt tr">Tax Amt</th>
            <th class="col-num tr">Line Total</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($invDoc['items'] as $idx => $row): ?>
          <tr>
            <td class="col-idx"><?= $idx + 1 ?></td>
            <td class="col-med">
              <div class="inv-med-name"><?= e($row['name']) ?></div>
              <?php if (!empty($row['generic']) || !empty($row['hsn']) || !empty($row['expiry'])): ?>
                <div class="inv-med-meta">
                  <?= !empty($row['generic']) ? e($row['generic']) : '' ?>
                  <?= (!empty($row['generic']) && !empty($row['hsn'])) ? ' &middot; ' : '' ?>
                  <?= !empty($row['hsn']) ? 'HSN: ' . e($row['hsn']) : '' ?>
                  <?= ((!empty($row['generic']) || !empty($row['hsn'])) && !empty($row['expiry'])) ? ' &middot; ' : '' ?>
                  <?= !empty($row['expiry']) ? 'Exp: ' . dateF($row['expiry']) : '' ?>
                </div>
              <?php endif; ?>
            </td>
            <td class="col-batch mono"><?= e($row['batch_no'] ?: '—') ?></td>
            <td class="col-qty tc"><?= (int)$row['qty'] ?></td>
            <td class="col-num tr"><?= $currency ?><?= number_format((float)$row['mrp'], 2) ?></td>
            <td class="col-gst tr"><?= number_format((float)$row['gst_pct'], 2) == (float)$row['gst_pct'] && floor((float)$row['gst_pct']) == (float)$row['gst_pct'] ? (int)$row['gst_pct'] : number_format((float)$row['gst_pct'], 2) ?>%</td>
            <td class="col-num col-gst-amt tr"><?= $currency ?><?= number_format((float)$row['gst_amt'], 2) ?></td>
            <td class="col-num tr fw-600"><?= $currency ?><?= number_format((float)$row['total'], 2) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- TOTALS + TERMS -->
    <section class="inv-summary-grid">
      <div class="inv-notes-col">
        <div class="inv-words-box">
          <span class="inv-words-lbl">Amount in Words</span>
          <span class="inv-words-val"><?= e(amountInWords($grand)) ?> only</span>
        </div>

        <div class="inv-terms-box">
          <div class="inv-terms-title">Terms &amp; Conditions</div>
          <?php if ($termsText !== ''): ?>
            <div class="inv-terms-body"><?= nl2br(e($termsText)) ?></div>
          <?php else: ?>
            <ol class="inv-terms-list">
              <li>Please verify medicine name, batch number, and expiry date before leaving the counter.</li>
              <li>Returns or exchanges are subject to store policy and applicable regulations.</li>
              <li>For billing queries, contact <?= e($cfg['store_phone'] ?? storeEmail()) ?>.</li>
            </ol>
          <?php endif; ?>
        </div>
      </div>

      <div class="inv-tot-card">
        <div class="inv-tot-line"><span>Subtotal (Incl. GST)</span><span><?= $currency ?><?= number_format($subtotalIncl, 2) ?></span></div>
        <?php if ($discAmt > 0): ?>
          <div class="inv-tot-line inv-tot-disc"><span>Discount<?= !empty($invDoc['disc_name']) ? ' (' . e($invDoc['disc_name']) . ')' : '' ?></span><span>-<?= $currency ?><?= number_format($discAmt, 2) ?></span></div>
        <?php endif; ?>
        <div class="inv-tot-line"><span>Taxable Amount</span><span><?= $currency ?><?= number_format($totalTaxable, 2) ?></span></div>
        <?php if ($hasGstin && $totalGst > 0): ?>
          <div class="inv-tot-line inv-tot-sub"><span>CGST</span><span><?= $currency ?><?= number_format($cgst, 2) ?></span></div>
          <div class="inv-tot-line inv-tot-sub"><span>SGST</span><span><?= $currency ?><?= number_format($sgst, 2) ?></span></div>
        <?php endif; ?>
        <div class="inv-tot-line"><span>Total GST</span><span><?= $currency ?><?= number_format($totalGst, 2) ?></span></div>
        <div class="inv-tot-grand"><span>Grand Total</span><span><?= $currency ?><?= number_format($grand, 2) ?></span></div>
        <div class="inv-tot-line inv-tot-paid"><span>Paid Amount</span><span><?= $currency ?><?= number_format($paidAmt, 2) ?></span></div>
        <?php if ($dueAmt > 0): ?>
          <div class="inv-tot-line inv-tot-due"><span>Balance Due</span><span><?= $currency ?><?= number_format($dueAmt, 2) ?></span></div>
        <?php endif; ?>
      </div>
    </section>

    <!-- FOOTER -->
    <footer class="inv-doc-footer">
      <div class="inv-foot-center">
        <div class="inv-foot-thanks">Thank you for choosing <?= e($storeName) ?>. Wishing you good health.</div>
        <div class="inv-foot-notice">
          This is a computer-generated tax invoice.
          <?php if (!empty($cfg['store_phone'])): ?> &middot; <?= e($cfg['store_phone']) ?><?php endif; ?>
          <?php if (!empty($cfg['store_website'])): ?> &middot; <?= e($cfg['store_website']) ?><?php endif; ?>
        </div>
      </div>
      <div class="inv-foot-sign">
        <div class="inv-sign-line"></div>
        <div class="inv-sign-lbl">Authorized Signatory</div>
      </div>
    </footer>
  </div>
</div>
