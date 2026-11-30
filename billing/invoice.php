<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff']);

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT order_id FROM invoices WHERE id = ?');
$stmt->execute([$id]);
$orderId = (int) $stmt->fetchColumn();
if ($orderId < 1) {
    flash('warning', 'Invoice not found.');
    redirect('billing/index.php');
}
redirect('orders/bill.php?id=' . $orderId);
