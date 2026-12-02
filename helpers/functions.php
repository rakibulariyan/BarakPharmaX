<?php
/**
 * BarakMediQ - Helper Functions
 * Developed by Rakibul Ariyan
 */

/* ── Output ── */
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
/**
 * Returns the currency HTML entity, robust against DB charset corruption.
 * Maps stored value → safe HTML entity. Handles: &#8377; INR ₹ ? ??? etc.
 */
function currencySymbol(): string {
    static $sym = null;
    if ($sym !== null) return $sym;
    $cfg = getSettings();
    $raw = $cfg['currency'] ?? '&#8377;';
    // Known safe HTML entities stored directly
    $knownEntities = ['&#8377;','$','&euro;','&pound;','&#165;','&#8364;'];
    if (in_array($raw, $knownEntities, true)) { $sym = $raw; return $sym; }
    // Safe ASCII codes (new system)
    $codeMap = ['INR'=>'&#8377;','USD'=>'$','EUR'=>'&euro;','GBP'=>'&pound;','JPY'=>'&#165;'];
    if (isset($codeMap[$raw])) { $sym = $codeMap[$raw]; return $sym; }
    // Detect raw UTF-8 rupee character ₹ (U+20B9) and common variants
    if ($raw === "â¹" || $raw === '₹') { $sym = '&#8377;'; return $sym; }
    if ($raw === '€') { $sym = '&euro;'; return $sym; }
    if ($raw === '£') { $sym = '&pound;'; return $sym; }
    // Anything that looks corrupted (contains '?', is empty, too long, non-ASCII junk)
    if ($raw === '' || $raw === '?' || $raw === '??' || $raw === '???' || strpos($raw,'?') !== false) {
        // Auto-repair: write &#8377; back to DB so future loads work
        global $db;
        if ($db) {
            try { $db->update('settings', fn($x) => true, ['currency' => '&#8377;']); } catch(Exception $e) {}
        }
        $sym = '&#8377;';
        return $sym;
    }
    // Fallback: return as-is if it looks like a short safe string
    $sym = strlen($raw) <= 8 ? $raw : '&#8377;';
    return $sym;
}
function money($v): string { return currencySymbol() . number_format((float)($v ?? 0), 2); }
function dateF(string $d): string { return $d ? date('d M Y', strtotime($d)) : '&mdash;'; }
function dateTimeF(string $d): string { return $d ? date('d M Y, h:i A', strtotime($d)) : '&mdash;'; }
function daysLeft(string $exp): int { return $exp ? (int)ceil((strtotime($exp) - time()) / 86400) : 0; }
function invNo(int $id): string { return 'DRX-' . date('Y') . '-' . str_pad($id, 5, '0', STR_PAD_LEFT); }
function poNo(int $id): string  { return 'PO-' . str_pad($id, 5, '0', STR_PAD_LEFT); }

/**
 * Build unambiguous display label for a medicine variant, e.g. "Paracetamol 500 mg Tablet".
 */
function medVariantLabel(array $m): string {
    $name = trim((string)($m['name'] ?? ''));
    $str  = trim((string)($m['strength'] ?? ''));
    $form = trim((string)($m['dosage_form'] ?? ''));
    $parts = [$name];
    if ($str !== '' && stripos($name, str_replace(' ', '', $str)) === false && stripos($name, $str) === false) {
        $parts[] = $str;
    }
    if ($form !== '' && stripos($name, $form) === false) {
        $parts[] = $form;
    }
    return implode(' ', array_filter($parts));
}

/**
 * Build full multi-field search string for POS & Purchase variant dropdowns.
 */
function medVariantSearchText(array $m): string {
    return trim(implode(' ', array_filter([
        $m['name'] ?? '',
        $m['generic_name'] ?? '',
        $m['composition'] ?? '',
        $m['strength'] ?? '',
        $m['dosage_form'] ?? '',
        $m['company'] ?? '',
        $m['barcode'] ?? '',
        $m['sku'] ?? '',
    ])));
}

function expiryChip(string $exp): string {
    if (!$exp) return '<span class="chip chip-gray">&mdash;</span>';
    $d = daysLeft($exp);
    if ($d < 0)   return '<span class="chip chip-red">Expired</span>';
    if ($d <= 30) return '<span class="chip chip-orange">' . dateF($exp) . '</span>';
    if ($d <= 90) return '<span class="chip chip-blue">' . dateF($exp) . '</span>';
    return '<span class="chip chip-green">' . dateF($exp) . '</span>';
}
function stockChip(int $qty): string {
    if ($qty === 0)    return '<span class="chip chip-red">Out of Stock</span>';
    if ($qty < LOW_QTY) return '<span class="chip chip-orange">Low: ' . $qty . '</span>';
    return '<span class="chip chip-green">' . $qty . ' units</span>';
}

/* ── Input ── */
function post(string $k, string $d = ''): string  { return trim((string)($_POST[$k] ?? $d)); }
function get(string $k,  string $d = ''): string  { return trim((string)($_GET[$k]  ?? $d)); }
function postInt(string $k, int $d = 0): int      { return max(0, (int)($_POST[$k] ?? $d)); }
function getInt(string $k,  int $d = 0): int      { return max(0, (int)($_GET[$k]  ?? $d)); }
function postFloat(string $k, float $d = 0): float { return max(0.0, (float)($_POST[$k] ?? $d)); }

/* ── Settings ── */
function getSettings(): array {
    global $db;
    static $cached = null;
    if ($cached === null) {
        $s = $db->findOne('settings', fn($x) => true);
        $cached = $s ?? [];
        if (!empty($cached['smtp_pass']) && str_starts_with((string)$cached['smtp_pass'], 'enc:v1:')) {
            $helper = ROOT . '/helpers/settings_helper.php';
            if (is_file($helper)) {
                require_once $helper;
                $cached['smtp_pass'] = bmqDecryptSecret((string)$cached['smtp_pass']);
            }
        }
    }
    return $cached;
}
function storeName(): string  { return getSettings()['store_name']  ?? APP_NAME; }
function storeEmail(): string { return getSettings()['store_email'] ?? ADMIN_EMAIL; }
function storeCurrency(): string { return currencySymbol(); }

/* ── Flash messages ── */
function setFlash(string $type, string $msg): void {
    startSession(); $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}
function getFlash(): ?array {
    startSession();
    if (!empty($_SESSION['flash'])) { $f = $_SESSION['flash']; unset($_SESSION['flash']); return $f; }
    return null;
}

/* ── Pagination ── */
function paginate(array $items, int $page, int $per = 25): array {
    $total = count($items); $pages = max(1, (int)ceil($total / $per));
    $page  = max(1, min($page, $pages));
    return ['items' => array_slice($items, ($page-1)*$per, $per), 'total'=>$total, 'pages'=>$pages, 'current'=>$page];
}
function pagerHtml(array $pag, string $baseUrl): string {
    $pages   = max(1, (int)($pag['pages'] ?? 1));
    $current = max(1, min($pages, (int)($pag['current'] ?? ($pag['page'] ?? 1))));
    if ($pages <= 1) return '';

    $sep = str_contains($baseUrl, '?') ? '&' : '?';
    $mkUrl = fn(int $p): string => $baseUrl . $sep . 'page=' . $p;

    $h = '<nav class="pager" aria-label="Pagination">';
    if ($current > 1) {
        $h .= '<a href="' . $mkUrl($current - 1) . '" class="pager-nav" aria-label="Previous page">&lsaquo; Previous</a>';
    } else {
        $h .= '<span class="pager-nav off" aria-disabled="true">&lsaquo; Previous</span>';
    }

    // Build compact window with ellipsis: [1] ... [c-1] [c] [c+1] ... [pages]
    $show = [1 => true, $pages => true];
    for ($i = max(1, $current - 1); $i <= min($pages, $current + 1); $i++) {
        $show[$i] = true;
    }
    if ($current <= 3) {
        for ($i = 1; $i <= min($pages, 4); $i++) $show[$i] = true;
    }
    if ($current >= $pages - 2) {
        for ($i = max(1, $pages - 3); $i <= $pages; $i++) $show[$i] = true;
    }
    ksort($show);

    $prev = 0;
    foreach (array_keys($show) as $p) {
        if ($prev > 0 && $p - $prev > 1) {
            $h .= '<span class="pager-ellipsis" aria-hidden="true">&hellip;</span>';
        }
        if ($p === $current) {
            $h .= '<span class="on" aria-current="page">' . $p . '</span>';
        } else {
            $h .= '<a href="' . $mkUrl($p) . '" aria-label="Page ' . $p . '">' . $p . '</a>';
        }
        $prev = $p;
    }

    if ($current < $pages) {
        $h .= '<a href="' . $mkUrl($current + 1) . '" class="pager-nav" aria-label="Next page">Next &rsaquo;</a>';
    } else {
        $h .= '<span class="pager-nav off" aria-disabled="true">Next &rsaquo;</span>';
    }
    return $h . '</nav>';
}

/* ── CSRF ── */
function csrfField(): string  { return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">'; }
function csrfToken(): string  { startSession(); if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verifyCsrf(): void   {
    startSession();
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf_token'] ?? '')) {
        http_response_code(403); die('Invalid security token. Please go back and try again.');
    }
}

/* ── Brute force ── */
function clientIp(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($ip && filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
    return '0.0.0.0';
}
function isLockedOut(string $context): bool {
    global $db;
    $ip    = clientIp();
    $since = date('Y-m-d H:i:s', time() - LOCKOUT_MIN * 60);
    $n     = $db->count('login_attempts', fn($a) => ($a['ip']??'') === $ip && ($a['context']??'') === $context && ($a['ts']??'') >= $since);
    return $n >= MAX_ATTEMPTS;
}
function recordAttempt(string $context): void {
    global $db;
    $db->insert('login_attempts', ['ip'=>clientIp(),'context'=>$context,'ts'=>date('Y-m-d H:i:s')]);
}
function clearAttempts(string $context): void {
    global $db;
    $ip = clientIp();
    $db->delete('login_attempts', fn($a) => ($a['ip']??'') === $ip && ($a['context']??'') === $context);
}

/* ── Sessions ── */
function startSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        if (headers_sent()) return;
        $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
                || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        $sp = session_save_path();
        if (empty($sp) || !is_writable($sp)) {
            $t = sys_get_temp_dir();
            if (is_writable($t)) session_save_path($t);
        }
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
    if (!empty($_SESSION['_last']) && (time() - $_SESSION['_last']) > SESSION_TTL) {
        $_SESSION = [];
        session_destroy();
        startSession();
        if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
        return;
    }
    $_SESSION['_last'] = time();
}

function requireAdmin(): void {
    startSession();
    if (empty($_SESSION['admin_id'])) { header('Location: index.php?p=login'); exit; }
    if (($_SESSION['admin_role'] ?? '') !== 'admin') {
        setFlash('danger', 'Admin access required.');
        header('Location: index.php?p=dashboard'); exit;
    }
}

function requireStaff(): void {
    startSession();
    if (empty($_SESSION['admin_id'])) { header('Location: index.php?p=login'); exit; }
    // Check staff page permissions
    if (($_SESSION['admin_role'] ?? '') === 'staff') {
        $p = get('p', '');
        if (!in_array($p, STAFF_ALLOWED_PAGES)) {
            setFlash('danger', 'You do not have permission to access this section.');
            header('Location: index.php?p=dashboard'); exit;
        }
    }
}

function requireSupplier(): void { startSession(); if (empty($_SESSION['supplier_id'])) { header('Location: index.php?p=sup_login'); exit; } }
function requireCustomer(): void { startSession(); if (empty($_SESSION['cust_id']))     { header('Location: index.php?p=cust_login');exit; } }

function isAdmin(): bool  { return ($_SESSION['admin_role'] ?? '') === 'admin'; }
function isStaff(): bool  { return ($_SESSION['admin_role'] ?? '') === 'staff'; }

define('EXPENSE_PERMISSIONS', [
    'expenses.view'              => 'View Expenses & Reports',
    'expenses.create'            => 'Create Expenses',
    'expenses.edit'              => 'Edit Draft/Pending Expenses',
    'expenses.delete'            => 'Cancel / Reverse Expenses',
    'expenses.approve'           => 'Approve / Reject Expenses',
    'expenses.record_payment'    => 'Record Expense Payments',
    'expenses.export'            => 'Export Expense Reports',
    'expenses.manage_categories' => 'Manage Expense Categories',
    'expenses.manage_recurring'  => 'Manage Recurring Expenses',
]);

function getUserPermissions(): array {
    startSession();
    if (isAdmin()) return array_keys(EXPENSE_PERMISSIONS);
    global $db;
    $uid = (int)($_SESSION['admin_id'] ?? 0);
    if ($uid <= 0) return [];
    $u = $db->findOne('users', fn($r) => (int)($r['id'] ?? 0) === $uid);
    if (!$u || empty($u['permissions'])) return [];
    $decoded = json_decode((string)$u['permissions'], true);
    return is_array($decoded) ? $decoded : [];
}

function hasExpensePerm(string $perm): bool {
    if (isAdmin()) return true;
    return in_array($perm, getUserPermissions(), true);
}

function requireExpensePerm(string $perm): void {
    requireStaff();
    if (!hasExpensePerm($perm)) {
        setFlash('danger', 'Access denied: missing permission (' . $perm . ').');
        header('Location: index.php?p=dashboard');
        exit;
    }
}

/* ── Secure token ── */
function secureToken(): string { return bin2hex(random_bytes(32)); }

/* ── Security Activity Logger ── */
function logSecurityEvent(string $action, string $status, string $details = ''): void {
    global $db;
    if (!isset($db)) return;
    try {
        $db->insert('activity_logs', [
            'user_id'    => (int)($_SESSION['admin_id'] ?? ($_SESSION['supplier_id'] ?? ($_SESSION['cust_id'] ?? 0))),
            'role'       => (string)($_SESSION['admin_role'] ?? (!empty($_SESSION['supplier_id']) ? 'supplier' : (!empty($_SESSION['cust_id']) ? 'customer' : 'guest'))),
            'action'     => substr($action, 0, 80),
            'status'     => substr($status, 0, 30),
            'details'    => substr($details, 0, 1000),
            'ip'         => (string)($_SERVER['REMOTE_ADDR'] ?? clientIp()),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        error_log('BarakMediQ activity_logs error: ' . $e->getMessage());
    }
}

/* ── CSV / Spreadsheet formula-injection neutralization ── */
function csvSafe($v): string {
    $s = (string)($v ?? '');
    if ($s !== '' && preg_match('/^[=+\-@\t\r]/', $s)) {
        return "'" . $s;
    }
    return $s;
}

/* ── Mail template ── */
function mailTemplate(string $title, string $body): string {
    $store = e(storeName()); $year = date('Y'); $safeTitle = e($title);
    $adminEmail = storeEmail();
    return <<<HTML
<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
body{font-family:Arial,sans-serif;background:#f1f3f6;margin:0;padding:20px}
.wrap{max-width:560px;margin:auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 12px rgba(10,35,66,.1)}
.hdr{background:#0a2342;padding:22px 28px;color:#fff}
.hdr h1{margin:0;font-size:18px;font-weight:700}.hdr p{margin:4px 0 0;opacity:.75;font-size:12px}
.body{padding:24px 28px;font-size:14px;color:#1a1e2e;line-height:1.7}
.footer{padding:14px 28px;background:#f8f9fb;font-size:11px;color:#6b7485;text-align:center;border-top:1px solid #e4e7ed}
.btn{display:inline-block;padding:10px 22px;background:#0a2342;color:#fff!important;border-radius:6px;text-decoration:none;font-weight:600;margin:10px 0}
code{background:#f1f3f6;padding:2px 6px;border-radius:4px;font-family:monospace}
</style></head><body>
<div class="wrap">
  <div class="hdr"><h1>{$store}</h1><p>{$safeTitle}</p></div>
  <div class="body">{$body}</div>
  <div class="footer">Developed with &#x1FAC0; by <strong>Rakibul Ariyan</strong> &nbsp;&bull;&nbsp; &copy; {$year} {$store}</div>
</div></body></html>
HTML;
}

// Alias
function mailWrap(string $title, string $body): string { return mailTemplate($title, $body); }

/* ── Base URL (auto-detected, works from root or subdirectory) ── */

/* ── Amount in Words (INR) ── */
function amountInWords(float $amount): string {
    $ones = ['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine',
             'Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen',
             'Seventeen','Eighteen','Nineteen'];
    $tens = ['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
    $n = (int)round($amount);
    if ($n === 0) return 'Zero Rupees';
    $toWords = function(int $n) use ($ones, $tens, &$toWords): string {
        if ($n < 20) return $ones[$n];
        if ($n < 100) return $tens[(int)($n/10)] . ($n%10 ? ' '.$ones[$n%10] : '');
        if ($n < 1000) return $ones[(int)($n/100)] . ' Hundred' . ($n%100 ? ' '.$toWords($n%100) : '');
        if ($n < 100000) return $toWords((int)($n/1000)) . ' Thousand' . ($n%1000 ? ' '.$toWords($n%1000) : '');
        if ($n < 10000000) return $toWords((int)($n/100000)) . ' Lakh' . ($n%100000 ? ' '.$toWords($n%100000) : '');
        return $toWords((int)($n/10000000)) . ' Crore' . ($n%10000000 ? ' '.$toWords($n%10000000) : '');
    };
    $paise = (int)round(($amount - $n) * 100);
    $words = 'Rupees ' . $toWords($n);
    if ($paise > 0) $words .= ' and ' . $toWords($paise) . ' Paise';
    return $words;
}

function baseUrl(): string {
    static $base = null;
    if ($base !== null) return $base;
    // Method 1: DOCUMENT_ROOT vs physical app path
    $docRoot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $appRoot = rtrim(str_replace('\\', '/', ROOT), '/');
    if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
        $base = rtrim(str_replace($docRoot, '', $appRoot), '/');
        return $base;
    }
    // Method 2: SCRIPT_NAME
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $dir    = dirname($script);
    $base   = rtrim($dir === '.' ? '' : $dir, '/');
    return $base;
}
function assetUrl(string $path): string {
    $clean = ltrim($path, '/');
    $full  = ROOT . '/' . $clean;
    $ver   = is_file($full) ? ('?v=' . filemtime($full)) : '';
    return baseUrl() . '/' . $clean . $ver;
}
function url(string $p, array $q = []): string {
    $base = baseUrl() . '/index.php?p=' . urlencode($p);
    foreach ($q as $k => $v) $base .= '&' . urlencode((string)$k) . '=' . urlencode((string)$v);
    return $base;
}
function siteUrl(string $p = '', array $q = []): string {
    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host   = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-zA-Z0-9.\-:]+$/', $host)) $host = 'localhost';
    $path   = $p !== '' ? url($p, $q) : (baseUrl() ?: '/');
    return $scheme . '://' . $host . $path;
}

/**
 * Render PWA manifest, icons, mobile/desktop install meta tags, and SW config.
 */
function pwaHeadMeta(?string $appTitle = null): string {
    $cfg   = function_exists('getSettings') ? getSettings() : [];
    $title = trim((string)($appTitle ?? ($cfg['store_name'] ?? APP_NAME)));
    if ($title === '') $title = APP_NAME;
    $titleE = e($title);
    $swUrl  = baseUrl() . '/sw.js';
    $scope  = (baseUrl() ?: '') . '/';
    return implode("\n", [
        '<meta name="theme-color" content="#0a2342">',
        '<meta name="mobile-web-app-capable" content="yes">',
        '<meta name="apple-mobile-web-app-capable" content="yes">',
        '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">',
        '<meta name="apple-mobile-web-app-title" content="' . $titleE . '">',
        '<meta name="application-name" content="' . $titleE . '">',
        '<meta name="msapplication-TileColor" content="#0a2342">',
        '<link rel="manifest" href="' . e(assetUrl('manifest.webmanifest')) . '">',
        '<link rel="icon" type="image/png" sizes="192x192" href="' . e(assetUrl('assets/icons/icon-192.png')) . '">',
        '<link rel="icon" type="image/svg+xml" href="' . e(assetUrl('assets/icons/icon.svg')) . '">',
        '<link rel="apple-touch-icon" sizes="180x180" href="' . e(assetUrl('assets/icons/apple-touch-icon.png')) . '">',
        '<script>window.__BMQ_PWA__={swUrl:' . json_encode($swUrl) . ',scope:' . json_encode($scope) . '};</script>',
    ]);
}

/* ── Alert Emails (call from dashboard on admin login) ── */
function sendStockAlertEmails(): void {
    global $db;
    // Only send once per day - use a flag file
    $flagFile = DATA_DIR . '/.alert_sent_' . date('Y-m-d');
    if (file_exists($flagFile)) return;

    $today   = date('Y-m-d');
    $warnD   = date('Y-m-d', strtotime('+' . EXPIRY_DAYS . ' days'));
    $lowStock= $db->find('batches', fn($b) => ($b['quantity']??0)>0 && ($b['quantity']??0)<LOW_QTY);
    $expiring= $db->find('batches', fn($b) => ($b['quantity']??0)>0 && ($b['expiry_date']??'')>=$today && ($b['expiry_date']??'')<=$warnD);
    $expired = $db->find('batches', fn($b) => ($b['quantity']??0)>0 && ($b['expiry_date']??'')<$today);

    if (empty($lowStock) && empty($expiring) && empty($expired)) return;

    $medMap=[]; foreach($db->table('medicines') as $m) $medMap[$m['id']]=$m;
    $store  = storeName();
    $to     = storeEmail();
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return;

    $html = '<p>Daily inventory alert for <strong>' . e($store) . '</strong></p>';

    if (!empty($expired)) {
        $html .= '<h3 style="color:#991b1b">Expired Medicines (' . count($expired) . ')</h3><ul>';
        foreach(array_slice($expired,0,15) as $b) {
            $mn = $medMap[$b['medicine_id']??0]['name'] ?? 'Unknown';
            $html .= '<li>' . e($mn) . ' — Batch: ' . e($b['batch_no']??'') . ' — Qty: ' . ($b['quantity']??0) . ' — Expired: ' . ($b['expiry_date']??'') . '</li>';
        }
        $html .= '</ul>';
    }

    if (!empty($expiring)) {
        $html .= '<h3 style="color:#92400e">Expiring Within ' . EXPIRY_DAYS . ' Days (' . count($expiring) . ')</h3><ul>';
        foreach(array_slice($expiring,0,15) as $b) {
            $mn = $medMap[$b['medicine_id']??0]['name'] ?? 'Unknown';
            $html .= '<li>' . e($mn) . ' — Expires: ' . ($b['expiry_date']??'') . ' — Qty: ' . ($b['quantity']??0) . '</li>';
        }
        $html .= '</ul>';
    }

    if (!empty($lowStock)) {
        $html .= '<h3 style="color:#92400e">Low Stock (' . count($lowStock) . ' batches)</h3><ul>';
        foreach(array_slice($lowStock,0,15) as $b) {
            $mn = $medMap[$b['medicine_id']??0]['name'] ?? 'Unknown';
            $html .= '<li>' . e($mn) . ' — Batch: ' . e($b['batch_no']??'') . ' — Only ' . ($b['quantity']??0) . ' left</li>';
        }
        $html .= '</ul>';
    }

    $body = mailTemplate('Daily Inventory Alert — ' . date('d M Y'), $html . '<p>Please review and take necessary action from your BarakMediQ admin panel.</p>');
    sendMail($to, 'Inventory Alert — ' . $store . ' — ' . date('d M Y'), $body);

    // Mark as sent for today
    @file_put_contents($flagFile, date('Y-m-d H:i:s'));
    // Clean old flag files
    foreach(glob(DATA_DIR . '/.alert_sent_*') as $f) {
        if ($f !== $flagFile) @unlink($f);
    }
}
