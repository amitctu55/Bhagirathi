<?php
/**
 * inventory-ledger.php — Atomic Stock Movement & Purchase Ledger
 * Bhagirathi Enterprises Admin Panel
 */

if (!defined('BASE_URL')) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

/**
 * Generate the next purchase number in format: BE/PUR/2026-27/001
 */
function generate_purchase_number(PDO $pdo): string
{
    $fy     = get_financial_year();
    $prefix = "BE/PUR/{$fy}/";
    try {
        $stmt = $pdo->prepare(
            "SELECT MAX(CAST(SUBSTRING_INDEX(purchase_number, '/', -1) AS UNSIGNED)) AS max_seq
             FROM purchases WHERE purchase_number LIKE ?"
        );
        $stmt->execute([$prefix . '%']);
        $nextNo = ((int)($stmt->fetchColumn() ?: 0)) + 1;
    } catch (PDOException $e) {
        $nextNo = 1;
    }
    return $prefix . str_pad((string)$nextNo, 3, '0', STR_PAD_LEFT);
}

/**
 * Atomically adjust an item's current_stock and append a stock_movements row.
 * Must be called inside a transaction (or starts one if needed).
 */
function adjust_item_stock(
    PDO $pdo,
    int $itemId,
    float $deltaQty,
    string $movementType,
    ?string $refType = null,
    ?int $refId = null,
    string $remarks = '',
    ?int $adminId = null,
    bool $allowNegative = false
): float {
    if ($itemId <= 0 || abs($deltaQty) < 0.0001) {
        return 0.0;
    }

    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare("SELECT id, item_name, current_stock FROM items_catalog WHERE id = ? FOR UPDATE");
        $stmt->execute([$itemId]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            throw new RuntimeException('Catalog item not found.');
        }

        $newBalance = round((float)$item['current_stock'] + $deltaQty, 3);
        if (!$allowNegative && $newBalance < -0.0001) {
            throw new RuntimeException(
                'Insufficient stock for "' . $item['item_name'] . '". Available: ' . (float)$item['current_stock']
            );
        }

        $pdo->prepare("UPDATE items_catalog SET current_stock = ? WHERE id = ?")
            ->execute([$newBalance, $itemId]);

        $pdo->prepare("
            INSERT INTO stock_movements (item_id, movement_type, quantity, balance_after, reference_type, reference_id, remarks, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ")->execute([$itemId, $movementType, round($deltaQty, 3), $newBalance, $refType, $refId, $remarks, $adminId]);

        if ($startedTx) {
            $pdo->commit();
        }
        return $newBalance;
    } catch (Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Reverse all prior stock movements associated with a reference (e.g., purchase or invoice).
 */
function reverse_reference_stock(
    PDO $pdo,
    string $refType,
    int $refId,
    string $reversalType,
    string $remarks,
    ?int $adminId = null
): void {
    $stmt = $pdo->prepare("
        SELECT item_id, COALESCE(SUM(quantity), 0) AS net_qty
        FROM stock_movements
        WHERE reference_type = ? AND reference_id = ?
        GROUP BY item_id
        HAVING ABS(net_qty) > 0.0001
    ");
    $stmt->execute([$refType, $refId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        adjust_item_stock(
            $pdo,
            (int)$row['item_id'],
            -(float)$row['net_qty'],
            $reversalType,
            $refType,
            $refId,
            $remarks,
            $adminId,
            true
        );
    }
}

/**
 * Sync SALE_OUT stock movements for an invoice's line items (matched to catalog products).
 */
function sync_invoice_stock_out(PDO $pdo, int $invoiceId, string $invoiceNumber, array $items, ?int $adminId = null): void
{
    reverse_reference_stock($pdo, 'invoice', $invoiceId, 'ADJUSTMENT', 'Invoice updated/reversed: ' . $invoiceNumber, $adminId);

    $findCat = $pdo->prepare("SELECT id, item_type FROM items_catalog WHERE LOWER(TRIM(item_name)) = LOWER(TRIM(?)) LIMIT 1");
    foreach ($items as $it) {
        $name = trim((string)($it['name'] ?? $it['item_name'] ?? ''));
        $qty  = (float)($it['qty'] ?? 0);
        if ($name === '' || $qty <= 0) continue;

        $findCat->execute([$name]);
        $cat = $findCat->fetch(PDO::FETCH_ASSOC);
        if ($cat && ($cat['item_type'] ?? 'product') === 'product') {
            adjust_item_stock(
                $pdo,
                (int)$cat['id'],
                -$qty,
                'SALE_OUT',
                'invoice',
                $invoiceId,
                'Sale via Invoice ' . $invoiceNumber,
                $adminId,
                true
            );
        }
    }
}
