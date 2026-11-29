<?php
/**
 * BarakMediQ - Expenditure / Operating Expense Business & Accounting Engine
 * Strictly separated from Inventory Procurement (Purchase Orders / COGS).
 */

define('EXPENSE_PAYMENT_METHODS', [
    'cash'          => 'Cash',
    'upi'           => 'UPI',
    'bank_transfer' => 'Bank Transfer',
    'card'          => 'Card',
    'cheque'        => 'Cheque',
    'other'         => 'Other',
]);

define('EXPENSE_STATUSES', [
    'draft'            => ['label' => 'Draft',            'chip' => 'chip-gray'],
    'pending_approval' => ['label' => 'Pending Approval', 'chip' => 'chip-orange'],
    'approved'         => ['label' => 'Approved',         'chip' => 'chip-blue'],
    'paid'             => ['label' => 'Paid',             'chip' => 'chip-green'],
    'partially_paid'   => ['label' => 'Partially Paid',   'chip' => 'chip-orange'],
    'overdue'          => ['label' => 'Overdue',          'chip' => 'chip-red'],
    'rejected'         => ['label' => 'Rejected',         'chip' => 'chip-red'],
    'cancelled'        => ['label' => 'Cancelled',        'chip' => 'chip-gray'],
]);

function expValidDate(string $d): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return false;
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function expCashAccountLabel(string $method, string $customAcct = ''): string {
    if (trim($customAcct) !== '') return trim($customAcct);
    return match ($method) {
        'cash'          => 'Cash in Hand',
        'upi'           => 'Bank / UPI Account',
        'bank_transfer' => 'Bank Account',
        'card'          => 'Business Card / Bank',
        'cheque'        => 'Bank Checking Account',
        default         => 'Operating Cash / Bank',
    };
}

function expGenerateNo(PDO $pdo): string {
    $yr = date('Y');
    $maxId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM expenses")->fetchColumn();
    return 'EXP-' . $yr . '-' . str_pad((string)($maxId + 1), 5, '0', STR_PAD_LEFT);
}

function expLogApproval(PDO $pdo, int $expenseId, string $action, ?string $fromStatus, ?string $toStatus, string $remarks, int $actorId): void {
    $stmt = $pdo->prepare("INSERT INTO expense_approval_logs (expense_id, action, from_status, to_status, remarks, actor_id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
    $stmt->execute([$expenseId, $action, $fromStatus, $toStatus, substr($remarks, 0, 255), $actorId]);
}

function expSaveAttachment(PDO $pdo, int $expenseId, array $file, int $userId): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'skipped' => true];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed (error code ' . (int)$file['error'] . ').'];
    }
    $maxBytes = 5 * 1024 * 1024; // 5MB
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        return ['ok' => false, 'error' => 'Receipt file must be between 1 byte and 5 MB.'];
    }
    $origName = basename((string)($file['name'] ?? 'receipt'));
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'Invalid receipt format. Allowed: PDF, JPG, JPEG, PNG, WEBP.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $allowedMimes, true)) {
        return ['ok' => false, 'error' => 'Uploaded file MIME type (' . $mime . ') is not allowed.'];
    }

    $dir = DATA_DIR . '/uploads/expenses';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $storedName = 'exp_' . $expenseId . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
    $dest = $dir . '/' . $storedName;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Failed to move uploaded receipt into secure storage.'];
    }

    $stmt = $pdo->prepare("INSERT INTO expense_attachments (expense_id, original_name, stored_name, mime_type, file_size, uploaded_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
    $stmt->execute([$expenseId, substr($origName, 0, 255), $storedName, $mime, $size, $userId]);
    expLogApproval($pdo, $expenseId, 'attachment_added', null, null, 'Uploaded receipt: ' . $origName, $userId);
    return ['ok' => true, 'stored_name' => $storedName];
}

/**
 * Create a new expense (with optional immediate approval/payment if authorized).
 */
function expCreateExpense(PDO $pdo, array $data, int $userId, ?array $file = null, bool $canApprove = false, bool $canPay = false): array {
    $title = trim((string)($data['title'] ?? ''));
    $catId = (int)($data['category_id'] ?? 0);
    $expDate = trim((string)($data['expense_date'] ?? ''));
    $dueDate = trim((string)($data['due_date'] ?? ''));
    $amount  = round((float)($data['amount'] ?? 0), 2);
    $tax     = round((float)($data['tax_amount'] ?? 0), 2);
    $pmeth   = strtolower(trim((string)($data['payment_method'] ?? 'cash')));
    $pacct   = trim((string)($data['payment_account'] ?? ''));
    $reqStatus = strtolower(trim((string)($data['payment_status'] ?? 'pending_approval')));

    if ($title === '') return ['ok' => false, 'error' => 'Expense title is required.'];
    if ($catId <= 0)  return ['ok' => false, 'error' => 'Expense category is required.'];
    if (!expValidDate($expDate)) return ['ok' => false, 'error' => 'Valid expense date (YYYY-MM-DD) is required.'];
    if ($dueDate !== '' && !expValidDate($dueDate)) return ['ok' => false, 'error' => 'Invalid due date.'];
    if ($amount <= 0) return ['ok' => false, 'error' => 'Amount must be greater than zero.'];
    if ($tax < 0)     return ['ok' => false, 'error' => 'Tax amount cannot be negative.'];
    if (!array_key_exists($pmeth, EXPENSE_PAYMENT_METHODS)) $pmeth = 'cash';

    $catStmt = $pdo->prepare("SELECT id, name, is_active FROM expense_categories WHERE id = ?");
    $catStmt->execute([$catId]);
    $catRow = $catStmt->fetch(PDO::FETCH_ASSOC);
    if (!$catRow || !(int)$catRow['is_active']) {
        return ['ok' => false, 'error' => 'Selected expense category is invalid or inactive.'];
    }

    $total = round($amount + $tax, 2);

    // Enforce workflow permissions
    $payStatus = 'pending_approval';
    $appStatus = 'pending';
    $approvedBy = null;
    $approvedAt = null;
    $recordFullPaymentNow = false;

    if ($reqStatus === 'draft') {
        $payStatus = 'draft';
        $appStatus = 'draft';
    } elseif ($reqStatus === 'approved' && $canApprove) {
        $payStatus = 'approved';
        $appStatus = 'approved';
        $approvedBy = $userId;
        $approvedAt = date('Y-m-d H:i:s');
    } elseif ($reqStatus === 'paid' && $canApprove && $canPay) {
        $payStatus = 'approved'; // will transition to 'paid' via expRecordPayment inside transaction
        $appStatus = 'approved';
        $approvedBy = $userId;
        $approvedAt = date('Y-m-d H:i:s');
        $recordFullPaymentNow = true;
    }

    $pdo->beginTransaction();
    try {
        $expNo = expGenerateNo($pdo);
        $stmt = $pdo->prepare("
            INSERT INTO expenses (
                expense_no, title, category_id, description, expense_date, due_date,
                reference_no, payee_name, amount, tax_amount, total_amount, paid_amount, balance_amount,
                payment_method, payment_account, payment_status, approval_status, approved_by, approved_at,
                notes, created_by, updated_by, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->execute([
            $expNo,
            $title,
            $catId,
            trim((string)($data['description'] ?? '')),
            $expDate,
            $dueDate !== '' ? $dueDate : null,
            trim((string)($data['reference_no'] ?? '')),
            trim((string)($data['payee_name'] ?? '')),
            $amount,
            $tax,
            $total,
            $total,
            $pmeth,
            $pacct,
            $payStatus,
            $appStatus,
            $approvedBy,
            $approvedAt,
            trim((string)($data['notes'] ?? '')),
            $userId,
            $userId,
        ]);
        $expId = (int)$pdo->lastInsertId();
        expLogApproval($pdo, $expId, 'created', null, $payStatus, 'Expense created (' . $expNo . ')', $userId);

        if ($approvedBy !== null) {
            expLogApproval($pdo, $expId, 'approved', 'pending', 'approved', 'Approved upon creation', $userId);
        }

        if ($file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = expSaveAttachment($pdo, $expId, $file, $userId);
            if (!$up['ok']) {
                $pdo->rollBack();
                return $up;
            }
        }

        $pdo->commit();

        if ($recordFullPaymentNow) {
            $payRes = expRecordPayment($pdo, $expId, [
                'payment_date'    => $expDate,
                'amount'          => $total,
                'payment_method'  => $pmeth,
                'payment_account' => $pacct,
                'reference_no'    => trim((string)($data['reference_no'] ?? '')),
                'notes'           => 'Initial full payment',
            ], $userId);
            if (!$payRes['ok']) return $payRes;
        }

        logSecurityEvent('expense_create', 'success', $expNo . ' (' . $total . ')');
        return ['ok' => true, 'id' => $expId, 'expense_no' => $expNo];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Database error creating expense: ' . $e->getMessage()];
    }
}

/**
 * Edit an existing draft/pending/approved unpaid expense. Paid/cancelled/rejected cannot be silently modified.
 */
function expUpdateExpense(PDO $pdo, int $expId, array $data, int $userId, ?array $file = null): array {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM expenses WHERE id = ? FOR UPDATE");
        $stmt->execute([$expId]);
        $exp = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$exp) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Expense not found.'];
        }
        if (in_array($exp['payment_status'], ['paid', 'partially_paid', 'cancelled', 'rejected'], true) || (float)$exp['paid_amount'] > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Paid, partially paid, rejected, or cancelled expenses cannot be edited silently. Use reversal or adjustment.'];
        }

        $title   = trim((string)($data['title'] ?? ''));
        $catId   = (int)($data['category_id'] ?? 0);
        $expDate = trim((string)($data['expense_date'] ?? ''));
        $dueDate = trim((string)($data['due_date'] ?? ''));
        $amount  = round((float)($data['amount'] ?? 0), 2);
        $tax     = round((float)($data['tax_amount'] ?? 0), 2);
        $pmeth   = strtolower(trim((string)($data['payment_method'] ?? 'cash')));
        if (!array_key_exists($pmeth, EXPENSE_PAYMENT_METHODS)) $pmeth = 'cash';

        if ($title === '' || $catId <= 0 || !expValidDate($expDate) || $amount <= 0 || $tax < 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Invalid expense details provided.'];
        }

        $total = round($amount + $tax, 2);
        $newStatus = $exp['payment_status'];
        if ($exp['payment_status'] === 'draft' && ($data['submit_for_approval'] ?? '') === '1') {
            $newStatus = 'pending_approval';
        }

        $upd = $pdo->prepare("
            UPDATE expenses
            SET title = ?, category_id = ?, description = ?, expense_date = ?, due_date = ?,
                reference_no = ?, payee_name = ?, amount = ?, tax_amount = ?, total_amount = ?,
                balance_amount = ?, payment_method = ?, payment_account = ?, payment_status = ?,
                approval_status = CASE WHEN ? = 'pending_approval' AND approval_status = 'draft' THEN 'pending' ELSE approval_status END,
                notes = ?, updated_by = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $upd->execute([
            $title, $catId, trim((string)($data['description'] ?? '')), $expDate,
            $dueDate !== '' && expValidDate($dueDate) ? $dueDate : null,
            trim((string)($data['reference_no'] ?? '')),
            trim((string)($data['payee_name'] ?? '')),
            $amount, $tax, $total, $total, $pmeth,
            trim((string)($data['payment_account'] ?? '')),
            $newStatus, $newStatus,
            trim((string)($data['notes'] ?? '')), $userId, $expId
        ]);

        expLogApproval($pdo, $expId, 'edited', $exp['payment_status'], $newStatus, 'Expense updated', $userId);

        if ($file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = expSaveAttachment($pdo, $expId, $file, $userId);
            if (!$up['ok']) {
                $pdo->rollBack();
                return $up;
            }
        }

        $pdo->commit();
        logSecurityEvent('expense_edit', 'success', $exp['expense_no']);
        return ['ok' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Failed to update expense: ' . $e->getMessage()];
    }
}

/**
 * Approve or Reject an expense.
 */
function expDecideApproval(PDO $pdo, int $expId, string $decision, int $userId, string $remarks = ''): array {
    if (!in_array($decision, ['approve', 'reject'], true)) {
        return ['ok' => false, 'error' => 'Invalid decision.'];
    }
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM expenses WHERE id = ? FOR UPDATE");
        $stmt->execute([$expId]);
        $exp = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$exp) { $pdo->rollBack(); return ['ok' => false, 'error' => 'Expense not found.']; }
        if (!in_array($exp['payment_status'], ['draft', 'pending_approval'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Only draft or pending-approval expenses can be approved/rejected.'];
        }

        $newPayStatus = $decision === 'approve' ? 'approved' : 'rejected';
        $newAppStatus = $decision === 'approve' ? 'approved' : 'rejected';
        $upd = $pdo->prepare("UPDATE expenses SET payment_status = ?, approval_status = ?, approved_by = ?, approved_at = NOW(), updated_by = ?, updated_at = NOW() WHERE id = ?");
        $upd->execute([$newPayStatus, $newAppStatus, $userId, $userId, $expId]);

        expLogApproval($pdo, $expId, $decision === 'approve' ? 'approved' : 'rejected', $exp['payment_status'], $newPayStatus, $remarks ?: ucfirst($decision) . 'd', $userId);
        $pdo->commit();
        logSecurityEvent('expense_' . $decision, 'success', $exp['expense_no']);
        return ['ok' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Record full or partial payment on an approved expense & post double-entry ledger rows.
 */
function expRecordPayment(PDO $pdo, int $expId, array $payData, int $userId): array {
    $payDate = trim((string)($payData['payment_date'] ?? date('Y-m-d')));
    $payAmt  = round((float)($payData['amount'] ?? 0), 2);
    $pmeth   = strtolower(trim((string)($payData['payment_method'] ?? 'cash')));
    $pacct   = trim((string)($payData['payment_account'] ?? ''));
    $refNo   = trim((string)($payData['reference_no'] ?? ''));
    $notes   = trim((string)($payData['notes'] ?? ''));

    if (!expValidDate($payDate)) return ['ok' => false, 'error' => 'Valid payment date is required.'];
    if ($payAmt <= 0) return ['ok' => false, 'error' => 'Payment amount must be greater than zero.'];
    if (!array_key_exists($pmeth, EXPENSE_PAYMENT_METHODS)) $pmeth = 'cash';

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            SELECT e.*, c.name AS category_name
            FROM expenses e
            JOIN expense_categories c ON c.id = e.category_id
            WHERE e.id = ?
            FOR UPDATE
        ");
        $stmt->execute([$expId]);
        $exp = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$exp) { $pdo->rollBack(); return ['ok' => false, 'error' => 'Expense not found.']; }

        if ($exp['approval_status'] !== 'approved') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Expense must be approved before recording payment.'];
        }
        if (in_array($exp['payment_status'], ['paid', 'cancelled', 'rejected'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Cannot record payment on a ' . $exp['payment_status'] . ' expense.'];
        }

        $balance = round((float)$exp['balance_amount'], 2);
        if ($payAmt > $balance + 0.005) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Payment (' . number_format($payAmt, 2) . ') exceeds remaining balance (' . number_format($balance, 2) . ').'];
        }

        $newPaid    = round((float)$exp['paid_amount'] + $payAmt, 2);
        $newBalance = max(0.0, round((float)$exp['total_amount'] - $newPaid, 2));
        $newStatus  = ($newBalance <= 0.005) ? 'paid' : 'partially_paid';
        $ledgerRef  = $exp['expense_no'] . '-P' . date('ymdHis');

        $insPay = $pdo->prepare("
            INSERT INTO expense_payments (expense_id, payment_date, amount, payment_method, payment_account, reference_no, entry_type, notes, ledger_ref, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, 'payment', ?, ?, ?, NOW())
        ");
        $insPay->execute([$expId, $payDate, $payAmt, $pmeth, $pacct, $refNo, $notes, $ledgerRef, $userId]);
        $paymentId = (int)$pdo->lastInsertId();

        // Double-entry ledger posting (prevented from duplication by UNIQUE uq_ele_pay_kind)
        $expAcct  = 'Operating Expense - ' . $exp['category_name'];
        $cashAcct = expCashAccountLabel($pmeth, $pacct);
        $noteTxt  = $exp['title'] . ($exp['payee_name'] ? ' | Payee: ' . $exp['payee_name'] : '');

        $insLed = $pdo->prepare("
            INSERT INTO expense_ledger_entries (expense_id, payment_id, entry_date, entry_kind, account_name, debit, credit, reference_no, note, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        // Debit Operating Expense
        $insLed->execute([$expId, $paymentId, $payDate, 'expense_debit', $expAcct, $payAmt, 0.00, $exp['expense_no'], $noteTxt, $userId]);
        // Credit Cash / Bank
        $insLed->execute([$expId, $paymentId, $payDate, 'cash_credit', $cashAcct, 0.00, $payAmt, $exp['expense_no'], $noteTxt . ' (' . EXPENSE_PAYMENT_METHODS[$pmeth] . ')', $userId]);

        $updExp = $pdo->prepare("
            UPDATE expenses
            SET paid_amount = ?, balance_amount = ?, payment_status = ?, payment_method = ?, payment_account = ?, ledger_posted = 1, updated_by = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $updExp->execute([$newPaid, $newBalance, $newStatus, $pmeth, $pacct ?: $exp['payment_account'], $userId, $expId]);

        expLogApproval($pdo, $expId, 'payment_recorded', $exp['payment_status'], $newStatus, 'Recorded payment of ' . number_format($payAmt, 2) . ' via ' . EXPENSE_PAYMENT_METHODS[$pmeth], $userId);
        $pdo->commit();
        logSecurityEvent('expense_payment', 'success', $exp['expense_no'] . ' paid ' . $payAmt);
        return ['ok' => true, 'payment_id' => $paymentId, 'new_status' => $newStatus];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Failed to record payment: ' . $e->getMessage()];
    }
}

/**
 * Cancel an unpaid expense or reverse a paid/partially_paid expense with auditable offsetting ledger entries.
 */
function expCancelOrReverse(PDO $pdo, int $expId, int $userId, string $reason): array {
    $reason = trim($reason);
    if ($reason === '') return ['ok' => false, 'error' => 'Cancellation / reversal reason is required.'];

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            SELECT e.*, c.name AS category_name
            FROM expenses e
            JOIN expense_categories c ON c.id = e.category_id
            WHERE e.id = ?
            FOR UPDATE
        ");
        $stmt->execute([$expId]);
        $exp = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$exp) { $pdo->rollBack(); return ['ok' => false, 'error' => 'Expense not found.']; }
        if ($exp['payment_status'] === 'cancelled') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Expense is already cancelled.'];
        }

        $paid = round((float)$exp['paid_amount'], 2);
        $revDate = date('Y-m-d');

        if ($paid > 0) {
            // Auditable reversal payment entry (never delete posted ledger entries!)
            $revRef = $exp['expense_no'] . '-REV';
            $insRev = $pdo->prepare("
                INSERT INTO expense_payments (expense_id, payment_date, amount, payment_method, payment_account, reference_no, entry_type, notes, ledger_ref, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 'reversal', ?, ?, ?, NOW())
            ");
            $insRev->execute([$expId, $revDate, -$paid, $exp['payment_method'], $exp['payment_account'], $revRef, 'Reversal: ' . $reason, $revRef, $userId]);
            $revPayId = (int)$pdo->lastInsertId();

            $expAcct  = 'Operating Expense - ' . $exp['category_name'];
            $cashAcct = expCashAccountLabel($exp['payment_method'], (string)$exp['payment_account']);
            $noteTxt  = 'REVERSAL (' . $exp['expense_no'] . '): ' . $reason;

            $insLed = $pdo->prepare("
                INSERT INTO expense_ledger_entries (expense_id, payment_id, entry_date, entry_kind, account_name, debit, credit, reference_no, note, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            // Credit Operating Expense (reverses original debit)
            $insLed->execute([$expId, $revPayId, $revDate, 'reversal_credit', $expAcct, 0.00, $paid, $revRef, $noteTxt, $userId]);
            // Debit Cash / Bank (reverses original credit)
            $insLed->execute([$expId, $revPayId, $revDate, 'reversal_debit', $cashAcct, $paid, 0.00, $revRef, $noteTxt, $userId]);
        }

        $upd = $pdo->prepare("UPDATE expenses SET paid_amount = 0.00, balance_amount = 0.00, payment_status = 'cancelled', updated_by = ?, updated_at = NOW() WHERE id = ?");
        $upd->execute([$userId, $expId]);

        $action = $paid > 0 ? 'reversed' : 'cancelled';
        expLogApproval($pdo, $expId, $action, $exp['payment_status'], 'cancelled', $reason, $userId);
        $pdo->commit();
        logSecurityEvent('expense_' . $action, 'success', $exp['expense_no'] . ': ' . $reason);
        return ['ok' => true, 'action' => $action];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Failed to cancel/reverse expense: ' . $e->getMessage()];
    }
}

/**
 * Generate due recurring expenses as draft or pending_approval (NEVER paid).
 * Duplicate generation for the same recurrence_period is prevented by uq_exp_rec_period.
 */
function expGenerateDueRecurring(PDO $pdo, int $actorId): array {
    $today = date('Y-m-d');
    $stmt = $pdo->prepare("
        SELECT * FROM recurring_expenses
        WHERE status = 'active'
          AND next_due_date <= ?
          AND (end_date IS NULL OR next_due_date <= end_date)
    ");
    $stmt->execute([$today]);
    $schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $generated = 0;
    $skipped   = 0;

    foreach ($schedules as $sch) {
        $due = $sch['next_due_date'];
        $dueDt = new DateTime($due);
        $periodKey = match ($sch['frequency']) {
            'daily'   => $dueDt->format('Y-m-d'),
            'weekly'  => $dueDt->format('o-\WW'),
            'yearly'  => $dueDt->format('Y'),
            default   => $dueDt->format('Y-m'),
        };

        $chk = $pdo->prepare("SELECT id FROM expenses WHERE recurring_id = ? AND recurrence_period = ?");
        $chk->execute([(int)$sch['id'], $periodKey]);
        if ($chk->fetchColumn()) {
            $skipped++;
        } else {
            $pdo->beginTransaction();
            try {
                $expNo = expGenerateNo($pdo);
                $autoStatus = in_array($sch['auto_status'], ['draft', 'pending_approval'], true) ? $sch['auto_status'] : 'pending_approval';
                $appStatus  = $autoStatus === 'draft' ? 'draft' : 'pending';
                $ins = $pdo->prepare("
                    INSERT INTO expenses (
                        expense_no, title, category_id, description, expense_date, due_date,
                        payee_name, amount, tax_amount, total_amount, paid_amount, balance_amount,
                        payment_method, payment_account, payment_status, approval_status,
                        recurring_id, recurrence_period, notes, created_by, updated_by, created_at, updated_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                $ins->execute([
                    $expNo, $sch['title'] . ' (' . $periodKey . ')', (int)$sch['category_id'],
                    (string)($sch['description'] ?? ''), $due, $due,
                    (string)($sch['payee_name'] ?? ''),
                    (float)$sch['amount'], (float)$sch['tax_amount'], (float)$sch['total_amount'], (float)$sch['total_amount'],
                    $sch['payment_method'], (string)($sch['payment_account'] ?? ''),
                    $autoStatus, $appStatus, (int)$sch['id'], $periodKey,
                    'Auto-generated from recurring schedule #' . $sch['id'], $actorId, $actorId
                ]);
                $newExpId = (int)$pdo->lastInsertId();
                expLogApproval($pdo, $newExpId, 'created', null, $autoStatus, 'Generated from recurring schedule #' . $sch['id'] . ' (' . $periodKey . ')', $actorId);

                $nextDt = clone $dueDt;
                match ($sch['frequency']) {
                    'daily'   => $nextDt->modify('+1 day'),
                    'weekly'  => $nextDt->modify('+1 week'),
                    'yearly'  => $nextDt->modify('+1 year'),
                    default   => $nextDt->modify('+1 month'),
                };
                $updSch = $pdo->prepare("UPDATE recurring_expenses SET next_due_date = ?, last_generated_at = NOW(), updated_at = NOW() WHERE id = ?");
                $updSch->execute([$nextDt->format('Y-m-d'), (int)$sch['id']]);
                $pdo->commit();
                $generated++;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $skipped++;
            }
        }
    }

    return ['generated' => $generated, 'skipped' => $skipped];
}

/**
 * Mark approved/partially_paid expenses past due_date as 'overdue'.
 */
function expSyncOverdueStatuses(PDO $pdo): void {
    $today = date('Y-m-d');
    $stmt = $pdo->prepare("
        UPDATE expenses
        SET payment_status = 'overdue', updated_at = NOW()
        WHERE due_date IS NOT NULL
          AND due_date < ?
          AND balance_amount > 0
          AND payment_status IN ('approved', 'partially_paid')
    ");
    $stmt->execute([$today]);
}

/**
 * Expense Dashboard & Analytics summary for a given date range.
 */
function expGetOverviewStats(PDO $pdo, string $start, string $end): array {
    $today = date('Y-m-d');
    $monthStart = date('Y-m-01');
    $yearStart  = date('Y-01-01');

    // Valid realized expense statuses for totals (exclude draft, rejected, cancelled)
    $realizedSql = "payment_status IN ('approved','paid','partially_paid','overdue')";

    $todayTotal = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM expenses WHERE {$realizedSql} AND expense_date = " . $pdo->quote($today))->fetchColumn();
    $monthTotal = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM expenses WHERE {$realizedSql} AND expense_date >= " . $pdo->quote($monthStart))->fetchColumn();
    $yearTotal  = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM expenses WHERE {$realizedSql} AND expense_date >= " . $pdo->quote($yearStart))->fetchColumn();

    $pendingAmt = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM expenses WHERE payment_status IN ('pending_approval','approved','partially_paid')")->fetchColumn();
    $paidAmt    = (float)$pdo->query("SELECT COALESCE(SUM(paid_amount),0) FROM expenses WHERE payment_status IN ('paid','partially_paid')")->fetchColumn();
    $overdueAmt = (float)$pdo->query("SELECT COALESCE(SUM(balance_amount),0) FROM expenses WHERE payment_status = 'overdue'")->fetchColumn();

    // Date-filtered period stats (strictly consistent with [$start, $end])
    $pStmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN {$realizedSql} THEN total_amount ELSE 0 END), 0) AS period_total,
            COALESCE(SUM(CASE WHEN payment_status IN ('paid','partially_paid') THEN paid_amount ELSE 0 END), 0) AS period_paid,
            COALESCE(SUM(CASE WHEN payment_status IN ('pending_approval','approved','partially_paid') THEN balance_amount ELSE 0 END), 0) AS period_pending,
            COALESCE(SUM(CASE WHEN payment_status = 'pending_approval' THEN total_amount ELSE 0 END), 0) AS period_pending_approval,
            COALESCE(SUM(CASE WHEN payment_status IN ('approved','partially_paid') THEN balance_amount ELSE 0 END), 0) AS period_approved_unpaid,
            COALESCE(SUM(CASE WHEN payment_status = 'overdue' THEN balance_amount ELSE 0 END), 0) AS period_overdue,
            COUNT(CASE WHEN {$realizedSql} THEN 1 END) AS period_count
        FROM expenses
        WHERE expense_date BETWEEN ? AND ?
    ");
    $pStmt->execute([$start, $end]);
    $periodRow = $pStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    // Category-wise breakdown in selected date range
    $catStmt = $pdo->prepare("
        SELECT c.id, c.name, COALESCE(SUM(e.total_amount), 0) AS cat_total, COUNT(e.id) AS cat_count
        FROM expenses e
        JOIN expense_categories c ON c.id = e.category_id
        WHERE {$realizedSql} AND e.expense_date BETWEEN ? AND ?
        GROUP BY c.id, c.name
        ORDER BY cat_total DESC
    ");
    $catStmt->execute([$start, $end]);
    $byCat = $catStmt->fetchAll(PDO::FETCH_ASSOC);

    // Trend series in selected date range (daily <= 31 days, monthly > 31 days)
    $daysSpan = (int)(new DateTime($start))->diff(new DateTime($end))->days + 1;
    $trendGran = $daysSpan > 31 ? 'monthly' : 'daily';
    $grpExpr = $trendGran === 'monthly' ? "DATE_FORMAT(expense_date, '%Y-%m')" : "expense_date";
    $tStmt = $pdo->prepare("
        SELECT {$grpExpr} AS grp, COALESCE(SUM(total_amount), 0) AS dt_total
        FROM expenses
        WHERE {$realizedSql} AND expense_date BETWEEN ? AND ?
        GROUP BY grp
        ORDER BY grp ASC
    ");
    $tStmt->execute([$start, $end]);
    $trendRows = $tStmt->fetchAll(PDO::FETCH_ASSOC);

    // Monthly comparison (last 6 months)
    $mStmt = $pdo->query("
        SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ym, COALESCE(SUM(total_amount), 0) AS m_total
        FROM expenses
        WHERE {$realizedSql} AND expense_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY ym
        ORDER BY ym ASC
    ");
    $monthlyRows = $mStmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'today_total'      => round($todayTotal, 2),
        'month_total'      => round($monthTotal, 2),
        'year_total'       => round($yearTotal, 2),
        'pending_total'    => round($pendingAmt, 2),
        'paid_total'       => round($paidAmt, 2),
        'overdue_total'    => round($overdueAmt, 2),
        'highest_category' => $byCat[0] ?? null,
        'period'           => $periodRow,
        'by_category'      => $byCat,
        'trend'            => $trendRows,
        'trend_gran'       => $trendGran,
        'monthly'          => $monthlyRows,
    ];
}
