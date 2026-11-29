<?php
/**
 * BarakMediQ - Expenditure / Operating Expense Management Module
 * Developed by Rakibul Ariyan | psRakibul Ariyan@zohomail.in
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
require_once ROOT . '/helpers/expenses_helper.php';
require_once ROOT . '/views/layout_admin.php';

requireExpensePerm('expenses.view');

if (!($db instanceof MySQLDB)) {
    setFlash('danger', 'Expenses module requires MySQL database.');
    header('Location: index.php?p=dashboard');
    exit;
}

$pdo    = $db->pdo();
$uid    = (int)($_SESSION['admin_id'] ?? 0);
$tab    = get('tab', 'list');
$allowedTabs = ['list', 'overview', 'view', 'categories', 'recurring', 'reports'];
if (!in_array($tab, $allowedTabs, true)) $tab = 'list';

// Sync overdue statuses automatically
expSyncOverdueStatuses($pdo);

// User name map for Created By / Approved By display
$userMap = [];
foreach ($pdo->query("SELECT id, name FROM users")->fetchAll(PDO::FETCH_ASSOC) as $u) {
    $userMap[(int)$u['id']] = $u['name'];
}

// Categories list
$allCats = $pdo->query("SELECT * FROM expense_categories ORDER BY is_default DESC, name ASC")->fetchAll(PDO::FETCH_ASSOC);
$activeCats = array_values(array_filter($allCats, fn($c) => (int)$c['is_active'] === 1));

// ── POST Actions (CSRF + Granular Permission Checks) ────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $act = post('action');

    if ($act === 'create_expense') {
        requireExpensePerm('expenses.create');
        $res = expCreateExpense($pdo, $_POST, $uid, $_FILES['receipt'] ?? null, hasExpensePerm('expenses.approve'), hasExpensePerm('expenses.record_payment'));
        if ($res['ok']) {
            setFlash('success', 'Expense ' . $res['expense_no'] . ' created.');
            header('Location: index.php?p=expenses&tab=view&id=' . (int)$res['id']);
            exit;
        }
        setFlash('danger', $res['error']);
        header('Location: index.php?p=expenses&tab=list');
        exit;
    }

    if ($act === 'edit_expense') {
        requireExpensePerm('expenses.edit');
        $eid = postInt('id');
        $res = expUpdateExpense($pdo, $eid, $_POST, $uid, $_FILES['receipt'] ?? null);
        setFlash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Expense updated.' : $res['error']);
        header('Location: index.php?p=expenses&tab=view&id=' . $eid);
        exit;
    }

    if ($act === 'approve_expense' || $act === 'reject_expense') {
        requireExpensePerm('expenses.approve');
        $eid = postInt('id');
        $dec = $act === 'approve_expense' ? 'approve' : 'reject';
        $res = expDecideApproval($pdo, $eid, $dec, $uid, post('remarks'));
        setFlash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Expense ' . $dec . 'd.' : $res['error']);
        header('Location: index.php?p=expenses&tab=view&id=' . $eid);
        exit;
    }

    if ($act === 'record_payment') {
        requireExpensePerm('expenses.record_payment');
        $eid = postInt('expense_id');
        $res = expRecordPayment($pdo, $eid, $_POST, $uid);
        setFlash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Payment recorded & posted to ledger.' : $res['error']);
        header('Location: index.php?p=expenses&tab=view&id=' . $eid);
        exit;
    }

    if ($act === 'cancel_reverse') {
        requireExpensePerm('expenses.delete');
        $eid = postInt('expense_id');
        $res = expCancelOrReverse($pdo, $eid, $uid, post('reason'));
        setFlash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Expense ' . $res['action'] . ' with audit trail.' : $res['error']);
        header('Location: index.php?p=expenses&tab=view&id=' . $eid);
        exit;
    }

    if ($act === 'save_category') {
        requireExpensePerm('expenses.manage_categories');
        $cid  = postInt('cat_id');
        $name = trim(post('name'));
        $desc = trim(post('description'));
        $actv = postInt('is_active', 1) ? 1 : 0;
        if ($name === '') {
            setFlash('danger', 'Category name is required.');
        } else {
            $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
            if ($cid > 0) {
                $stmt = $pdo->prepare("UPDATE expense_categories SET name = ?, description = ?, is_active = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$name, $desc, $actv, $cid]);
                setFlash('success', 'Category updated.');
            } else {
                $stmt = $pdo->prepare("INSERT INTO expense_categories (name, slug, description, is_default, is_active, created_at, updated_at) VALUES (?, ?, ?, 0, ?, NOW(), NOW())");
                $stmt->execute([$name, $slug . '-' . substr(bin2hex(random_bytes(2)), 0, 4), $desc, $actv]);
                setFlash('success', 'Category added.');
            }
        }
        header('Location: index.php?p=expenses&tab=categories');
        exit;
    }

    if ($act === 'delete_category') {
        requireExpensePerm('expenses.manage_categories');
        $cid = postInt('cat_id');
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM expenses WHERE category_id = " . $cid)->fetchColumn();
        $recCnt = (int)$pdo->query("SELECT COUNT(*) FROM recurring_expenses WHERE category_id = " . $cid)->fetchColumn();
        if ($cnt > 0 || $recCnt > 0) {
            setFlash('danger', 'Cannot delete category: referenced by ' . ($cnt + $recCnt) . ' expense/recurring record(s). Deactivate it instead.');
        } else {
            $pdo->prepare("DELETE FROM expense_categories WHERE id = ? AND is_default = 0")->execute([$cid]);
            setFlash('success', 'Category deleted.');
        }
        header('Location: index.php?p=expenses&tab=categories');
        exit;
    }

    if ($act === 'save_recurring') {
        requireExpensePerm('expenses.manage_recurring');
        $title = trim(post('title'));
        $catId = postInt('category_id');
        $amt   = round((float)post('amount', 0), 2);
        $tax   = round((float)post('tax_amount', 0), 2);
        $freq  = post('frequency', 'monthly');
        $start = post('start_date');
        $end   = post('end_date');
        $autoSt= in_array(post('auto_status'), ['draft', 'pending_approval'], true) ? post('auto_status') : 'pending_approval';
        if ($title === '' || $catId <= 0 || $amt <= 0 || !expValidDate($start)) {
            setFlash('danger', 'Please fill valid recurring expense fields.');
        } else {
            if (!in_array($freq, ['daily', 'weekly', 'monthly', 'yearly'], true)) $freq = 'monthly';
            $tot = round($amt + max(0, $tax), 2);
            $stmt = $pdo->prepare("
                INSERT INTO recurring_expenses (title, category_id, description, payee_name, amount, tax_amount, total_amount, payment_method, payment_account, frequency, start_date, end_date, next_due_date, auto_status, status, created_by, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, NOW(), NOW())
            ");
            $stmt->execute([
                $title, $catId, trim(post('description')), trim(post('payee_name')),
                $amt, max(0, $tax), $tot, post('payment_method', 'bank_transfer'), trim(post('payment_account')),
                $freq, $start, ($end !== '' && expValidDate($end)) ? $end : null, $start, $autoSt, $uid
            ]);
            setFlash('success', 'Recurring schedule created.');
        }
        header('Location: index.php?p=expenses&tab=recurring');
        exit;
    }

    if ($act === 'toggle_recurring') {
        requireExpensePerm('expenses.manage_recurring');
        $rid = postInt('rec_id');
        $pdo->prepare("UPDATE recurring_expenses SET status = IF(status='active','paused','active'), updated_at = NOW() WHERE id = ?")->execute([$rid]);
        setFlash('success', 'Recurring schedule status updated.');
        header('Location: index.php?p=expenses&tab=recurring');
        exit;
    }

    if ($act === 'generate_recurring') {
        requireExpensePerm('expenses.manage_recurring');
        $gen = expGenerateDueRecurring($pdo, $uid);
        setFlash('success', 'Generated ' . $gen['generated'] . ' due expense(s). Skipped ' . $gen['skipped'] . ' already-generated period(s).');
        header('Location: index.php?p=expenses&tab=recurring');
        exit;
    }
}

// ── Filters & CSV Export ────────────────────────────────────────────────────
$q       = trim(get('q', ''));
$catFilt = getInt('category_id', 0);
$stFilt  = trim(get('status', ''));
$fd      = trim(get('fd', ''));
$td      = trim(get('td', ''));
if ($fd !== '' && !expValidDate($fd)) $fd = '';
if ($td !== '' && !expValidDate($td)) $td = '';

$where  = ['1=1'];
$params = [];
if ($q !== '') {
    $where[]  = "(e.title LIKE ? OR e.expense_no LIKE ? OR e.payee_name LIKE ? OR e.reference_no LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($catFilt > 0) {
    $where[]  = "e.category_id = ?";
    $params[] = $catFilt;
}
if ($stFilt !== '' && array_key_exists($stFilt, EXPENSE_STATUSES)) {
    $where[]  = "e.payment_status = ?";
    $params[] = $stFilt;
}
if ($fd !== '') {
    $where[]  = "e.expense_date >= ?";
    $params[] = $fd;
}
if ($td !== '') {
    $where[]  = "e.expense_date <= ?";
    $params[] = $td;
}
$whereSql = implode(' AND ', $where);

// CSV Export (Expenses List or Reports)
if (get('export') === 'csv') {
    requireExpensePerm('expenses.export');
    $stmt = $pdo->prepare("
        SELECT e.*, c.name AS category_name
        FROM expenses e
        JOIN expense_categories c ON c.id = e.category_id
        WHERE {$whereSql}
        ORDER BY e.expense_date DESC, e.id DESC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="BarakMediQ_Expenses_' . date('Y-m-d') . '.csv"');
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['Expense No', 'Title', 'Category', 'Payee', 'Expense Date', 'Amount', 'Tax', 'Total', 'Paid', 'Balance', 'Method', 'Status', 'Created By']);
    foreach ($rows as $r) {
        fputcsv($fp, [
            csvSafe($r['expense_no']),
            csvSafe($r['title']),
            csvSafe($r['category_name']),
            csvSafe($r['payee_name'] ?? ''),
            $r['expense_date'],
            number_format((float)$r['amount'], 2, '.', ''),
            number_format((float)$r['tax_amount'], 2, '.', ''),
            number_format((float)$r['total_amount'], 2, '.', ''),
            number_format((float)$r['paid_amount'], 2, '.', ''),
            number_format((float)$r['balance_amount'], 2, '.', ''),
            EXPENSE_PAYMENT_METHODS[$r['payment_method']] ?? $r['payment_method'],
            EXPENSE_STATUSES[$r['payment_status']]['label'] ?? $r['payment_status'],
            csvSafe($userMap[(int)$r['created_by']] ?? 'System'),
        ]);
    }
    fclose($fp);
    exit;
}

adminHeader('Operating Expenses', 'expenses');
?>

<div class="page-hdr">
  <div>
    <div class="page-title">Operating Expenses</div>
    <div class="page-sub">Track shop rent, utilities, payroll, and operating expenditure (separate from medicine purchases)</div>
  </div>
  <div class="page-actions flex gap-2 flex-wrap">
    <?php if (hasExpensePerm('expenses.export')): ?>
      <a href="index.php?p=expenses&tab=list&q=<?= urlencode($q) ?>&category_id=<?= $catFilt ?>&status=<?= urlencode($stFilt) ?>&fd=<?= urlencode($fd) ?>&td=<?= urlencode($td) ?>&export=csv" class="btn btn-ghost btn-sm"><i class="fa-solid fa-download me-1"></i> Export CSV</a>
    <?php endif; ?>
    <?php if (hasExpensePerm('expenses.create')): ?>
      <button type="button" class="btn btn-primary btn-sm" onclick="openModal('expCreateModal')"><i class="fa-solid fa-plus me-1"></i> Add Expense</button>
    <?php endif; ?>
  </div>
</div>

<!-- Navigation Tabs -->
<div class="flex gap-2 flex-wrap mb-3">
  <a href="index.php?p=expenses&tab=list" class="btn btn-sm <?= $tab === 'list' ? 'btn-primary' : 'btn-ghost' ?>">Expenses List</a>
  <a href="index.php?p=expenses&tab=overview" class="btn btn-sm <?= $tab === 'overview' ? 'btn-primary' : 'btn-ghost' ?>">Expense Dashboard</a>
  <a href="index.php?p=expenses&tab=reports" class="btn btn-sm <?= $tab === 'reports' ? 'btn-primary' : 'btn-ghost' ?>">Reports</a>
  <?php if (hasExpensePerm('expenses.manage_categories')): ?>
    <a href="index.php?p=expenses&tab=categories" class="btn btn-sm <?= $tab === 'categories' ? 'btn-primary' : 'btn-ghost' ?>">Categories</a>
  <?php endif; ?>
  <?php if (hasExpensePerm('expenses.manage_recurring')): ?>
    <a href="index.php?p=expenses&tab=recurring" class="btn btn-sm <?= $tab === 'recurring' ? 'btn-primary' : 'btn-ghost' ?>">Recurring</a>
  <?php endif; ?>
</div>

<?php if ($tab === 'overview'):
  $preset = get('preset', 'today');
  $allowedOvPresets = ['today','yesterday','last7','last30','this_month','last_month','this_year','custom'];
  if (!in_array($preset, $allowedOvPresets, true)) $preset = 'today';

  $todayDt = new DateTime('today');
  $todayS  = $todayDt->format('Y-m-d');
  $start   = $todayS;
  $end     = $todayS;
  $ovErr   = '';
  $pLabel  = 'Today (' . $todayDt->format('d M Y') . ')';

  if ($preset === 'yesterday') {
      $y = (clone $todayDt)->modify('-1 day');
      $start = $end = $y->format('Y-m-d');
      $pLabel = 'Yesterday (' . $y->format('d M Y') . ')';
  } elseif ($preset === 'last7') {
      $start = (clone $todayDt)->modify('-6 days')->format('Y-m-d');
      $pLabel = 'Last 7 Days';
  } elseif ($preset === 'last30') {
      $start = (clone $todayDt)->modify('-29 days')->format('Y-m-d');
      $pLabel = 'Last 30 Days';
  } elseif ($preset === 'this_month') {
      $start = $todayDt->format('Y-m-01');
      $pLabel = 'This Month (' . $todayDt->format('M Y') . ')';
  } elseif ($preset === 'last_month') {
      $s = (clone $todayDt)->modify('first day of last month');
      $e = (clone $s)->modify('last day of this month');
      $start = $s->format('Y-m-d');
      $end   = $e->format('Y-m-d');
      $pLabel = 'Last Month (' . $s->format('M Y') . ')';
  } elseif ($preset === 'this_year') {
      $start = $todayDt->format('Y-01-01');
      $pLabel = 'This Year (' . $todayDt->format('Y') . ')';
  } elseif ($preset === 'custom') {
      $rFd = trim(get('fd', ''));
      $rTd = trim(get('td', ''));
      if (!expValidDate($rFd) || !expValidDate($rTd)) {
          $ovErr = 'Please enter valid From and To dates (YYYY-MM-DD).';
      } elseif ($rFd > $rTd) {
          $ovErr = 'From Date cannot be later than To Date.';
      } else {
          $start = $rFd; $end = $rTd;
          $pLabel = date('d M Y', strtotime($start)) . ' – ' . date('d M Y', strtotime($end));
      }
  }

  $ov = expGetOverviewStats($pdo, $start, $end);
  $per = $ov['period'];
  $pTotal   = round((float)($per['period_total'] ?? 0), 2);
  $pPaid    = round((float)($per['period_paid'] ?? 0), 2);
  $pPending = round((float)($per['period_pending'] ?? 0), 2);
  $pOverdue = round((float)($per['period_overdue'] ?? 0), 2);
  $pCount   = (int)($per['period_count'] ?? 0);

  $statusSeries = [
      'Paid'             => $pPaid,
      'Pending Approval' => round((float)($per['period_pending_approval'] ?? 0), 2),
      'Approved Unpaid'  => round((float)($per['period_approved_unpaid'] ?? 0), 2),
      'Overdue'          => $pOverdue,
  ];
  $hasTrend   = !empty($ov['trend']) && array_sum(array_map('floatval', array_column($ov['trend'], 'dt_total'))) > 0;
  $hasCat     = !empty($ov['by_category']) && array_sum(array_map('floatval', array_column($ov['by_category'], 'cat_total'))) > 0;
  $hasStatus  = array_sum($statusSeries) > 0;
  $hasMonthly = !empty($ov['monthly']) && array_sum(array_map('floatval', array_column($ov['monthly'], 'm_total'))) > 0;
?>
  <!-- Compact Horizontal Reporting Period Selector -->
  <div class="dash-filter-bar mb-3">
    <div class="dash-filter-top">
      <div class="dash-presets" role="tablist" aria-label="Expense Reporting Period">
        <?php foreach (['today'=>'Today','yesterday'=>'Yesterday','last7'=>'Last 7 Days','last30'=>'Last 30 Days','this_month'=>'This Month','last_month'=>'Last Month','this_year'=>'This Year'] as $pk => $pl): ?>
          <a href="index.php?p=expenses&tab=overview&preset=<?= $pk ?>" class="dash-preset-btn <?= $preset === $pk ? 'active' : '' ?>" aria-pressed="<?= $preset === $pk ? 'true' : 'false' ?>"><?= $pl ?></a>
        <?php endforeach; ?>
        <button type="button" id="expOvCustomBtn" class="dash-preset-btn <?= $preset === 'custom' ? 'active' : '' ?>" aria-pressed="<?= $preset === 'custom' ? 'true' : 'false' ?>">Custom</button>
      </div>
      <div class="dash-range-meta">
        <span class="dash-range-pill"><i class="fa-regular fa-calendar"></i> <?= e($pLabel) ?></span>
      </div>
    </div>

    <form method="GET" id="expOvCustomForm" class="dash-custom-box <?= $preset === 'custom' ? 'open' : '' ?>" onsubmit="return validateExpOvDates()">
      <input type="hidden" name="p" value="expenses"><input type="hidden" name="tab" value="overview"><input type="hidden" name="preset" value="custom">
      <div class="dash-custom-field">
        <label for="expOvFd">From Date</label>
        <input type="date" id="expOvFd" name="fd" value="<?= e($start) ?>" required>
      </div>
      <div class="dash-custom-field">
        <label for="expOvTd">To Date</label>
        <input type="date" id="expOvTd" name="td" value="<?= e($end) ?>" required>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Apply</button>
      <a href="index.php?p=expenses&tab=overview&preset=today" class="btn btn-ghost btn-sm">Reset</a>
    </form>

    <div id="expOvErr" class="alert alert-danger mb-0" role="alert" style="<?= $ovErr ? '' : 'display:none' ?>">
      <span class="alert-body" id="expOvErrText"><?= e($ovErr) ?></span>
      <button type="button" class="alert-close" aria-label="Close" onclick="this.parentElement.style.display='none'">&#x2715;</button>
    </div>
  </div>

  <!-- Selected-Period KPI Grid (All 4 Cards Use Identical Period) -->
  <div class="erp-section-label">Selected Period &mdash; <?= e($pLabel) ?></div>
  <div class="row g-3 mb-3">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="stat s-blue erp-kpi-card">
        <div><div class="stat-lbl">Total Expenses</div></div>
        <div><div class="stat-val"><?= money($pTotal) ?></div><div class="stat-note"><?= $pCount ?> realized record(s)</div></div>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="stat s-green erp-kpi-card">
        <div><div class="stat-lbl">Paid Expenses</div></div>
        <div><div class="stat-val"><?= money($pPaid) ?></div><div class="stat-note">Disbursed in period</div></div>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="stat s-orange erp-kpi-card">
        <div><div class="stat-lbl">Pending / Approved Unpaid</div></div>
        <div><div class="stat-val"><?= money($pPending) ?></div><div class="stat-note">Awaiting approval or payment</div></div>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="stat s-red erp-kpi-card">
        <div><div class="stat-lbl">Overdue Expenses</div></div>
        <div><div class="stat-val"><?= money($pOverdue) ?></div><div class="stat-note">Past due date &amp; unpaid</div></div>
      </div>
    </div>
  </div>

  <!-- Highest Category + Calendar Reference Strip -->
  <div class="row g-3 mb-3">
    <div class="col-12 col-md-4">
      <div class="stat s-teal erp-kpi-card">
        <div class="stat-lbl">Highest Expense Category (Selected Period)</div>
        <div class="stat-val" style="font-size:1.05rem"><?= e($ov['highest_category']['name'] ?? '—') ?></div>
        <div class="stat-note"><?= $ov['highest_category'] ? money($ov['highest_category']['cat_total']) . ' (' . (int)$ov['highest_category']['cat_count'] . ' txn)' : 'No expenses in this period' ?></div>
      </div>
    </div>
    <div class="col-12 col-md-8">
      <div class="card h-100"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div><div class="text-xs text-muted fw-600">CALENDAR TODAY</div><div class="fw-700" style="font-size:1.05rem"><?= money($ov['today_total']) ?></div></div>
        <div><div class="text-xs text-muted fw-600">THIS MONTH</div><div class="fw-700" style="font-size:1.05rem"><?= money($ov['month_total']) ?></div></div>
        <div><div class="text-xs text-muted fw-600">THIS YEAR</div><div class="fw-700" style="font-size:1.05rem"><?= money($ov['year_total']) ?></div></div>
        <div><div class="text-xs text-muted fw-600">ALL-TIME PAID</div><div class="fw-700 text-success" style="font-size:1.05rem"><?= money($ov['paid_total']) ?></div></div>
      </div></div>
    </div>
  </div>

  <!-- 2-Column Analytics Charts (Clean Empty States When Zero Data) -->
  <div class="row g-3 mb-3">
    <div class="col-12 col-lg-6">
      <div class="card h-100">
        <div class="card-hdr"><div class="card-title">Expense Trend (<?= $ov['trend_gran'] === 'monthly' ? 'Monthly' : 'Daily' ?>)</div><span class="chip chip-blue"><?= money($pTotal) ?></span></div>
        <div class="card-body">
          <?php if (!$hasTrend): ?>
            <div class="exp-chart-empty"><i class="fa-regular fa-chart-bar"></i><p>No expense data available for this period.</p></div>
          <?php else: ?>
            <div class="exp-chart-box"><canvas id="expTrendCanvas" role="img" aria-label="Expense trend chart"></canvas></div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="col-12 col-lg-6">
      <div class="card h-100">
        <div class="card-hdr"><div class="card-title">Category-wise Expenditure</div></div>
        <div class="card-body">
          <?php if (!$hasCat): ?>
            <div class="exp-chart-empty"><i class="fa-solid fa-chart-pie"></i><p>No expense data available for this period.</p></div>
          <?php else: ?>
            <div class="exp-chart-box"><canvas id="expCatCanvas" role="img" aria-label="Category-wise expenditure chart"></canvas></div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="col-12 col-lg-6">
      <div class="card h-100">
        <div class="card-hdr"><div class="card-title">Payment Status Breakdown</div></div>
        <div class="card-body">
          <?php if (!$hasStatus): ?>
            <div class="exp-chart-empty"><i class="fa-regular fa-credit-card"></i><p>No expense data available for this period.</p></div>
          <?php else: ?>
            <div class="exp-chart-box"><canvas id="expStatusCanvas" role="img" aria-label="Payment status breakdown chart"></canvas></div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="col-12 col-lg-6">
      <div class="card h-100">
        <div class="card-hdr"><div class="card-title">Monthly Expense Comparison (Last 6 Months)</div></div>
        <div class="card-body">
          <?php if (!$hasMonthly): ?>
            <div class="exp-chart-empty"><i class="fa-regular fa-calendar"></i><p>No expense data available for this period.</p></div>
          <?php else: ?>
            <div class="exp-chart-box"><canvas id="expMonthCanvas" role="img" aria-label="Monthly expense comparison chart"></canvas></div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" crossorigin="anonymous"></script>
  <script>
  function validateExpOvDates() {
    var fd = document.getElementById('expOvFd').value;
    var td = document.getElementById('expOvTd').value;
    var err = document.getElementById('expOvErr');
    var txt = document.getElementById('expOvErrText');
    if (!fd || !td) { txt.textContent = 'Select both From and To dates.'; err.style.display = ''; return false; }
    if (fd > td) { txt.textContent = 'From Date cannot be later than To Date.'; err.style.display = ''; return false; }
    return true;
  }
  document.addEventListener('DOMContentLoaded', function () {
    var custBtn = document.getElementById('expOvCustomBtn');
    var custForm = document.getElementById('expOvCustomForm');
    if (custBtn && custForm) {
      custBtn.addEventListener('click', function () {
        custForm.classList.toggle('open');
        if (custForm.classList.contains('open')) document.getElementById('expOvFd').focus();
      });
    }

    if (!window.Chart) return;
    function getThemePalette() {
      var dark = document.documentElement.getAttribute('data-theme') === 'dark';
      return {
        tick: dark ? '#B6C5D8' : '#64748B',
        grid: dark ? 'rgba(148, 190, 230, 0.14)' : 'rgba(229, 231, 235, 0.85)',
        accent: dark ? '#38BDF8' : '#1688D4',
        navy: dark ? '#38BDF8' : '#0B2545'
      };
    }
    var pal = getThemePalette();
    var currencyTick = function (v) { return '₹' + Number(v).toLocaleString('en-IN'); };
    var charts = [];

    var trendEl = document.getElementById('expTrendCanvas');
    if (trendEl) {
      charts.push(new Chart(trendEl, {
        type: 'line',
        data: { labels: <?= json_encode(array_column($ov['trend'], 'grp')) ?>, datasets: [{ label: 'Expenses', data: <?= json_encode(array_map('floatval', array_column($ov['trend'], 'dt_total'))) ?>, borderColor: pal.accent, backgroundColor: 'rgba(22,136,212,0.16)', fill: true, tension: 0.25 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { ticks: { color: pal.tick }, grid: { display: false } }, y: { beginAtZero: true, ticks: { color: pal.tick, callback: currencyTick }, grid: { color: pal.grid } } } }
      }));
    }

    var catEl = document.getElementById('expCatCanvas');
    if (catEl) {
      charts.push(new Chart(catEl, {
        type: 'doughnut',
        data: { labels: <?= json_encode(array_column($ov['by_category'], 'name')) ?>, datasets: [{ data: <?= json_encode(array_map('floatval', array_column($ov['by_category'], 'cat_total'))) ?>, backgroundColor: ['#1688D4','#0B2545','#38BDF8','#16a34a','#f59e0b','#ef4444','#8b5cf6','#14b8a6'] }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'right', labels: { color: pal.tick, boxWidth: 12 } } } }
      }));
    }

    var stEl = document.getElementById('expStatusCanvas');
    if (stEl) {
      charts.push(new Chart(stEl, {
        type: 'bar',
        data: { labels: <?= json_encode(array_keys($statusSeries)) ?>, datasets: [{ label: 'Amount', data: <?= json_encode(array_values($statusSeries)) ?>, backgroundColor: ['#16a34a','#f59e0b','#38BDF8','#ef4444'], borderRadius: 6 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { ticks: { color: pal.tick }, grid: { display: false } }, y: { beginAtZero: true, ticks: { color: pal.tick, callback: currencyTick }, grid: { color: pal.grid } } } }
      }));
    }

    var mEl = document.getElementById('expMonthCanvas');
    if (mEl) {
      charts.push(new Chart(mEl, {
        type: 'bar',
        data: { labels: <?= json_encode(array_column($ov['monthly'], 'ym')) ?>, datasets: [{ label: 'Monthly Total', data: <?= json_encode(array_map('floatval', array_column($ov['monthly'], 'm_total'))) ?>, backgroundColor: pal.navy, borderRadius: 6 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { ticks: { color: pal.tick }, grid: { display: false } }, y: { beginAtZero: true, ticks: { color: pal.tick, callback: currencyTick }, grid: { color: pal.grid } } } }
      }));
    }

    new MutationObserver(function () {
      var np = getThemePalette();
      charts.forEach(function (ch) {
        if (ch.options.scales && ch.options.scales.x) {
          ch.options.scales.x.ticks.color = np.tick;
          ch.options.scales.y.ticks.color = np.tick;
          ch.options.scales.y.grid.color = np.grid;
        }
        if (ch.options.plugins && ch.options.plugins.legend && ch.options.plugins.legend.labels) {
          ch.options.plugins.legend.labels.color = np.tick;
        }
        ch.update('none');
      });
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  });
  </script>

<?php elseif ($tab === 'view'):
  $eid = getInt('id', 0);
  $stmt = $pdo->prepare("SELECT e.*, c.name AS category_name FROM expenses e JOIN expense_categories c ON c.id = e.category_id WHERE e.id = ?");
  $stmt->execute([$eid]);
  $exp = $stmt->fetch(PDO::FETCH_ASSOC);
  if (!$exp): ?>
    <div class="alert alert-danger"><span class="alert-body">Expense not found.</span></div>
  <?php else:
    $pays = $pdo->prepare("SELECT * FROM expense_payments WHERE expense_id = ? ORDER BY id DESC");
    $pays->execute([$eid]); $payRows = $pays->fetchAll(PDO::FETCH_ASSOC);

    $atts = $pdo->prepare("SELECT * FROM expense_attachments WHERE expense_id = ? ORDER BY id DESC");
    $atts->execute([$eid]); $attRows = $atts->fetchAll(PDO::FETCH_ASSOC);

    $logs = $pdo->prepare("SELECT * FROM expense_approval_logs WHERE expense_id = ? ORDER BY id DESC");
    $logs->execute([$eid]); $logRows = $logs->fetchAll(PDO::FETCH_ASSOC);

    $stMeta = EXPENSE_STATUSES[$exp['payment_status']] ?? ['label' => $exp['payment_status'], 'chip' => 'chip-gray'];
    $canEdit = hasExpensePerm('expenses.edit') && !in_array($exp['payment_status'], ['paid','partially_paid','cancelled','rejected'], true) && (float)$exp['paid_amount'] <= 0;
  ?>
  <div class="card mb-3">
    <div class="card-hdr">
      <div>
        <div class="card-title"><?= e($exp['expense_no']) ?> &mdash; <?= e($exp['title']) ?></div>
        <div class="text-xs text-muted">Category: <?= e($exp['category_name']) ?> &bull; Date: <?= dateF($exp['expense_date']) ?></div>
      </div>
      <div class="flex gap-2 flex-wrap items-center">
        <span class="chip <?= e($stMeta['chip']) ?>"><?= e($stMeta['label']) ?></span>
        <?php if (hasExpensePerm('expenses.approve') && in_array($exp['payment_status'], ['draft','pending_approval'], true)): ?>
          <form method="POST" style="display:inline"><?= csrfField() ?><input type="hidden" name="action" value="approve_expense"><input type="hidden" name="id" value="<?= $eid ?>"><button type="submit" class="btn btn-primary btn-sm">Approve</button></form>
          <form method="POST" style="display:inline"><?= csrfField() ?><input type="hidden" name="action" value="reject_expense"><input type="hidden" name="id" value="<?= $eid ?>"><button type="submit" class="btn btn-danger btn-sm">Reject</button></form>
        <?php endif; ?>
        <?php if (hasExpensePerm('expenses.record_payment') && $exp['approval_status'] === 'approved' && (float)$exp['balance_amount'] > 0 && !in_array($exp['payment_status'], ['paid','cancelled','rejected'], true)): ?>
          <button type="button" class="btn btn-primary btn-sm" onclick="openModal('expPayModal')">Record Payment</button>
        <?php endif; ?>
        <?php if (hasExpensePerm('expenses.delete') && $exp['payment_status'] !== 'cancelled'): ?>
          <button type="button" class="btn btn-danger btn-sm" onclick="openModal('expRevModal')"><?= (float)$exp['paid_amount'] > 0 ? 'Reverse & Cancel' : 'Cancel Expense' ?></button>
        <?php endif; ?>
      </div>
    </div>
    <div class="card-body">
      <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><div class="dash-mini-stat"><div class="dash-mini-lbl">Base Amount</div><div class="dash-mini-val"><?= money($exp['amount']) ?></div></div></div>
        <div class="col-6 col-md-3"><div class="dash-mini-stat"><div class="dash-mini-lbl">Tax</div><div class="dash-mini-val"><?= money($exp['tax_amount']) ?></div></div></div>
        <div class="col-6 col-md-3"><div class="dash-mini-stat"><div class="dash-mini-lbl">Total / Paid</div><div class="dash-mini-val"><?= money($exp['total_amount']) ?></div><div class="dash-mini-sub">Paid: <?= money($exp['paid_amount']) ?></div></div></div>
        <div class="col-6 col-md-3"><div class="dash-mini-stat"><div class="dash-mini-lbl">Balance Due</div><div class="dash-mini-val <?= (float)$exp['balance_amount'] > 0 ? 'text-danger' : 'text-success' ?>"><?= money($exp['balance_amount']) ?></div></div></div>
      </div>
      <div class="row g-3 text-sm">
        <div class="col-md-6">
          <p><strong>Payee / Vendor:</strong> <?= e($exp['payee_name'] ?: '—') ?></p>
          <p><strong>Reference No:</strong> <?= e($exp['reference_no'] ?: '—') ?></p>
          <p><strong>Payment Method:</strong> <?= e(EXPENSE_PAYMENT_METHODS[$exp['payment_method']] ?? $exp['payment_method']) ?> <?= $exp['payment_account'] ? '(' . e($exp['payment_account']) . ')' : '' ?></p>
          <p><strong>Description:</strong> <?= e($exp['description'] ?: '—') ?></p>
        </div>
        <div class="col-md-6">
          <p><strong>Created By:</strong> <?= e($userMap[(int)$exp['created_by']] ?? 'System') ?> on <?= dateTimeF((string)$exp['created_at']) ?></p>
          <p><strong>Last Modified By:</strong> <?= e($userMap[(int)($exp['updated_by'] ?? 0)] ?? '—') ?></p>
          <p><strong>Approved By:</strong> <?= $exp['approved_by'] ? e($userMap[(int)$exp['approved_by']] ?? 'Admin') . ' (' . dateTimeF((string)$exp['approved_at']) . ')' : '—' ?></p>
          <p><strong>Notes:</strong> <?= e($exp['notes'] ?: '—') ?></p>
        </div>
      </div>

      <?php if ($canEdit): ?>
        <hr>
        <form method="POST" enctype="multipart/form-data">
          <?= csrfField() ?><input type="hidden" name="action" value="edit_expense"><input type="hidden" name="id" value="<?= $eid ?>">
          <div class="erp-section-label mb-2">Edit Unpaid Expense</div>
          <div class="form-row-2">
            <div class="form-group"><label class="form-label">Title</label><input class="form-control" name="title" value="<?= e($exp['title']) ?>" required></div>
            <div class="form-group"><label class="form-label">Category</label><select class="form-control" name="category_id"><?php foreach ($activeCats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === (int)$exp['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label class="form-label">Expense Date</label><input class="form-control" type="date" name="expense_date" value="<?= e($exp['expense_date']) ?>" required></div>
            <div class="form-group"><label class="form-label">Payee</label><input class="form-control" name="payee_name" value="<?= e((string)$exp['payee_name']) ?>"></div>
            <div class="form-group"><label class="form-label">Amount</label><input class="form-control" type="number" step="0.01" name="amount" value="<?= e($exp['amount']) ?>" required></div>
            <div class="form-group"><label class="form-label">Tax</label><input class="form-control" type="number" step="0.01" name="tax_amount" value="<?= e($exp['tax_amount']) ?>"></div>
          </div>
          <div class="flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
            <?php if ($exp['payment_status'] === 'draft'): ?>
              <button type="submit" name="submit_for_approval" value="1" class="btn btn-ghost btn-sm">Submit for Approval</button>
            <?php endif; ?>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="row g-3">
    <div class="col-12 col-lg-6">
      <div class="card mb-3">
        <div class="card-hdr"><div class="card-title">Payment &amp; Reversal History</div></div>
        <div class="card-body p0">
          <?php if (empty($payRows)): ?><div class="empty-state" style="padding:24px"><p>No payments recorded yet.</p></div>
          <?php else: ?><div class="table-wrap"><table class="tbl"><thead><tr><th>Date</th><th>Type</th><th>Method</th><th class="tr">Amount</th><th>Ref</th></tr></thead><tbody>
            <?php foreach ($payRows as $pr): ?>
              <tr>
                <td class="text-sm"><?= dateF($pr['payment_date']) ?></td>
                <td><span class="chip <?= $pr['entry_type'] === 'reversal' ? 'chip-red' : 'chip-green' ?>"><?= e(ucfirst($pr['entry_type'])) ?></span></td>
                <td class="text-sm"><?= e(EXPENSE_PAYMENT_METHODS[$pr['payment_method']] ?? $pr['payment_method']) ?></td>
                <td class="tr fw-600"><?= money($pr['amount']) ?></td>
                <td class="text-xs"><?= e($pr['ledger_ref'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody></table></div><?php endif; ?>
        </div>
      </div>

      <div class="card">
        <div class="card-hdr"><div class="card-title">Attached Receipts</div></div>
        <div class="card-body">
          <?php if (empty($attRows)): ?><p class="text-sm text-muted mb-0">No receipt uploaded.</p>
          <?php else: foreach ($attRows as $att): ?>
            <div class="flex justify-between items-center py-1">
              <span class="text-sm"><?= e($att['original_name']) ?> (<?= round((int)$att['file_size'] / 1024, 1) ?> KB)</span>
              <a href="index.php?p=expense_receipt&id=<?= (int)$att['id'] ?>" target="_blank" class="btn btn-ghost btn-sm">View / Download</a>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>

    <div class="col-12 col-lg-6">
      <div class="card">
        <div class="card-hdr"><div class="card-title">Approval &amp; Activity History</div></div>
        <div class="card-body p0">
          <div class="table-wrap"><table class="tbl"><thead><tr><th>When</th><th>Action</th><th>By</th><th>Remarks</th></tr></thead><tbody>
            <?php foreach ($logRows as $lg): ?>
              <tr>
                <td class="text-xs"><?= dateTimeF((string)$lg['created_at']) ?></td>
                <td><span class="chip chip-blue"><?= e($lg['action']) ?></span></td>
                <td class="text-sm"><?= e($userMap[(int)$lg['actor_id']] ?? 'System') ?></td>
                <td class="text-xs"><?= e($lg['remarks'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody></table></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Record Payment Modal -->
  <div class="modal-overlay" id="expPayModal"><div class="modal"><div class="modal-hdr"><span class="modal-title">Record Expense Payment</span><button type="button" class="modal-x" onclick="closeModal('expPayModal')">&#x2715;</button></div>
    <form method="POST"><div class="modal-body">
      <?= csrfField() ?><input type="hidden" name="action" value="record_payment"><input type="hidden" name="expense_id" value="<?= $eid ?>">
      <div class="form-group"><label class="form-label">Payment Date</label><input class="form-control" type="date" name="payment_date" value="<?= date('Y-m-d') ?>" required></div>
      <div class="form-group"><label class="form-label">Amount (Balance: <?= money($exp['balance_amount']) ?>)</label><input class="form-control" type="number" step="0.01" max="<?= e($exp['balance_amount']) ?>" name="amount" value="<?= e($exp['balance_amount']) ?>" required></div>
      <div class="form-group"><label class="form-label">Payment Method</label><select class="form-control" name="payment_method"><?php foreach (EXPENSE_PAYMENT_METHODS as $mk => $ml): ?><option value="<?= $mk ?>" <?= $exp['payment_method'] === $mk ? 'selected' : '' ?>><?= $ml ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label class="form-label">Payment Account</label><input class="form-control" name="payment_account" value="<?= e((string)$exp['payment_account']) ?>" placeholder="e.g. HDFC Current A/C or Petty Cash"></div>
      <div class="form-group"><label class="form-label">Reference No</label><input class="form-control" name="reference_no"></div>
      <div class="form-group"><label class="form-label">Notes</label><input class="form-control" name="notes"></div>
    </div><div class="modal-foot"><button type="button" class="btn btn-ghost" onclick="closeModal('expPayModal')">Cancel</button><button type="submit" class="btn btn-primary">Record &amp; Post to Ledger</button></div></form>
  </div></div>

  <!-- Cancel / Reverse Modal -->
  <div class="modal-overlay" id="expRevModal"><div class="modal"><div class="modal-hdr"><span class="modal-title"><?= (float)$exp['paid_amount'] > 0 ? 'Reverse &amp; Cancel Expense' : 'Cancel Expense' ?></span><button type="button" class="modal-x" onclick="closeModal('expRevModal')">&#x2715;</button></div>
    <form method="POST"><div class="modal-body">
      <?= csrfField() ?><input type="hidden" name="action" value="cancel_reverse"><input type="hidden" name="expense_id" value="<?= $eid ?>">
      <div class="alert alert-warning"><span class="alert-body">Posted ledger entries are never deleted; an auditable offsetting reversal entry will be created if already paid.</span></div>
      <div class="form-group"><label class="form-label">Reason <span class="req">*</span></label><textarea class="form-control" name="reason" rows="2" required></textarea></div>
    </div><div class="modal-foot"><button type="button" class="btn btn-ghost" onclick="closeModal('expRevModal')">Close</button><button type="submit" class="btn btn-danger">Confirm</button></div></form>
  </div></div>
  <?php endif; ?>

<?php elseif ($tab === 'categories'): requireExpensePerm('expenses.manage_categories');
  $catRows = $pdo->query("
      SELECT c.*, COUNT(e.id) AS txn_count, COALESCE(SUM(CASE WHEN e.payment_status IN ('approved','paid','partially_paid','overdue') THEN e.total_amount ELSE 0 END), 0) AS total_spent
      FROM expense_categories c
      LEFT JOIN expenses e ON e.category_id = c.id
      GROUP BY c.id
      ORDER BY c.is_default DESC, c.name ASC
  ")->fetchAll(PDO::FETCH_ASSOC);
?>
  <div class="row g-3">
    <div class="col-12 col-lg-4">
      <div class="card"><div class="card-hdr"><div class="card-title">Add / Edit Category</div></div><div class="card-body">
        <form method="POST">
          <?= csrfField() ?><input type="hidden" name="action" value="save_category"><input type="hidden" name="cat_id" id="catEditId" value="0">
          <div class="form-group"><label class="form-label">Category Name <span class="req">*</span></label><input class="form-control" name="name" id="catEditName" required></div>
          <div class="form-group"><label class="form-label">Description</label><input class="form-control" name="description" id="catEditDesc"></div>
          <div class="form-group"><label class="form-label">Status</label><select class="form-control" name="is_active" id="catEditAct"><option value="1">Active</option><option value="0">Inactive</option></select></div>
          <button type="submit" class="btn btn-primary btn-sm">Save Category</button>
        </form>
      </div></div>
    </div>
    <div class="col-12 col-lg-8">
      <div class="card"><div class="card-hdr"><div class="card-title">Expense Categories (<?= count($catRows) ?>)</div></div><div class="card-body p0">
        <div class="table-wrap"><table class="tbl"><thead><tr><th>Name</th><th class="tc">Txns</th><th class="tr">Total Spent</th><th>Status</th><th class="tr">Actions</th></tr></thead><tbody>
          <?php foreach ($catRows as $cr): ?>
            <tr>
              <td><div class="fw-600"><?= e($cr['name']) ?></div><div class="text-xs text-muted"><?= e((string)$cr['description']) ?></div></td>
              <td class="tc"><span class="chip chip-gray"><?= (int)$cr['txn_count'] ?></span></td>
              <td class="tr fw-600"><?= money($cr['total_spent']) ?></td>
              <td><span class="chip <?= (int)$cr['is_active'] ? 'chip-green' : 'chip-gray' ?>"><?= (int)$cr['is_active'] ? 'Active' : 'Inactive' ?></span></td>
              <td class="tr">
                <button type="button" class="btn btn-ghost btn-sm" onclick="editCat(<?= (int)$cr['id'] ?>, <?= json_encode($cr['name']) ?>, <?= json_encode((string)$cr['description']) ?>, <?= (int)$cr['is_active'] ?>)">Edit</button>
                <?php if (!(int)$cr['is_default'] && (int)$cr['txn_count'] === 0): ?>
                  <form method="POST" style="display:inline" onsubmit="return confirm('Delete unused category?')"><?= csrfField() ?><input type="hidden" name="action" value="delete_category"><input type="hidden" name="cat_id" value="<?= (int)$cr['id'] ?>"><button type="submit" class="btn btn-danger btn-sm">Delete</button></form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody></table></div>
      </div></div>
    </div>
  </div>
  <script>
  function editCat(id, name, desc, act) {
    document.getElementById('catEditId').value = id;
    document.getElementById('catEditName').value = name;
    document.getElementById('catEditDesc').value = desc;
    document.getElementById('catEditAct').value = String(act);
  }
  </script>

<?php elseif ($tab === 'recurring'): requireExpensePerm('expenses.manage_recurring');
  $recs = $pdo->query("SELECT r.*, c.name AS category_name FROM recurring_expenses r JOIN expense_categories c ON c.id = r.category_id ORDER BY r.status ASC, r.next_due_date ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
  <div class="row g-3">
    <div class="col-12 col-lg-4">
      <div class="card"><div class="card-hdr"><div class="card-title">New Recurring Schedule</div></div><div class="card-body">
        <form method="POST">
          <?= csrfField() ?><input type="hidden" name="action" value="save_recurring">
          <div class="form-group"><label class="form-label">Title <span class="req">*</span></label><input class="form-control" name="title" placeholder="e.g. Monthly Shop Rent" required></div>
          <div class="form-group"><label class="form-label">Category <span class="req">*</span></label><select class="form-control" name="category_id"><?php foreach ($activeCats as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
          <div class="form-group"><label class="form-label">Payee</label><input class="form-control" name="payee_name"></div>
          <div class="form-row-2">
            <div class="form-group"><label class="form-label">Amount <span class="req">*</span></label><input class="form-control" type="number" step="0.01" name="amount" required></div>
            <div class="form-group"><label class="form-label">Tax</label><input class="form-control" type="number" step="0.01" name="tax_amount" value="0"></div>
          </div>
          <div class="form-row-2">
            <div class="form-group"><label class="form-label">Frequency</label><select class="form-control" name="frequency"><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly" selected>Monthly</option><option value="yearly">Yearly</option></select></div>
            <div class="form-group"><label class="form-label">Generated Status</label><select class="form-control" name="auto_status"><option value="pending_approval">Pending Approval</option><option value="draft">Draft</option></select></div>
          </div>
          <div class="form-row-2">
            <div class="form-group"><label class="form-label">Start Date <span class="req">*</span></label><input class="form-control" type="date" name="start_date" value="<?= date('Y-m-d') ?>" required></div>
            <div class="form-group"><label class="form-label">End Date</label><input class="form-control" type="date" name="end_date"></div>
          </div>
          <button type="submit" class="btn btn-primary btn-sm">Create Schedule</button>
        </form>
      </div></div>
    </div>
    <div class="col-12 col-lg-8">
      <div class="card">
        <div class="card-hdr">
          <div class="card-title">Recurring Schedules (<?= count($recs) ?>)</div>
          <form method="POST"><?= csrfField() ?><input type="hidden" name="action" value="generate_recurring"><button type="submit" class="btn btn-primary btn-sm">Generate Due Expenses Now</button></form>
        </div>
        <div class="card-body p0">
          <?php if (empty($recs)): ?><div class="empty-state"><p>No recurring schedules configured.</p></div>
          <?php else: ?><div class="table-wrap"><table class="tbl"><thead><tr><th>Title</th><th>Category</th><th>Frequency</th><th>Next Due</th><th class="tr">Amount</th><th>Status</th><th class="tr">Action</th></tr></thead><tbody>
            <?php foreach ($recs as $rc): ?>
              <tr>
                <td><div class="fw-600"><?= e($rc['title']) ?></div><div class="text-xs text-muted"><?= e($rc['payee_name'] ?: '—') ?></div></td>
                <td class="text-sm"><?= e($rc['category_name']) ?></td>
                <td class="text-sm"><?= e(ucfirst($rc['frequency'])) ?></td>
                <td class="text-sm"><?= dateF($rc['next_due_date']) ?></td>
                <td class="tr fw-600"><?= money($rc['total_amount']) ?></td>
                <td><span class="chip <?= $rc['status'] === 'active' ? 'chip-green' : 'chip-gray' ?>"><?= e(ucfirst($rc['status'])) ?></span></td>
                <td class="tr"><form method="POST"><?= csrfField() ?><input type="hidden" name="action" value="toggle_recurring"><input type="hidden" name="rec_id" value="<?= (int)$rc['id'] ?>"><button type="submit" class="btn btn-ghost btn-sm"><?= $rc['status'] === 'active' ? 'Pause' : 'Resume' ?></button></form></td>
              </tr>
            <?php endforeach; ?>
          </tbody></table></div><?php endif; ?>
        </div>
      </div>
    </div>
  </div>

<?php elseif ($tab === 'reports'):
  $rType = get('rtype', 'category');
  $rFd   = expValidDate(get('fd')) ? get('fd') : date('Y-m-01');
  $rTd   = expValidDate(get('td')) ? get('td') : date('Y-m-d');
  $realizedSql = "e.payment_status IN ('approved','paid','partially_paid','overdue')";
  $rTitle = '';
  $cols = []; $dataRows = [];

  if ($rType === 'daily') {
      $rTitle = 'Daily Expense Report';
      $cols = ['Date', 'Count', 'Total Amount', 'Paid'];
      $st = $pdo->prepare("SELECT e.expense_date c1, COUNT(*) c2, SUM(e.total_amount) c3, SUM(e.paid_amount) c4 FROM expenses e WHERE {$realizedSql} AND e.expense_date BETWEEN ? AND ? GROUP BY e.expense_date ORDER BY e.expense_date DESC");
      $st->execute([$rFd, $rTd]); $dataRows = $st->fetchAll(PDO::FETCH_NUM);
  } elseif ($rType === 'monthly') {
      $rTitle = 'Monthly Expense Report';
      $cols = ['Month', 'Count', 'Total Amount', 'Paid'];
      $st = $pdo->prepare("SELECT DATE_FORMAT(e.expense_date,'%Y-%m') c1, COUNT(*) c2, SUM(e.total_amount) c3, SUM(e.paid_amount) c4 FROM expenses e WHERE {$realizedSql} AND e.expense_date BETWEEN ? AND ? GROUP BY c1 ORDER BY c1 DESC");
      $st->execute([$rFd, $rTd]); $dataRows = $st->fetchAll(PDO::FETCH_NUM);
  } elseif ($rType === 'annual') {
      $rTitle = 'Annual Expense Report';
      $cols = ['Year', 'Count', 'Total Amount', 'Paid'];
      $st = $pdo->query("SELECT YEAR(e.expense_date) c1, COUNT(*) c2, SUM(e.total_amount) c3, SUM(e.paid_amount) c4 FROM expenses e WHERE {$realizedSql} GROUP BY c1 ORDER BY c1 DESC");
      $dataRows = $st->fetchAll(PDO::FETCH_NUM);
  } elseif ($rType === 'payment_method') {
      $rTitle = 'Payment-Method Expense Report';
      $cols = ['Method', 'Payments', 'Total Paid'];
      $st = $pdo->prepare("SELECT payment_method c1, COUNT(*) c2, SUM(amount) c3 FROM expense_payments WHERE entry_type='payment' AND payment_date BETWEEN ? AND ? GROUP BY payment_method ORDER BY c3 DESC");
      $st->execute([$rFd, $rTd]); $dataRows = $st->fetchAll(PDO::FETCH_NUM);
  } elseif ($rType === 'vendor') {
      $rTitle = 'Vendor / Payee-wise Expense Report';
      $cols = ['Payee', 'Count', 'Total Amount', 'Balance Due'];
      $st = $pdo->prepare("SELECT COALESCE(NULLIF(e.payee_name,''),'Unspecified') c1, COUNT(*) c2, SUM(e.total_amount) c3, SUM(e.balance_amount) c4 FROM expenses e WHERE {$realizedSql} AND e.expense_date BETWEEN ? AND ? GROUP BY c1 ORDER BY c3 DESC");
      $st->execute([$rFd, $rTd]); $dataRows = $st->fetchAll(PDO::FETCH_NUM);
  } elseif ($rType === 'outstanding') {
      $rTitle = 'Outstanding Expense Report';
      $cols = ['Expense No', 'Title', 'Due Date', 'Balance Due'];
      $st = $pdo->query("SELECT e.expense_no c1, e.title c2, COALESCE(e.due_date, e.expense_date) c3, e.balance_amount c4 FROM expenses e WHERE e.payment_status IN ('approved','partially_paid','overdue') AND e.balance_amount > 0 ORDER BY c3 ASC");
      $dataRows = $st->fetchAll(PDO::FETCH_NUM);
  } elseif ($rType === 'recurring') {
      $rTitle = 'Recurring Expense Report';
      $cols = ['Title', 'Frequency', 'Next Due', 'Amount'];
      $st = $pdo->query("SELECT title c1, frequency c2, next_due_date c3, total_amount c4 FROM recurring_expenses ORDER BY next_due_date ASC");
      $dataRows = $st->fetchAll(PDO::FETCH_NUM);
  } else {
      $rTitle = 'Category-wise Expense Report';
      $cols = ['Category', 'Count', 'Total Amount', 'Paid'];
      $st = $pdo->prepare("SELECT c.name c1, COUNT(*) c2, SUM(e.total_amount) c3, SUM(e.paid_amount) c4 FROM expenses e JOIN expense_categories c ON c.id=e.category_id WHERE {$realizedSql} AND e.expense_date BETWEEN ? AND ? GROUP BY c.id, c.name ORDER BY c3 DESC");
      $st->execute([$rFd, $rTd]); $dataRows = $st->fetchAll(PDO::FETCH_NUM);
  }
?>
  <div class="card mb-3"><div class="card-body" style="padding:12px 16px">
    <form method="GET" class="flex gap-2 flex-wrap items-end">
      <input type="hidden" name="p" value="expenses"><input type="hidden" name="tab" value="reports">
      <div><label class="form-label text-xs">Report Type</label><select class="form-control" name="rtype">
        <?php foreach (['category'=>'Category-wise','daily'=>'Daily','monthly'=>'Monthly','annual'=>'Annual','payment_method'=>'Payment Method','vendor'=>'Vendor / Payee','outstanding'=>'Outstanding','recurring'=>'Recurring'] as $rk => $rl): ?>
          <option value="<?= $rk ?>" <?= $rType === $rk ? 'selected' : '' ?>><?= $rl ?></option>
        <?php endforeach; ?>
      </select></div>
      <div><label class="form-label text-xs">From</label><input type="date" class="form-control" name="fd" value="<?= e($rFd) ?>"></div>
      <div><label class="form-label text-xs">To</label><input type="date" class="form-control" name="td" value="<?= e($rTd) ?>"></div>
      <button type="submit" class="btn btn-primary btn-sm">Run Report</button>
    </form>
  </div></div>
  <div class="card"><div class="card-hdr"><div class="card-title"><?= e($rTitle) ?></div></div><div class="card-body p0">
    <?php if (empty($dataRows)): ?><div class="empty-state"><p>No records for this report criteria.</p></div>
    <?php else: ?><div class="table-wrap"><table class="tbl"><thead><tr><?php foreach ($cols as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead><tbody>
      <?php foreach ($dataRows as $dr): ?><tr><?php foreach ($dr as $idx => $val): ?><td class="<?= $idx >= 2 && is_numeric($val) ? 'fw-600' : '' ?>"><?= $idx >= 2 && is_numeric($val) ? money($val) : e((string)$val) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </div></div>

<?php else: // ── Tab: Expenses List ────────────────────────────────────────
  $curPage = max(1, getInt('page', 1));
  $totalCntStmt = $pdo->prepare("SELECT COUNT(*) FROM expenses e WHERE {$whereSql}");
  $totalCntStmt->execute($params);
  $totalRows = (int)$totalCntStmt->fetchColumn();
  $totalPages = max(1, (int)ceil($totalRows / PER_PAGE));
  if ($curPage > $totalPages) $curPage = $totalPages;
  $offset = ($curPage - 1) * PER_PAGE;

  $listStmt = $pdo->prepare("
      SELECT e.*, c.name AS category_name
      FROM expenses e
      JOIN expense_categories c ON c.id = e.category_id
      WHERE {$whereSql}
      ORDER BY e.expense_date DESC, e.id DESC
      LIMIT " . (int)PER_PAGE . " OFFSET " . (int)$offset
  );
  $listStmt->execute($params);
  $expRows = $listStmt->fetchAll(PDO::FETCH_ASSOC);
?>
  <div class="card mb-3"><div class="card-body" style="padding:12px 16px">
    <form method="GET" class="flex gap-2 flex-wrap items-end">
      <input type="hidden" name="p" value="expenses"><input type="hidden" name="tab" value="list">
      <div style="flex:1;min-width:180px"><label class="form-label text-xs">Search</label><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Title, EXP-#, Payee, Ref"></div>
      <div><label class="form-label text-xs">Category</label><select class="form-control" name="category_id"><option value="0">All Categories</option><?php foreach ($allCats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $catFilt === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div><label class="form-label text-xs">Status</label><select class="form-control" name="status"><option value="">All Statuses</option><?php foreach (EXPENSE_STATUSES as $sk => $sm): ?><option value="<?= $sk ?>" <?= $stFilt === $sk ? 'selected' : '' ?>><?= e($sm['label']) ?></option><?php endforeach; ?></select></div>
      <div><label class="form-label text-xs">From</label><input type="date" class="form-control" name="fd" value="<?= e($fd) ?>"></div>
      <div><label class="form-label text-xs">To</label><input type="date" class="form-control" name="td" value="<?= e($td) ?>"></div>
      <button type="submit" class="btn btn-primary btn-sm">Filter</button>
      <a href="index.php?p=expenses&tab=list" class="btn btn-ghost btn-sm">Reset</a>
    </form>
  </div></div>

  <div class="card"><div class="card-body p0">
    <?php if (empty($expRows)): ?>
      <div class="empty-state"><p>No expenses found matching your criteria.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="tbl">
      <thead><tr><th>Expense ID</th><th>Title</th><th>Category</th><th>Payee</th><th>Date</th><th class="tr">Amount</th><th>Method</th><th>Status</th><th>Created By</th><th class="tr">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($expRows as $r):
          $sm = EXPENSE_STATUSES[$r['payment_status']] ?? ['label' => $r['payment_status'], 'chip' => 'chip-gray'];
        ?>
        <tr>
          <td><span class="chip chip-blue"><?= e($r['expense_no']) ?></span></td>
          <td><div class="fw-600"><?= e($r['title']) ?></div><?php if ($r['reference_no']): ?><div class="text-xs text-muted">Ref: <?= e($r['reference_no']) ?></div><?php endif; ?></td>
          <td class="text-sm"><?= e($r['category_name']) ?></td>
          <td class="text-sm"><?= e($r['payee_name'] ?: '—') ?></td>
          <td class="text-sm"><?= dateF($r['expense_date']) ?></td>
          <td class="tr"><div class="fw-600"><?= money($r['total_amount']) ?></div><?php if ((float)$r['balance_amount'] > 0 && (float)$r['paid_amount'] > 0): ?><div class="text-xs text-muted">Bal: <?= money($r['balance_amount']) ?></div><?php endif; ?></td>
          <td class="text-sm"><?= e(EXPENSE_PAYMENT_METHODS[$r['payment_method']] ?? $r['payment_method']) ?></td>
          <td><span class="chip <?= e($sm['chip']) ?>"><?= e($sm['label']) ?></span></td>
          <td class="text-xs"><?= e($userMap[(int)$r['created_by']] ?? 'System') ?></td>
          <td class="tr"><a href="index.php?p=expenses&tab=view&id=<?= (int)$r['id'] ?>" class="btn btn-ghost btn-sm">Details</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if ($totalPages > 1): ?>
      <div class="pager" style="padding:12px 16px;border-top:1px solid var(--g3);display:flex;justify-content:space-between;align-items:center">
        <span class="text-xs text-muted">Page <?= $curPage ?> of <?= $totalPages ?> (<?= $totalRows ?> total)</span>
        <div class="flex gap-2">
          <?php $qb = 'index.php?p=expenses&tab=list&q='.urlencode($q).'&category_id='.$catFilt.'&status='.urlencode($stFilt).'&fd='.urlencode($fd).'&td='.urlencode($td); ?>
          <?php if ($curPage > 1): ?><a href="<?= $qb ?>&page=<?= $curPage - 1 ?>" class="btn btn-ghost btn-sm">&larr; Prev</a><?php endif; ?>
          <?php if ($curPage < $totalPages): ?><a href="<?= $qb ?>&page=<?= $curPage + 1 ?>" class="btn btn-ghost btn-sm">Next &rarr;</a><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
    <?php endif; ?>
  </div></div>
<?php endif; ?>

<!-- Add Expense Modal -->
<?php if (hasExpensePerm('expenses.create')): ?>
<div class="modal-overlay" id="expCreateModal">
  <div class="modal modal-lg">
    <div class="modal-hdr"><span class="modal-title">Add Operating Expense</span><button type="button" class="modal-x" onclick="closeModal('expCreateModal')">&#x2715;</button></div>
    <form method="POST" enctype="multipart/form-data">
      <div class="modal-body">
        <?= csrfField() ?><input type="hidden" name="action" value="create_expense">
        <div class="erp-section-label mb-2">Basic Information</div>
        <div class="form-row-2">
          <div class="form-group"><label class="form-label">Expense Title <span class="req">*</span></label><input class="form-control" name="title" required placeholder="e.g. November Shop Rent"></div>
          <div class="form-group"><label class="form-label">Expense Category <span class="req">*</span></label><select class="form-control" name="category_id" required><?php foreach ($activeCats as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
          <div class="form-group"><label class="form-label">Expense Date <span class="req">*</span></label><input class="form-control" type="date" name="expense_date" value="<?= date('Y-m-d') ?>" required></div>
          <div class="form-group"><label class="form-label">Due Date</label><input class="form-control" type="date" name="due_date"></div>
          <div class="form-group"><label class="form-label">Vendor / Payee Name</label><input class="form-control" name="payee_name" placeholder="Landlord / Utility / Staff"></div>
          <div class="form-group"><label class="form-label">Reference / Bill No</label><input class="form-control" name="reference_no"></div>
        </div>
        <div class="form-group"><label class="form-label">Description</label><input class="form-control" name="description"></div>

        <div class="erp-section-label mb-2 mt-2">Financial &amp; Payment Details</div>
        <div class="form-row-2">
          <div class="form-group"><label class="form-label">Amount <span class="req">*</span></label><input class="form-control" type="number" step="0.01" min="0.01" name="amount" id="expAddAmt" oninput="calcExpTotal()" required></div>
          <div class="form-group"><label class="form-label">Tax Amount</label><input class="form-control" type="number" step="0.01" min="0" name="tax_amount" id="expAddTax" value="0" oninput="calcExpTotal()"></div>
          <div class="form-group"><label class="form-label">Total Amount</label><input class="form-control" type="text" id="expAddTotal" value="0.00" readonly></div>
          <div class="form-group"><label class="form-label">Payment Method</label><select class="form-control" name="payment_method"><?php foreach (EXPENSE_PAYMENT_METHODS as $mk => $ml): ?><option value="<?= $mk ?>"><?= $ml ?></option><?php endforeach; ?></select></div>
          <div class="form-group"><label class="form-label">Payment Account</label><input class="form-control" name="payment_account" placeholder="Cash in Hand / Bank A/C"></div>
          <div class="form-group"><label class="form-label">Initial Status</label><select class="form-control" name="payment_status">
            <option value="pending_approval">Pending Approval</option>
            <option value="draft">Draft</option>
            <?php if (hasExpensePerm('expenses.approve')): ?><option value="approved">Approved (Unpaid)</option><?php endif; ?>
            <?php if (hasExpensePerm('expenses.approve') && hasExpensePerm('expenses.record_payment')): ?><option value="paid">Approved &amp; Paid Now</option><?php endif; ?>
          </select></div>
        </div>

        <div class="erp-section-label mb-2 mt-2">Additional Information</div>
        <div class="form-row-2">
          <div class="form-group"><label class="form-label">Receipt / Invoice (PDF, JPG, PNG, WEBP, max 5MB)</label><input class="form-control" type="file" name="receipt" accept=".pdf,.jpg,.jpeg,.png,.webp"></div>
          <div class="form-group"><label class="form-label">Internal Notes</label><input class="form-control" name="notes"></div>
        </div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" onclick="closeModal('expCreateModal')">Cancel</button><button type="submit" class="btn btn-primary">Save Expense</button></div>
    </form>
  </div>
</div>
<script>
function calcExpTotal() {
  var a = parseFloat(document.getElementById('expAddAmt').value || 0);
  var t = parseFloat(document.getElementById('expAddTax').value || 0);
  document.getElementById('expAddTotal').value = (a + t).toFixed(2);
}
</script>
<?php endif; ?>

<?php adminFooter(); ?>
