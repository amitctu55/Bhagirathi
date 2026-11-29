<?php
/**
 * payment-ledger.php — Atomic Invoice Payment & Balance Synchronization
 * Bhagirathi Enterprises Admin Panel
 */

if (!defined('BASE_URL')) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

/**
 * Recompute paid_amount, balance_due, and payment_status on an invoice
 * from the sum of its recorded payments.
 */
function sync_invoice_payment_status(PDO $pdo, int $invoiceId): array
{
    $invStmt = $pdo->prepare("SELECT id, grand_total, status FROM invoices WHERE id = ? FOR UPDATE");
    $invStmt->execute([$invoiceId]);
    $inv = $invStmt->fetch(PDO::FETCH_ASSOC);
    if (!$inv) {
        throw new RuntimeException('Invoice not found.');
    }

    $sumStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE invoice_id = ?");
    $sumStmt->execute([$invoiceId]);
    $paidTotal = round((float)$sumStmt->fetchColumn(), 2);
    $grand     = round((float)$inv['grand_total'], 2);
    $balance   = max(0.0, round($grand - $paidTotal, 2));

    $payStatus = 'unpaid';
    if ($grand > 0 && $balance <= 0.01) {
        $payStatus = 'paid';
        $balance   = 0.0;
    } elseif ($paidTotal > 0) {
        $payStatus = 'partial';
    }

    $pdo->prepare("UPDATE invoices SET paid_amount = ?, balance_due = ?, payment_status = ?, updated_at = NOW() WHERE id = ?")
        ->execute([$paidTotal, $balance, $payStatus, $invoiceId]);

    return ['paid_amount' => $paidTotal, 'balance_due' => $balance, 'payment_status' => $payStatus];
}

/**
 * Record or update a payment inside an atomic database transaction with overpayment validation.
 */
function save_invoice_payment(PDO $pdo, array $input, int $paymentId = 0): array
{
    $invoiceId = (int)($input['invoice_id'] ?? 0);
    $amount    = round((float)($input['amount'] ?? 0), 2);
    $mode      = trim((string)($input['payment_mode'] ?? 'NEFT'));
    $date      = trim((string)($input['payment_date'] ?? date('Y-m-d')));
    $ref       = trim((string)($input['transaction_reference'] ?? ''));
    $bank      = trim((string)($input['bank_name'] ?? ''));
    $cheque    = trim((string)($input['cheque_number'] ?? ''));
    $notes     = trim((string)($input['notes'] ?? ''));

    if ($invoiceId <= 0) {
        throw new InvalidArgumentException('Please select a valid invoice.');
    }
    if ($amount <= 0) {
        throw new InvalidArgumentException('Payment amount must be greater than ₹0.00.');
    }

    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }

    try {
        $invStmt = $pdo->prepare("SELECT id, grand_total, paid_amount, balance_due, status FROM invoices WHERE id = ? FOR UPDATE");
        $invStmt->execute([$invoiceId]);
        $inv = $invStmt->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            throw new RuntimeException('Invoice not found.');
        }

        // Calculate current paid excluding this paymentId (if editing)
        $sumStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE invoice_id = ? AND id != ?");
        $sumStmt->execute([$invoiceId, $paymentId]);
        $otherPaid = round((float)$sumStmt->fetchColumn(), 2);
        $maxAllowed = max(0.0, round((float)$inv['grand_total'] - $otherPaid, 2));

        if ($amount > $maxAllowed + 0.01) {
            throw new InvalidArgumentException('Overpayment not allowed. Maximum payable balance is ₹' . number_format($maxAllowed, 2) . '.');
        }

        if ($paymentId > 0) {
            $pdo->prepare("UPDATE payments SET invoice_id = ?, payment_date = ?, amount = ?, payment_mode = ?, transaction_reference = ?, bank_name = ?, cheque_number = ?, notes = ? WHERE id = ?")
                ->execute([$invoiceId, $date, $amount, $mode, $ref, $bank, $cheque, $notes, $paymentId]);
        } else {
            $pdo->prepare("INSERT INTO payments (invoice_id, payment_date, amount, payment_mode, transaction_reference, bank_name, cheque_number, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())")
                ->execute([$invoiceId, $date, $amount, $mode, $ref, $bank, $cheque, $notes]);
            $paymentId = (int)$pdo->lastInsertId();
        }

        $summary = sync_invoice_payment_status($pdo, $invoiceId);

        if ($startedTx) {
            $pdo->commit();
        }
        return ['payment_id' => $paymentId] + $summary;
    } catch (Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Delete a payment inside an atomic transaction and recalculate parent invoice balance.
 */
function delete_invoice_payment(PDO $pdo, int $paymentId): array
{
    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare("SELECT invoice_id FROM payments WHERE id = ? FOR UPDATE");
        $stmt->execute([$paymentId]);
        $invoiceId = (int)($stmt->fetchColumn() ?: 0);
        if ($invoiceId <= 0) {
            throw new RuntimeException('Payment record not found.');
        }

        $pdo->prepare("DELETE FROM payments WHERE id = ?")->execute([$paymentId]);
        $summary = sync_invoice_payment_status($pdo, $invoiceId);

        if ($startedTx) {
            $pdo->commit();
        }
        return ['invoice_id' => $invoiceId] + $summary;
    } catch (Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Recompute document subtotal, discount, taxable value, CGST/SGST/IGST, round-off,
 * grand total, and amount in words strictly on the server from validated line items.
 *
 * @param  array<int, array<string, mixed>> $items
 * @return array<string, float|string>
 */
function compute_server_doc_totals(array $items): array
{
    $sub = 0.0; $disc = 0.0; $tax = 0.0; $cgst = 0.0; $sgst = 0.0; $igst = 0.0;
    foreach ($items as $it) {
        $gross = (float)$it['qty'] * (float)$it['rate'];
        $sub  += $gross;
        $disc += $gross * ((float)$it['discount'] / 100.0);
        $tax  += (float)$it['taxable'];
        $cgst += (float)$it['cgst'];
        $sgst += (float)$it['sgst'];
        $igst += (float)$it['igst'];
    }
    $grandRaw = $tax + $cgst + $sgst + $igst;
    $grand    = round($grandRaw);
    $round    = round($grand - $grandRaw, 2);
    $words    = function_exists('number_to_words') ? number_to_words($grand) : '';

    return [
        'sub'   => round($sub, 2),
        'disc'  => round($disc, 2),
        'tax'   => round($tax, 2),
        'cgst'  => round($cgst, 2),
        'sgst'  => round($sgst, 2),
        'igst'  => round($igst, 2),
        'round' => $round,
        'grand' => round($grand, 2),
        'words' => $words,
    ];
}
