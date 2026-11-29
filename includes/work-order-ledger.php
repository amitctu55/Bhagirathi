<?php
/**
 * work-order-ledger.php — Quantity Ledger & Fulfillment Sync (1 WO -> N Quotations -> N Invoices)
 * Bhagirathi Enterprises Admin Panel
 */

if (!defined('BASE_URL')) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

/**
 * Compute live per-item quantities and linked documents for a Work Order
 * directly from child quotation_items and invoice_items (no double-counting).
 *
 * @return array{
 *   items: array<int, array<string, mixed>>,
 *   totals: array<string, float>,
 *   quotations: array<int, array<string, mixed>>,
 *   invoices: array<int, array<string, mixed>>
 * }
 */
function get_work_order_ledger(PDO $pdo, int $workOrderId): array
{
    $woItemsStmt = $pdo->prepare("SELECT * FROM work_order_items WHERE work_order_id = ? ORDER BY sort_order ASC, id ASC");
    $woItemsStmt->execute([$workOrderId]);
    $woItems = $woItemsStmt->fetchAll(PDO::FETCH_ASSOC);
    $validWoItemIds = array_flip(array_map(fn($r) => (int)$r['id'], $woItems));

    // Sum quoted quantities across all non-rejected quotations linked to this Work Order
    $qStmt = $pdo->prepare("
        SELECT qi.work_order_item_id, LOWER(TRIM(qi.item_name)) AS norm_name, COALESCE(SUM(qi.qty), 0) AS sum_qty
        FROM quotation_items qi
        INNER JOIN quotations q ON qi.quotation_id = q.id
        WHERE q.work_order_id = ? AND q.status != 'rejected'
        GROUP BY qi.work_order_item_id, LOWER(TRIM(qi.item_name))
    ");
    $qStmt->execute([$workOrderId]);
    $qById   = [];
    $qByName = [];
    foreach ($qStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $idKey = !empty($r['work_order_item_id']) ? (int)$r['work_order_item_id'] : 0;
        if ($idKey > 0 && isset($validWoItemIds[$idKey])) {
            $qById[$idKey] = ($qById[$idKey] ?? 0.0) + (float)$r['sum_qty'];
        } else {
            $qByName[$r['norm_name']] = ($qByName[$r['norm_name']] ?? 0.0) + (float)$r['sum_qty'];
        }
    }

    // Sum invoiced quantities across all active invoices linked to this Work Order
    $iStmt = $pdo->prepare("
        SELECT ii.work_order_item_id, LOWER(TRIM(ii.item_name)) AS norm_name, COALESCE(SUM(ii.qty), 0) AS sum_qty
        FROM invoice_items ii
        INNER JOIN invoices i ON ii.invoice_id = i.id
        WHERE i.work_order_id = ? AND i.status != 'cancelled'
        GROUP BY ii.work_order_item_id, LOWER(TRIM(ii.item_name))
    ");
    $iStmt->execute([$workOrderId]);
    $iById   = [];
    $iByName = [];
    foreach ($iStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $idKey = !empty($r['work_order_item_id']) ? (int)$r['work_order_item_id'] : 0;
        if ($idKey > 0 && isset($validWoItemIds[$idKey])) {
            $iById[$idKey] = ($iById[$idKey] ?? 0.0) + (float)$r['sum_qty'];
        } else {
            $iByName[$r['norm_name']] = ($iByName[$r['norm_name']] ?? 0.0) + (float)$r['sum_qty'];
        }
    }

    $totals = [
        'ordered'            => 0.0,
        'quoted'             => 0.0,
        'invoiced'           => 0.0,
        'remaining_unquoted' => 0.0,
        'remaining_uninvoiced' => 0.0,
    ];

    foreach ($woItems as &$it) {
        $wid      = (int)$it['id'];
        $normName = strtolower(trim((string)$it['item_name']));
        $ordered  = (float)$it['qty'];
        $quoted   = ($qById[$wid] ?? 0.0) + ($qByName[$normName] ?? 0.0);
        $invoiced = ($iById[$wid] ?? 0.0) + ($iByName[$normName] ?? 0.0);

        // Consume name-matched fallback once so duplicate names don't double-count
        unset($qByName[$normName], $iByName[$normName]);

        $remUnquoted   = max(0.0, $ordered - $quoted);
        $remUninvoiced = max(0.0, $ordered - $invoiced);

        $it['ordered_qty']          = $ordered;
        $it['quoted_qty']           = $quoted;
        $it['invoiced_qty']         = $invoiced;
        $it['remaining_unquoted']   = $remUnquoted;
        $it['remaining_uninvoiced'] = $remUninvoiced;

        $totals['ordered']              += $ordered;
        $totals['quoted']               += $quoted;
        $totals['invoiced']             += $invoiced;
        $totals['remaining_unquoted']   += $remUnquoted;
        $totals['remaining_uninvoiced'] += $remUninvoiced;
    }
    unset($it);

    $quotsStmt = $pdo->prepare("SELECT id, quotation_number, quotation_date, grand_total, status FROM quotations WHERE work_order_id = ? ORDER BY id DESC");
    $quotsStmt->execute([$workOrderId]);
    $quotations = $quotsStmt->fetchAll(PDO::FETCH_ASSOC);

    $invsStmt = $pdo->prepare("SELECT id, invoice_number, invoice_date, grand_total, payment_status, quotation_id FROM invoices WHERE work_order_id = ? ORDER BY id DESC");
    $invsStmt->execute([$workOrderId]);
    $invoices = $invsStmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'items'      => $woItems,
        'totals'     => $totals,
        'quotations' => $quotations,
        'invoices'   => $invoices,
    ];
}

/**
 * Recalculate and persist quoted_qty, invoiced_qty, and Work Order fulfillment status.
 * Safe to call after any create, update, or delete of a Quotation or Tax Invoice.
 */
function sync_work_order_fulfillment(PDO $pdo, int $workOrderId): void
{
    if ($workOrderId <= 0) {
        return;
    }

    $woStmt = $pdo->prepare("SELECT id, status FROM work_orders WHERE id = ? LIMIT 1");
    $woStmt->execute([$workOrderId]);
    $wo = $woStmt->fetch(PDO::FETCH_ASSOC);
    if (!$wo) {
        return;
    }

    $ledger = get_work_order_ledger($pdo, $workOrderId);

    $updItem = $pdo->prepare("UPDATE work_order_items SET quoted_qty = ?, invoiced_qty = ? WHERE id = ?");
    foreach ($ledger['items'] as $it) {
        $updItem->execute([$it['quoted_qty'], $it['invoiced_qty'], $it['id']]);
    }

    $latestQuotationId = !empty($ledger['quotations']) ? (int)$ledger['quotations'][0]['id'] : null;
    $latestInvoiceId   = !empty($ledger['invoices'])   ? (int)$ledger['invoices'][0]['id']   : null;

    $newStatus = $wo['status'];
    if ($wo['status'] !== 'draft') {
        $ordered  = $ledger['totals']['ordered'];
        $invoiced = $ledger['totals']['invoiced'];
        $quoted   = $ledger['totals']['quoted'];

        if ($ordered > 0 && $invoiced >= ($ordered - 0.0001)) {
            $newStatus = 'invoiced';
        } elseif ($invoiced > 0 || count($ledger['invoices']) > 0) {
            $newStatus = 'partially_invoiced';
        } elseif ($quoted > 0 || count($ledger['quotations']) > 0) {
            $newStatus = 'quoted';
        } else {
            $newStatus = 'finalised';
        }
    }

    $pdo->prepare("
        UPDATE work_orders
        SET status = ?,
            converted_to_quotation_id = ?,
            converted_to_invoice_id = ?,
            updated_at = NOW()
        WHERE id = ?
    ")->execute([$newStatus, $latestQuotationId, $latestInvoiceId, $workOrderId]);
}
