<?php
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
requireStaff();
header('Content-Type: text/html; charset=utf-8');

$mid = getInt('mid');
$today = date('Y-m-d');
if (!$mid) {
    echo '<option value="">Select medicine first</option>';
    exit;
}

$med = $db->findOne('medicines', fn($m) => (int)$m['id'] === $mid);
if (!$med || ($med['status'] ?? 'active') !== 'active') {
    echo '<option value="" disabled selected>Medicine is inactive or unavailable.</option>';
    exit;
}

$batches = $db->find('batches', fn($b) =>
    (int)($b['medicine_id'] ?? 0) === (int)$mid &&
    (int)($b['quantity'] ?? 0) > 0 &&
    ($b['expiry_date'] ?? '') >= $today
);

// FEFO: earliest expiry first
usort($batches, fn($a, $b) => strcmp($a['expiry_date'] ?? '9999-12-31', $b['expiry_date'] ?? '9999-12-31'));

if (empty($batches)) {
    echo '<option value="" disabled selected>No available stock for this medicine.</option>';
    exit;
}

$cfg = getSettings();
$expWarnDays = max(1, (int)($cfg['expiry_days'] ?? 90));
$warnCutoff  = date('Y-m-d', strtotime("+{$expWarnDays} days"));
$curr = currencySymbol();

foreach ($batches as $i => $b) {
    $expRaw  = (string)($b['expiry_date'] ?? '');
    $expFmt  = $expRaw !== '' ? date('m/Y', strtotime($expRaw)) : 'N/A';
    $expFull = $expRaw !== '' ? dateF($expRaw) : '—';
    $nearExp = ($expRaw !== '' && $expRaw <= $warnCutoff) ? '1' : '0';
    $tag     = $nearExp === '1' ? ' [EXPIRING SOON]' : '';
    $selAttr = $i === 0 ? ' selected' : '';
    printf(
        '<option value="%d" data-stock="%d" data-mrp="%.2f" data-expiry="%s" data-batch="%s" data-expiring-soon="%s"%s>%s | Exp: %s | Stock: %d | %s%.2f%s</option>',
        (int)$b['id'],
        (int)$b['quantity'],
        (float)$b['mrp'],
        e($expFull),
        e($b['batch_no'] ?? ''),
        $nearExp,
        $selAttr,
        e($b['batch_no'] ?? ''),
        e($expFmt),
        (int)$b['quantity'],
        $curr,
        (float)$b['mrp'],
        $tag
    );
}
