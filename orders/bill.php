<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff']);

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email, t.table_number FROM orders o LEFT JOIN customers c ON c.id = o.customer_id LEFT JOIN restaurant_tables t ON t.id = o.table_id WHERE o.id = ?');
$stmt->execute([$id]);
$order = $stmt->fetch();
if (!$order || $order['status'] === 'cancelled') {
    flash('warning', 'This order does not have a bill.');
    redirect('orders/index.php');
}
$items = db()->prepare('SELECT * FROM order_items WHERE order_id = ?');
$items->execute([$id]);
$lines = $items->fetchAll();
$payments = db()->prepare("SELECT * FROM payments WHERE order_id = ? AND status = 'paid' ORDER BY id");
$payments->execute([$id]);
$paymentRows = $payments->fetchAll();
$invoice = db()->prepare('SELECT invoice_number FROM invoices WHERE order_id = ?');
$invoice->execute([$id]);
$invoiceNumber = $invoice->fetchColumn() ?: $order['order_number'];
$paid = order_paid_amount($id);
$balance = round((float) $order['total'] - $paid, 2);
$cgst = round(((float) $order['tax_amount']) / 2, 2);
$sgst = round((float) $order['tax_amount'] - $cgst, 2);
$download = isset($_GET['download']);
if ($download) {
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $invoiceNumber . '.html"');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?= e($invoiceNumber) ?></title>
  <link href="<?= e(base_url('assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body>
  <article class="bill-sheet">
    <div class="bill-top">
      <div>
        <p class="eyebrow">Tax invoice</p>
        <h1><?= e(get_setting('restaurant_name', APP_NAME)) ?></h1>
        <p><?= e(get_setting('restaurant_address')) ?><br><?= e(get_setting('restaurant_phone')) ?><br>GSTIN <?= e(get_setting('gstin')) ?></p>
      </div>
      <div>
        <strong><?= e((string) $invoiceNumber) ?></strong>
        <p>Order <?= e($order['order_number']) ?><br><?= e(format_dt($order['created_at'])) ?><br><?= e($order['table_number'] ? 'Table ' . $order['table_number'] : 'Takeaway') ?></p>
      </div>
    </div>
    <div class="bill-meta">
      <p><strong>Guest</strong><br><?= e($order['customer_name'] ?: 'Walk-in') ?><br><?= e($order['customer_phone'] ?: '') ?></p>
      <p><strong>Payment</strong><br><?= $balance <= 0 ? 'Paid' : 'Balance ' . e(money($balance)) ?></p>
    </div>
    <table class="table">
      <thead><tr><th>Item</th><th>Qty</th><th>Rate</th><th>Amount</th></tr></thead>
      <tbody>
      <?php foreach ($lines as $line): ?>
        <tr><td><?= e($line['item_name']) ?></td><td><?= (int) $line['quantity'] ?></td><td><?= e(money($line['unit_price'])) ?></td><td><?= e(money($line['line_total'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <div class="total-line"><span>Subtotal</span><strong><?= e(money($order['subtotal'])) ?></strong></div>
    <div class="total-line"><span>Discount</span><strong><?= e(money($order['discount_amount'])) ?></strong></div>
    <div class="total-line"><span>CGST</span><strong><?= e(money($cgst)) ?></strong></div>
    <div class="total-line"><span>SGST</span><strong><?= e(money($sgst)) ?></strong></div>
    <div class="total-line grand"><span>Total</span><strong><?= e(money($order['total'])) ?></strong></div>
    <?php if ($paymentRows): ?>
      <h2>Payments</h2>
      <ul><?php foreach ($paymentRows as $payment): ?><li><?= e(ucfirst($payment['method'])) ?> <?= e(money($payment['amount'])) ?><?= $payment['reference_no'] ? ' · ' . e($payment['reference_no']) : '' ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <p><?= e(get_setting('invoice_footer')) ?></p>
    <div class="no-print d-flex gap-2">
      <button class="btn btn-primary" type="button" onclick="window.print()">Print</button>
      <a class="btn btn-dark" href="<?= e(base_url('orders/bill.php?id=' . $id . '&download=1')) ?>">Download</a>
      <a class="btn btn-light" href="<?= e(base_url('orders/view.php?id=' . $id)) ?>">Back to order</a>
    </div>
  </article>
</body>
</html>
