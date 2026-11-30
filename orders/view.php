<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff']);

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, t.table_number, u.name AS staff_name FROM orders o LEFT JOIN customers c ON c.id = o.customer_id LEFT JOIN restaurant_tables t ON t.id = o.table_id INNER JOIN users u ON u.id = o.created_by WHERE o.id = ?');
$stmt->execute([$id]);
$order = $stmt->fetch();
if (!$order) {
    flash('warning', 'Order not found.');
    redirect('orders/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'status') {
            update_order_status($id, (string) ($_POST['status'] ?? ''), current_user());
            flash('success', 'Order status updated.');
        } elseif ($action === 'pay') {
            record_payment($id, (float) ($_POST['amount'] ?? 0), (string) ($_POST['method'] ?? ''), (string) ($_POST['reference_no'] ?? ''), (int) current_user()['id']);
            flash('success', 'Payment recorded.');
        } elseif ($action === 'invoice') {
            $pdo = db();
            $pdo->beginTransaction();
            $locked = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $locked->execute([$id]);
            $lockedOrder = $locked->fetch();
            if (!$lockedOrder || $lockedOrder['status'] === 'cancelled') {
                throw new InvalidArgumentException('This order cannot be invoiced.');
            }
            ensure_invoice($pdo, $lockedOrder, (int) current_user()['id']);
            $pdo->commit();
            flash('success', 'Invoice issued.');
        }
        redirect('orders/view.php?id=' . $id);
    } catch (InvalidArgumentException $exception) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        flash('danger', $exception->getMessage());
        redirect('orders/view.php?id=' . $id);
    }
}

$items = db()->prepare('SELECT oi.*, mi.food_type FROM order_items oi LEFT JOIN menu_items mi ON mi.id = oi.menu_item_id WHERE oi.order_id = ?');
$items->execute([$id]);
$lines = $items->fetchAll();
$payments = db()->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id');
$payments->execute([$id]);
$paymentRows = $payments->fetchAll();
$invoice = db()->prepare('SELECT * FROM invoices WHERE order_id = ?');
$invoice->execute([$id]);
$invoiceRow = $invoice->fetch();
$paid = order_paid_amount($id);
$balance = round((float) $order['total'] - $paid, 2);
$next = next_order_statuses((string) $order['status'], (string) current_user()['role']);
$pageTitle = $order['order_number'];
$activeNav = 'orders';
require __DIR__ . '/../includes/header.php';
?>
<section class="split">
  <div class="panel">
    <div class="panel-head">
      <div>
        <h2><?= e($order['order_number']) ?></h2>
        <p class="muted mb-0"><?= e(format_dt($order['created_at'])) ?> · <?= e($order['staff_name']) ?></p>
      </div>
      <?= status_badge($order['status']) ?>
    </div>
    <p><?= e($order['customer_name'] ?: 'Walk-in') ?><?= $order['customer_phone'] ? ' · ' . e($order['customer_phone']) : '' ?><br><?= e($order['table_number'] ? 'Table ' . $order['table_number'] : 'Takeaway') ?></p>
    <div class="table-responsive">
      <table class="table">
        <thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Amount</th></tr></thead>
        <tbody>
        <?php foreach ($lines as $line): ?>
          <tr>
            <td><?= e($line['item_name']) ?> <?= $line['food_type'] ? status_badge($line['food_type']) : '' ?></td>
            <td><?= (int) $line['quantity'] ?></td>
            <td><?= e(money($line['unit_price'])) ?></td>
            <td><?= e(money($line['line_total'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="total-line"><span>Subtotal</span><strong><?= e(money($order['subtotal'])) ?></strong></div>
    <div class="total-line"><span>Discount</span><strong><?= e(money($order['discount_amount'])) ?></strong></div>
    <div class="total-line"><span>GST <?= e($order['tax_percent']) ?>%</span><strong><?= e(money($order['tax_amount'])) ?></strong></div>
    <div class="total-line grand"><span>Total</span><strong><?= e(money($order['total'])) ?></strong></div>
    <?php if ($order['notes']): ?><p class="mt-3"><strong>Notes.</strong> <?= e($order['notes']) ?></p><?php endif; ?>
  </div>
  <div>
    <div class="panel mb-3">
      <h2>Service</h2>
      <div class="d-flex flex-wrap gap-2">
        <?php foreach ($next as $status): ?>
          <form method="post" <?= $status === 'cancelled' ? 'data-confirm="Cancel this order?"' : '' ?>>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="status" value="<?= e($status) ?>">
            <button class="btn <?= $status === 'cancelled' ? 'btn-light' : 'btn-dark' ?>" type="submit"><?= e(ucfirst($status)) ?></button>
          </form>
        <?php endforeach; ?>
        <a class="btn btn-primary" href="<?= e(base_url('orders/bill.php?id=' . $id)) ?>" target="_blank">Print bill</a>
      </div>
    </div>
    <div class="panel mb-3">
      <h2>Payment</h2>
      <p>Paid <?= e(money($paid)) ?> · Balance <?= e(money($balance)) ?></p>
      <?php if ($paymentRows): ?>
        <ul><?php foreach ($paymentRows as $payment): ?><li><?= e(ucfirst($payment['method'])) ?> <?= e(money($payment['amount'])) ?> · <?= e(format_dt($payment['paid_at'])) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
      <?php if ($order['status'] !== 'cancelled' && $balance > 0): ?>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="pay">
          <div class="mb-2"><label class="form-label">Amount</label><input class="form-control" type="number" min="0.01" step="0.01" max="<?= e((string) $balance) ?>" name="amount" value="<?= e(number_format($balance, 2, '.', '')) ?>" required></div>
          <div class="mb-2"><label class="form-label">Method</label>
            <select class="form-select" name="method"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option></select>
          </div>
          <div class="mb-3"><label class="form-label">Reference</label><input class="form-control" name="reference_no" placeholder="UPI or card reference"></div>
          <button class="btn btn-primary" type="submit">Record payment</button>
        </form>
      <?php elseif ($balance <= 0): ?>
        <p class="mb-0"><?= status_badge('paid') ?></p>
      <?php endif; ?>
      <div class="mt-3">
        <?php if ($invoiceRow): ?>
          <a href="<?= e(base_url('billing/invoice.php?id=' . $invoiceRow['id'])) ?>">Invoice <?= e($invoiceRow['invoice_number']) ?></a>
        <?php elseif ($order['status'] !== 'cancelled'): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="invoice"><button class="btn btn-light" type="submit">Issue invoice</button></form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
