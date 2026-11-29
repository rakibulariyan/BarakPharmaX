<?php
/**
 * BarakMediQ - Secure Expense Receipt Server
 * Enforces expenses.view permission and serves files outside webroot execution.
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
requireExpensePerm('expenses.view');

$attId = getInt('id', 0);
if ($attId <= 0 || !($db instanceof MySQLDB)) {
    http_response_code(400);
    exit('Invalid attachment request.');
}

$stmt = $db->pdo()->prepare("SELECT original_name, stored_name, mime_type FROM expense_attachments WHERE id = ?");
$stmt->execute([$attId]);
$att = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$att) {
    http_response_code(404);
    exit('Receipt not found.');
}

$fname = basename((string)$att['stored_name']);
if (!preg_match('/^[a-zA-Z0-9_\-\.]+$/', $fname)) {
    http_response_code(400);
    exit('Invalid file name.');
}

$path = DATA_DIR . '/uploads/expenses/' . $fname;
if (!is_file($path)) {
    http_response_code(404);
    exit('Receipt file missing from storage.');
}

$origSafe = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', (string)$att['original_name']);
header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $att['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . $origSafe . '"');
header('Cache-Control: private, max-age=3600');
readfile($path);
exit;
