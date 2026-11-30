<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff']);

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM customers WHERE id = ?');
$stmt->execute([$id]);
$customer = $stmt->fetch();
if (!$customer) {
    flash('warning', 'Customer not found.');
    redirect('customers/index.php');
}
$orders = db()->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC');
$orders->execute([$id]);
$orderRows = $orders->fetchAll();
$spent = db()->prepare("SELECT COALESCE(SUM(p.amount),0) FROM payments p INNER JOIN orders o ON o.id = p.order_id WHERE o.customer_id = ? AND p.status = 'paid'");
$spent->execute([$id]);
$pageTitle = $customer['name'];
$activeNav = 'customers';
require __DIR__ . '/../includes/header.php';
?>
<section class="stat-grid">
  <div class="stat-card"><span>Mobile</span><strong style="font-size:1.2rem"><?= e($customer['phone']) ?></strong></div>
  <div class="stat-card"><span>Email</span><strong style="font-size:1.1rem"><?= e($customer['email'] ?: '—') ?></strong></div>
  <div class="stat-card"><span>Orders</span><strong><?= count($orderRows) ?></strong></div>
  <div class="stat-card"><span>Total spending</span><strong><?= e(money($spent->fetchColumn())) ?></strong></div>
</section>
<section class="panel">
  <div class="panel-head"><h2>Order history</h2><a href="<?= e(base_url('customers/index.php?edit=' . $id)) ?>">Edit guest</a></div>
  <?php if ($customer['address'] || $customer['notes']): ?><p><?= e($customer['address'] ?: '') ?> <?= e($customer['notes'] ?: '') ?></p><?php endif; ?>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Order</th><th>When</th><th>Status</th><th>Total</th></tr></thead>
      <tbody>
      <?php if (!$orderRows): ?><tr><td colspan="4" class="muted">No orders for this guest.</td></tr><?php endif; ?>
      <?php foreach ($orderRows as $order): ?>
        <tr>
          <td><a href="<?= e(base_url('orders/view.php?id=' . $order['id'])) ?>"><?= e($order['order_number']) ?></a></td>
          <td><?= e(format_dt($order['created_at'])) ?></td>
          <td><?= status_badge($order['status']) ?></td>
          <td><?= e(money($order['total'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
