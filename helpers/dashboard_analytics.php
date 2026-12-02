<?php
/**
 * BarakMediQ - Date-Wise Dashboard Analytics Helper
 * Provides validated date-range parsing, period comparison, and
 * parameterized MySQL aggregation (with JsonDB fallback).
 */

/**
 * Validate a Y-m-d date string strictly.
 */
function dashValidDate(string $d): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return false;
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

/**
 * Parse and validate dashboard date range from request parameters.
 * Returns ['ok'=>bool, 'error'=>string|null, 'preset'=>string, 'start'=>string, 'end'=>string,
 *          'label'=>string, 'prev_start'=>string, 'prev_end'=>string, 'prev_label'=>string, 'days'=>int]
 */
function parseDashboardDateRange(array $input, string $defaultPreset = 'last30'): array {
    $allowedPresets = [
        'today', 'yesterday', 'last7', 'last30',
        'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'custom'
    ];
    $preset = strtolower(trim((string)($input['preset'] ?? $defaultPreset)));
    if (!in_array($preset, $allowedPresets, true)) {
        $preset = $defaultPreset;
    }

    $todayDt = new DateTime('today'); // Uses Asia/Kolkata configured in config/app.php
    $today   = $todayDt->format('Y-m-d');
    $start   = $today;
    $end     = $today;
    $label   = 'Today';
    $error   = null;

    switch ($preset) {
        case 'today':
            $start = $today;
            $end   = $today;
            $label = 'Today (' . $todayDt->format('d M Y') . ')';
            break;

        case 'yesterday':
            $y = (clone $todayDt)->modify('-1 day');
            $start = $end = $y->format('Y-m-d');
            $label = 'Yesterday (' . $y->format('d M Y') . ')';
            break;

        case 'last7':
            $s = (clone $todayDt)->modify('-6 days');
            $start = $s->format('Y-m-d');
            $end   = $today;
            $label = 'Last 7 Days';
            break;

        case 'last30':
            $s = (clone $todayDt)->modify('-29 days');
            $start = $s->format('Y-m-d');
            $end   = $today;
            $label = 'Last 30 Days';
            break;

        case 'this_week':
            // Monday to Today (or Sunday-based ISO week: Monday = 1)
            $s = (clone $todayDt)->modify('monday this week');
            $start = $s->format('Y-m-d');
            $end   = $today;
            $label = 'This Week';
            break;

        case 'last_week':
            $s = (clone $todayDt)->modify('monday last week');
            $e = (clone $todayDt)->modify('sunday last week');
            $start = $s->format('Y-m-d');
            $end   = $e->format('Y-m-d');
            $label = 'Last Week';
            break;

        case 'this_month':
            $s = (clone $todayDt)->modify('first day of this month');
            $start = $s->format('Y-m-d');
            $end   = $today;
            $label = 'This Month (' . $todayDt->format('M Y') . ')';
            break;

        case 'last_month':
            $s = (clone $todayDt)->modify('first day of last month');
            $e = (clone $todayDt)->modify('last day of last month');
            $start = $s->format('Y-m-d');
            $end   = $e->format('Y-m-d');
            $label = 'Last Month (' . $s->format('M Y') . ')';
            break;

        case 'this_year':
            $start = $todayDt->format('Y') . '-01-01';
            $end   = $today;
            $label = 'This Year (' . $todayDt->format('Y') . ')';
            break;

        case 'custom':
            $rawStart = trim((string)($input['start_date'] ?? ''));
            $rawEnd   = trim((string)($input['end_date'] ?? ''));
            if (!dashValidDate($rawStart) || !dashValidDate($rawEnd)) {
                $error = 'Invalid custom date format. Please select valid Start and End dates (YYYY-MM-DD).';
            } elseif ($rawStart > $rawEnd) {
                $error = 'Start date cannot be later than End date.';
            } else {
                $start = $rawStart;
                $end   = $rawEnd;
                $sDt = new DateTime($start);
                $eDt = new DateTime($end);
                $label = $sDt->format('d M Y') . ' – ' . $eDt->format('d M Y');
            }
            if ($error !== null) {
                // Fallback safely to default preset range while surfacing error
                $s = (clone $todayDt)->modify('-29 days');
                $start = $s->format('Y-m-d');
                $end   = $today;
                $label = 'Last 30 Days (Fallback)';
            }
            break;
    }

    $sDt  = new DateTime($start);
    $eDt  = new DateTime($end);
    $days = (int)$sDt->diff($eDt)->days + 1;

    // Comparison period: equal-length preceding period
    if ($preset === 'this_month') {
        $ps = (clone $sDt)->modify('first day of last month');
        $pe = (clone $ps)->modify('+' . ($days - 1) . ' days');
        $lastDayPrevMonth = (clone $sDt)->modify('last day of last month');
        if ($pe > $lastDayPrevMonth) $pe = $lastDayPrevMonth;
    } elseif ($preset === 'last_month') {
        $ps = (clone $sDt)->modify('first day of last month');
        $pe = (clone $ps)->modify('last day of this month');
    } else {
        $pe = (clone $sDt)->modify('-1 day');
        $ps = (clone $pe)->modify('-' . ($days - 1) . ' days');
    }

    return [
        'ok'         => $error === null,
        'error'      => $error,
        'preset'     => $preset,
        'start'      => $start,
        'end'        => $end,
        'label'      => $label,
        'days'       => $days,
        'prev_start' => $ps->format('Y-m-d'),
        'prev_end'   => $pe->format('Y-m-d'),
        'prev_label' => $ps->format('d M Y') . ($ps->format('Y-m-d') !== $pe->format('Y-m-d') ? ' – ' . $pe->format('d M Y') : ''),
    ];
}

/**
 * Compute safe percentage delta between current and previous period.
 * Returns null if previous is 0 (mathematically undefined).
 */
function dashPeriodDelta(float $current, float $previous): ?array {
    if (abs($previous) < 0.0001) {
        return null;
    }
    $pct = round((($current - $previous) / abs($previous)) * 100, 1);
    return [
        'pct'       => $pct,
        'direction' => $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat'),
        'formatted' => ($pct > 0 ? '+' : '') . $pct . '%',
    ];
}

/**
 * Compute all period-filtered financial, sales, purchase, chart, top medicines,
 * and paginated recent sales data using parameterized PDO queries.
 */
function getDashboardPeriodData($db, array $range, int $page = 1, int $perPage = 8): array {
    $start     = $range['start'];
    $end       = $range['end'];
    $prevStart = $range['prev_start'];
    $prevEnd   = $range['prev_end'];
    $page      = max(1, $page);
    $perPage   = max(1, min(50, $perPage));
    $offset    = ($page - 1) * $perPage;

    if ($db instanceof MySQLDB) {
        $pdo = $db->pdo();

        // 1. Sales aggregation for a date window
        $fetchSalesAgg = function (string $s, string $e) use ($pdo): array {
            $stmt = $pdo->prepare("
                SELECT
                    COUNT(*) AS sale_count,
                    COALESCE(SUM(grand_total + COALESCE(discount_amount, 0)), 0) AS gross_sales,
                    COALESCE(SUM(COALESCE(discount_amount, 0)), 0) AS total_discounts,
                    COALESCE(SUM(COALESCE(gst_amount, 0)), 0) AS total_gst,
                    COALESCE(SUM(grand_total), 0) AS net_sales,
                    COALESCE(SUM(paid_amount), 0) AS paid_total,
                    COALESCE(SUM(due_amount), 0) AS due_total,
                    COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_method,'cash')) = 'cash' THEN grand_total ELSE 0 END), 0) AS cash_sales,
                    COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_method,'')) = 'upi' THEN grand_total ELSE 0 END), 0) AS upi_sales,
                    COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_method,'')) = 'card' THEN grand_total ELSE 0 END), 0) AS card_sales,
                    COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_method,'')) = 'credit' OR due_amount > 0 THEN due_amount ELSE 0 END), 0) AS credit_due_sales,
                    COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_method,'')) NOT IN ('cash','upi','card','credit') THEN grand_total ELSE 0 END), 0) AS other_sales
                FROM sales
                WHERE sale_date BETWEEN ? AND ?
            ");
            $stmt->execute([$s, $e]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        };

        // 2. Processed returns aggregation (using updated_at if processed later, else created_at)
        $fetchRetAgg = function (string $s, string $e) use ($pdo): array {
            $stmt = $pdo->prepare("
                SELECT
                    COUNT(*) AS ret_count,
                    COALESCE(SUM(refund_amount), 0) AS ret_refund
                FROM returns
                WHERE status = 'processed'
                  AND DATE(COALESCE(updated_at, created_at)) BETWEEN ? AND ?
            ");
            $stmt->execute([$s, $e]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        };

        // 3. COGS aggregation using historical batch purchase_price snapshot on sales_items
        $fetchCogs = function (string $s, string $e) use ($pdo): float {
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(COALESCE(NULLIF(si.purchase_price, 0), b.purchase_price, 0) * si.quantity), 0) AS cogs
                FROM sales_items si
                INNER JOIN sales s ON s.id = si.sale_id
                LEFT JOIN batches b ON b.id = si.batch_id
                WHERE s.sale_date BETWEEN ? AND ?
            ");
            $stmt->execute([$s, $e]);
            $grossCogs = (float)$stmt->fetchColumn();

            // Subtract COGS of restocked items from processed returns in the same period
            $retStmt = $pdo->prepare("
                SELECT COALESCE(SUM(COALESCE(NULLIF(si.purchase_price, 0), b.purchase_price, 0) * ri.quantity), 0) AS restocked_cogs
                FROM return_items ri
                INNER JOIN returns r ON r.id = ri.return_id
                INNER JOIN sales_items si ON si.id = ri.sale_item_id
                LEFT JOIN batches b ON b.id = si.batch_id
                WHERE r.status = 'processed'
                  AND r.stock_adjusted = 1
                  AND DATE(COALESCE(r.updated_at, r.created_at)) BETWEEN ? AND ?
            ");
            $retStmt->execute([$s, $e]);
            $restockedCogs = (float)$retStmt->fetchColumn();

            return max(0.0, round($grossCogs - $restockedCogs, 2));
        };

        // 4. Purchase Orders aggregation (only 'received' count as confirmed received purchases)
        $fetchPurchaseAgg = function (string $s, string $e) use ($pdo): array {
            $poStmt = $pdo->prepare("
                SELECT
                    COUNT(*) AS total_pos,
                    COALESCE(SUM(total), 0) AS total_po_value,
                    SUM(CASE WHEN status IN ('pending','price_updated','confirmed','shipped') THEN 1 ELSE 0 END) AS pending_pos,
                    COALESCE(SUM(CASE WHEN status IN ('pending','price_updated','confirmed','shipped') THEN total ELSE 0 END), 0) AS pending_po_value,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_pos
                FROM purchase_orders
                WHERE po_date BETWEEN ? AND ?
            ");
            $poStmt->execute([$s, $e]);
            $poRow = $poStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $recStmt = $pdo->prepare("
                SELECT
                    COUNT(*) AS received_pos,
                    COALESCE(SUM(total), 0) AS received_value
                FROM purchase_orders
                WHERE status = 'received'
                  AND DATE(COALESCE(received_at, po_date)) BETWEEN ? AND ?
            ");
            $recStmt->execute([$s, $e]);
            $recRow = $recStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            return array_merge($poRow, $recRow);
        };

        $curSales  = $fetchSalesAgg($start, $end);
        $prevSales = $fetchSalesAgg($prevStart, $prevEnd);

        $curRet    = $fetchRetAgg($start, $end);
        $prevRet   = $fetchRetAgg($prevStart, $prevEnd);

        $curCogs   = $fetchCogs($start, $end);
        $prevCogs  = $fetchCogs($prevStart, $prevEnd);

        $curPurch  = $fetchPurchaseAgg($start, $end);
        $prevPurch = $fetchPurchaseAgg($prevStart, $prevEnd);

        // Pending returns (current awaiting approval — informational)
        $pendingRetCount = (int)$pdo->query("SELECT COUNT(*) FROM returns WHERE status = 'pending'")->fetchColumn();

        // 5. Chart Buckets (Daily <= 31 days, Monthly > 31 days)
        $useMonthly = ($range['days'] > 31);
        $bucketExprSales = $useMonthly ? "DATE_FORMAT(s.sale_date, '%Y-%m')" : "s.sale_date";
        $bucketExprRet   = $useMonthly ? "DATE_FORMAT(DATE(COALESCE(updated_at, created_at)), '%Y-%m')" : "DATE(COALESCE(updated_at, created_at))";

        $chartSalesStmt = $pdo->prepare("
            SELECT {$bucketExprSales} AS grp, COALESCE(SUM(s.grand_total), 0) AS net_sales
            FROM sales s
            WHERE s.sale_date BETWEEN ? AND ?
            GROUP BY grp
            ORDER BY grp ASC
        ");
        $chartSalesStmt->execute([$start, $end]);
        $salesMap = [];
        foreach ($chartSalesStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $salesMap[$r['grp']] = (float)$r['net_sales'];
        }

        $chartCogsStmt = $pdo->prepare("
            SELECT {$bucketExprSales} AS grp,
                   COALESCE(SUM(COALESCE(NULLIF(si.purchase_price, 0), b.purchase_price, 0) * si.quantity), 0) AS cogs
            FROM sales_items si
            INNER JOIN sales s ON s.id = si.sale_id
            LEFT JOIN batches b ON b.id = si.batch_id
            WHERE s.sale_date BETWEEN ? AND ?
            GROUP BY grp
        ");
        $chartCogsStmt->execute([$start, $end]);
        $cogsMap = [];
        foreach ($chartCogsStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cogsMap[$r['grp']] = (float)$r['cogs'];
        }

        $chartRetStmt = $pdo->prepare("
            SELECT {$bucketExprRet} AS grp, COALESCE(SUM(refund_amount), 0) AS ref
            FROM returns
            WHERE status = 'processed'
              AND DATE(COALESCE(updated_at, created_at)) BETWEEN ? AND ?
            GROUP BY grp
        ");
        $chartRetStmt->execute([$start, $end]);
        $retMap = [];
        foreach ($chartRetStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $retMap[$r['grp']] = (float)$r['ref'];
        }

        $chartLabels = [];
        $chartRev    = [];
        $chartProfit = [];

        if ($useMonthly) {
            $cursor = new DateTime(substr($start, 0, 7) . '-01');
            $endMon = new DateTime(substr($end, 0, 7) . '-01');
            while ($cursor <= $endMon) {
                $key = $cursor->format('Y-m');
                $rev = round(($salesMap[$key] ?? 0.0) - ($retMap[$key] ?? 0.0), 2);
                $gp  = round($rev - ($cogsMap[$key] ?? 0.0), 2);
                $chartLabels[] = $cursor->format('M Y');
                $chartRev[]    = $rev;
                $chartProfit[] = $gp;
                $cursor->modify('+1 month');
            }
        } else {
            $cursor = new DateTime($start);
            $endDt  = new DateTime($end);
            while ($cursor <= $endDt) {
                $key = $cursor->format('Y-m-d');
                $rev = round(($salesMap[$key] ?? 0.0) - ($retMap[$key] ?? 0.0), 2);
                $gp  = round($rev - ($cogsMap[$key] ?? 0.0), 2);
                $chartLabels[] = $range['days'] <= 7 ? $cursor->format('D d') : $cursor->format('d M');
                $chartRev[]    = $rev;
                $chartProfit[] = $gp;
                $cursor->modify('+1 day');
            }
        }

        // 6. Top 5 Selling Medicines in date range
        $topStmt = $pdo->prepare("
            SELECT si.medicine_id, COALESCE(m.name, 'Unknown') AS med_name,
                   SUM(si.quantity) AS units_sold,
                   COALESCE(SUM(si.price), 0) AS item_revenue
            FROM sales_items si
            INNER JOIN sales s ON s.id = si.sale_id
            LEFT JOIN medicines m ON m.id = si.medicine_id
            WHERE s.sale_date BETWEEN ? AND ?
            GROUP BY si.medicine_id, m.name
            ORDER BY units_sold DESC
            LIMIT 5
        ");
        $topStmt->execute([$start, $end]);
        $topMeds = $topStmt->fetchAll(PDO::FETCH_ASSOC);

        // 7. Paginated Recent Sales in date range
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM sales WHERE sale_date BETWEEN ? AND ?");
        $cntStmt->execute([$start, $end]);
        $totalRecentCount = (int)$cntStmt->fetchColumn();

        $recentStmt = $pdo->prepare("
            SELECT s.id, s.sale_date, s.customer_id, s.grand_total, s.total_amount, s.gst_amount,
                   s.payment_method, s.payment_status, s.due_amount,
                   COALESCE(c.name, 'Walk-in') AS customer_name,
                   (SELECT COUNT(*) FROM sales_items si WHERE si.sale_id = s.id) AS item_count
            FROM sales s
            LEFT JOIN customers c ON c.id = s.customer_id
            WHERE s.sale_date BETWEEN ? AND ?
            ORDER BY s.sale_date DESC, s.id DESC
            LIMIT ? OFFSET ?
        ");
        $recentStmt->bindValue(1, $start);
        $recentStmt->bindValue(2, $end);
        $recentStmt->bindValue(3, $perPage, PDO::PARAM_INT);
        $recentStmt->bindValue(4, $offset, PDO::PARAM_INT);
        $recentStmt->execute();
        $recentSales = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

        // 8. Operating Expenses in selected date range (separate from Purchase Orders / COGS)
        $curOpExp = ['op_total'=>0,'op_paid'=>0,'op_unpaid'=>0,'op_count'=>0];
        $prevOpExpTotal = 0.0;
        $topExpCats = [];
        try {
            $expRealized = "payment_status IN ('approved','paid','partially_paid','overdue')";
            $expStmt = $pdo->prepare("
                SELECT
                    COALESCE(SUM(total_amount), 0) AS op_total,
                    COALESCE(SUM(paid_amount), 0) AS op_paid,
                    COALESCE(SUM(balance_amount), 0) AS op_unpaid,
                    COUNT(*) AS op_count
                FROM expenses
                WHERE {$expRealized} AND expense_date BETWEEN ? AND ?
            ");
            $expStmt->execute([$start, $end]);
            $curOpExp = $expStmt->fetch(PDO::FETCH_ASSOC) ?: $curOpExp;

            $expPrevStmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM expenses WHERE {$expRealized} AND expense_date BETWEEN ? AND ?");
            $expPrevStmt->execute([$prevStart, $prevEnd]);
            $prevOpExpTotal = (float)$expPrevStmt->fetchColumn();

            $expCatStmt = $pdo->prepare("
                SELECT c.name AS cat_name, COALESCE(SUM(e.total_amount), 0) AS cat_total
                FROM expenses e
                JOIN expense_categories c ON c.id = e.category_id
                WHERE e.{$expRealized} AND e.expense_date BETWEEN ? AND ?
                GROUP BY c.id, c.name
                ORDER BY cat_total DESC
                LIMIT 5
            ");
            $expCatStmt->execute([$start, $end]);
            $topExpCats = $expCatStmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('BarakMediQ dashboard expenses query error: ' . $e->getMessage());
        }

    } else {
        // JsonDB fallback (only when storage driver is 'json')
        $allSales = $db->table('sales');
        $allItems = $db->table('sales_items');
        $allRets  = $db->table('returns');
        $allPOs   = $db->table('purchase_orders');
        $batches  = $db->table('batches');
        $meds     = $db->table('medicines');
        $custs    = $db->table('customers');

        $bCost = [];
        foreach ($batches as $b) $bCost[(int)$b['id']] = (float)($b['purchase_price'] ?? 0);
        $medMap = [];
        foreach ($meds as $m) $medMap[(int)$m['id']] = $m['name'] ?? 'Unknown';
        $custMap = [];
        foreach ($custs as $c) $custMap[(int)$c['id']] = $c['name'] ?? 'Walk-in';

        $inRange = fn(string $d, string $s, string $e) => ($d !== '' && $d >= $s && $d <= $e);

        $calcWindow = function (string $s, string $e) use ($allSales, $allItems, $allRets, $allPOs, $bCost, $inRange): array {
            $sRows = array_filter($allSales, fn($x) => $inRange($x['sale_date'] ?? '', $s, $e));
            $sIds  = array_flip(array_map(fn($x) => (int)$x['id'], $sRows));
            $grossSales = 0; $disc = 0; $gst = 0; $netSales = 0; $paid = 0; $due = 0;
            $cash = 0; $upi = 0; $card = 0; $cred = 0; $other = 0;
            foreach ($sRows as $row) {
                $gt = (float)($row['grand_total'] ?? 0);
                $da = (float)($row['discount_amount'] ?? 0);
                $grossSales += $gt + $da;
                $disc       += $da;
                $gst        += (float)($row['gst_amount'] ?? 0);
                $netSales   += $gt;
                $paid       += (float)($row['paid_amount'] ?? 0);
                $du          = (float)($row['due_amount'] ?? 0);
                $due        += $du;
                $pm = strtolower((string)($row['payment_method'] ?? 'cash'));
                if ($pm === 'cash') $cash += $gt;
                elseif ($pm === 'upi') $upi += $gt;
                elseif ($pm === 'card') $card += $gt;
                elseif ($pm !== 'credit') $other += $gt;
                if ($pm === 'credit' || $du > 0) $cred += $du;
            }
            $rRows = array_filter($allRets, fn($r) => ($r['status'] ?? '') === 'processed' && $inRange(substr((string)($r['updated_at'] ?? $r['created_at'] ?? ''), 0, 10), $s, $e));
            $retRef = array_sum(array_column(array_values($rRows), 'refund_amount'));
            $cogs = 0.0;
            foreach ($allItems as $si) {
                if (isset($sIds[(int)($si['sale_id'] ?? 0)])) {
                    $pp = (float)($si['purchase_price'] ?? 0);
                    if ($pp <= 0) $pp = $bCost[(int)($si['batch_id'] ?? 0)] ?? 0.0;
                    $cogs += $pp * (int)($si['quantity'] ?? 0);
                }
            }
            $poIn = array_filter($allPOs, fn($p) => $inRange($p['po_date'] ?? '', $s, $e));
            $poRec = array_filter($allPOs, fn($p) => ($p['status'] ?? '') === 'received' && $inRange(substr((string)($p['received_at'] ?? $p['po_date'] ?? ''), 0, 10), $s, $e));
            return [
                'sales' => [
                    'sale_count' => count($sRows), 'gross_sales' => $grossSales, 'total_discounts' => $disc,
                    'total_gst' => $gst, 'net_sales' => $netSales, 'paid_total' => $paid, 'due_total' => $due,
                    'cash_sales' => $cash, 'upi_sales' => $upi, 'card_sales' => $card, 'credit_due_sales' => $cred, 'other_sales' => $other,
                ],
                'ret'   => ['ret_count' => count($rRows), 'ret_refund' => (float)$retRef],
                'cogs'  => round($cogs, 2),
                'purch' => [
                    'total_pos' => count($poIn), 'total_po_value' => array_sum(array_column(array_values($poIn), 'total')),
                    'pending_pos' => count(array_filter($poIn, fn($p) => in_array($p['status'] ?? '', ['pending','price_updated','confirmed','shipped'], true))),
                    'received_pos' => count($poRec), 'received_value' => array_sum(array_column(array_values($poRec), 'total')),
                ],
            ];
        };

        $wCur  = $calcWindow($start, $end);
        $wPrev = $calcWindow($prevStart, $prevEnd);
        $curSales  = $wCur['sales'];  $prevSales = $wPrev['sales'];
        $curRet    = $wCur['ret'];    $prevRet   = $wPrev['ret'];
        $curCogs   = $wCur['cogs'];   $prevCogs  = $wPrev['cogs'];
        $curPurch  = $wCur['purch'];  $prevPurch = $wPrev['purch'];
        $pendingRetCount = count(array_filter($allRets, fn($r) => ($r['status'] ?? '') === 'pending'));

        // Chart + Top meds + Recent sales
        $filteredSales = array_values(array_filter($allSales, fn($x) => $inRange($x['sale_date'] ?? '', $start, $end)));
        usort($filteredSales, fn($a, $b) => strcmp($b['sale_date'] ?? '', $a['sale_date'] ?? '') ?: ((int)$b['id'] <=> (int)$a['id']));
        $totalRecentCount = count($filteredSales);
        $pageSales = array_slice($filteredSales, $offset, $perPage);
        $recentSales = [];
        foreach ($pageSales as $s) {
            $sid = (int)$s['id'];
            $recentSales[] = array_merge($s, [
                'customer_name' => $custMap[(int)($s['customer_id'] ?? 0)] ?? 'Walk-in',
                'item_count'    => count(array_filter($allItems, fn($si) => (int)($si['sale_id'] ?? 0) === $sid)),
            ]);
        }

        $topMeds = [];
        $medAgg = [];
        $sIdsMap = array_flip(array_map(fn($x) => (int)$x['id'], $filteredSales));
        foreach ($allItems as $si) {
            if (isset($sIdsMap[(int)($si['sale_id'] ?? 0)])) {
                $mid = (int)($si['medicine_id'] ?? 0);
                if (!isset($medAgg[$mid])) $medAgg[$mid] = ['medicine_id' => $mid, 'med_name' => $medMap[$mid] ?? 'Unknown', 'units_sold' => 0, 'item_revenue' => 0.0];
                $medAgg[$mid]['units_sold'] += (int)($si['quantity'] ?? 0);
                $medAgg[$mid]['item_revenue'] += (float)($si['price'] ?? 0);
            }
        }
        usort($medAgg, fn($a, $b) => $b['units_sold'] <=> $a['units_sold']);
        $topMeds = array_slice($medAgg, 0, 5);

        $chartLabels = []; $chartRev = []; $chartProfit = [];
        $cursor = new DateTime($start); $endDt = new DateTime($end);
        while ($cursor <= $endDt) {
            $d = $cursor->format('Y-m-d');
            $dw = $calcWindow($d, $d);
            $rev = round($dw['sales']['net_sales'] - $dw['ret']['ret_refund'], 2);
            $chartLabels[] = $cursor->format('d M');
            $chartRev[]    = $rev;
            $chartProfit[] = round($rev - $dw['cogs'], 2);
            $cursor->modify('+1 day');
        }
    }

    // Assemble final structured metrics
    $curNetSales    = round((float)($curSales['net_sales'] ?? 0), 2);
    $curRetRefund   = round((float)($curRet['ret_refund'] ?? 0), 2);
    $curNetRevenue  = round($curNetSales - $curRetRefund, 2);
    $curGrossProfit = round($curNetRevenue - $curCogs, 2);
    $curOpExpTotal  = round((float)($curOpExp['op_total'] ?? 0), 2);
    $curOpProfit    = round($curGrossProfit - $curOpExpTotal, 2);
    $curSaleCount   = (int)($curSales['sale_count'] ?? 0);
    $curAvgSale     = $curSaleCount > 0 ? round($curNetSales / $curSaleCount, 2) : 0.0;

    $prevNetSales    = round((float)($prevSales['net_sales'] ?? 0), 2);
    $prevRetRefund   = round((float)($prevRet['ret_refund'] ?? 0), 2);
    $prevNetRevenue  = round($prevNetSales - $prevRetRefund, 2);
    $prevGrossProfit = round($prevNetRevenue - $prevCogs, 2);

    $totalPages = max(1, (int)ceil($totalRecentCount / $perPage));
    if ($page > $totalPages) $page = $totalPages;

    return [
        'range' => $range,
        'financial' => [
            'gross_sales'      => round((float)($curSales['gross_sales'] ?? 0), 2),
            'total_discounts'  => round((float)($curSales['total_discounts'] ?? 0), 2),
            'total_gst'        => round((float)($curSales['total_gst'] ?? 0), 2),
            'net_sales'        => $curNetSales,
            'returns_refund'   => $curRetRefund,
            'returns_count'    => (int)($curRet['ret_count'] ?? 0),
            'pending_returns'  => $pendingRetCount,
            'net_revenue'      => $curNetRevenue,
            'cogs'             => $curCogs,
            'gross_profit'     => $curGrossProfit,
            'operating_expense'=> $curOpExpTotal,
            'operating_paid'   => round((float)($curOpExp['op_paid'] ?? 0), 2),
            'operating_unpaid' => round((float)($curOpExp['op_unpaid'] ?? 0), 2),
            'operating_count'  => (int)($curOpExp['op_count'] ?? 0),
            'operating_profit' => $curOpProfit,
            'purchase_expense' => round((float)($curPurch['received_value'] ?? 0), 2),
            'received_pos'     => (int)($curPurch['received_pos'] ?? 0),
        ],
        'comparison' => [
            'net_revenue'      => dashPeriodDelta($curNetRevenue, $prevNetRevenue),
            'gross_profit'     => dashPeriodDelta($curGrossProfit, $prevGrossProfit),
            'net_sales'        => dashPeriodDelta($curNetSales, $prevNetSales),
            'purchase_expense' => dashPeriodDelta((float)($curPurch['received_value'] ?? 0), (float)($prevPurch['received_value'] ?? 0)),
            'operating_expense'=> dashPeriodDelta($curOpExpTotal, $prevOpExpTotal ?? 0.0),
        ],
        'top_expense_categories' => $topExpCats ?? [],
        'sales_summary' => [
            'gross_sales'      => round((float)($curSales['gross_sales'] ?? 0), 2),
            'sale_count'       => $curSaleCount,
            'net_sales'        => $curNetSales,
            'avg_sale_value'   => $curAvgSale,
            'cash_sales'       => round((float)($curSales['cash_sales'] ?? 0), 2),
            'upi_sales'        => round((float)($curSales['upi_sales'] ?? 0), 2),
            'card_sales'       => round((float)($curSales['card_sales'] ?? 0), 2),
            'credit_due_sales' => round((float)($curSales['credit_due_sales'] ?? 0), 2),
            'other_sales'      => round((float)($curSales['other_sales'] ?? 0), 2),
        ],
        'purchase_summary' => [
            'total_po_value'   => round((float)($curPurch['total_po_value'] ?? 0), 2),
            'total_pos'        => (int)($curPurch['total_pos'] ?? 0),
            'received_pos'     => (int)($curPurch['received_pos'] ?? 0),
            'received_value'   => round((float)($curPurch['received_value'] ?? 0), 2),
            'pending_pos'      => (int)($curPurch['pending_pos'] ?? 0),
            'pending_value'    => round((float)($curPurch['pending_po_value'] ?? 0), 2),
            'cancelled_pos'    => (int)($curPurch['cancelled_pos'] ?? 0),
        ],
        'charts' => [
            'labels'       => $chartLabels,
            'revenue'      => $chartRev,
            'gross_profit' => $chartProfit,
            'granularity'  => $range['days'] > 31 ? 'monthly' : 'daily',
        ],
        'top_medicines' => $topMeds,
        'recent_sales' => [
            'rows'        => $recentSales,
            'total'       => $totalRecentCount,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => $totalPages,
        ],
    ];
}
