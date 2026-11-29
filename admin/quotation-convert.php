<?php
require_once 'auth.php';
$pdo = get_pdo();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    $_SESSION['flash'] = 'Invalid quotation ID.';
    redirect(BASE_URL . '/admin/quotations.php');
}

$stmt = $pdo->prepare("SELECT id FROM quotations WHERE id = ?");
$stmt->execute([$id]);
if (!$stmt->fetch()) {
    $_SESSION['flash'] = 'Quotation not found.';
    redirect(BASE_URL . '/admin/quotations.php');
}

redirect(BASE_URL . '/admin/quotation-new.php?from_quotation=' . $id);
