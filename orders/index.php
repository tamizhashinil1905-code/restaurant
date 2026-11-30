<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff']);

$pageTitle = 'Orders';
$activeNav = 'orders';
$q = clean_line((string) ($_GET['q'] ?? ''), 40);
$status = (string) ($_GET['status'] ?? '');
$from = (string) ($_GET['from'] ?? '');
$to = (string) ($_GET['to'] ?? '');
$where = ' WHERE 1=1';
$params = [];
if ($q !== '') {
    $where .= ' AND (o.order_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$statuses = ['pending', 'confirmed', 'preparing', 'ready', 'served', 'completed', 'cancelled'];
if ($status === 'open') {
    $where .= " AND o.status IN ('pending','confirmed','preparing','ready')";
} elseif (in_array($status, $statuses, true)) {
    $where .= ' AND o.status = ?';
    $params[] = $status;
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $where .= ' AND o.created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $where .= ' AND o.created_at <= ?';
    $params[] = $to . ' 23:59:59';
}
$paged = fetch_paged(
    'SELECT o.*, c.name AS customer_name, t.table_number FROM orders o LEFT JOIN customers c ON c.id = o.customer_id LEFT JOIN restaurant_tables t ON t.id = o.table_id ' . $where . ' ORDER BY o.id DESC',
    'SELECT COUNT(*) FROM orders o LEFT JOIN customers c ON c.id = o.customer_id ' . $where,
    $params
);
require __DIR__ . '/../includes/header.php';
?>
<section class="panel">
  <div class="panel-head">
    <h2>Order history</h2>
    <a class="btn btn-primary" href="<?= e(base_url('orders/create.php')) ?>">New order</a>
  </div>
  <form class="filters" method="get">
    <input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Order, guest, or mobile">
    <select class="form-select" name="status">
      <option value="">All statuses</option>
      <option value="open"<?= selected($status, 'open') ?>>Open</option>
      <?php foreach ($statuses as $item): ?><option value="<?= e($item) ?>"<?= selected($status, $item) ?>><?= e(ucfirst($item)) ?></option><?php endforeach; ?>
    </select>
    <input class="form-control" type="date" name="from" value="<?= e($from) ?>">
    <input class="form-control" type="date" name="to" value="<?= e($to) ?>">
    <button class="btn btn-dark" type="submit">Filter</button>
  </form>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Order</th><th>When</th><th>Guest</th><th>Service</th><th>Status</th><th>Total</th></tr></thead>
      <tbody>
      <?php if (!$paged['rows']): ?><tr><td colspan="6" class="muted">No orders found.</td></tr><?php endif; ?>
      <?php foreach ($paged['rows'] as $order): ?>
        <tr>
          <td><a href="<?= e(base_url('orders/view.php?id=' . $order['id'])) ?>"><?= e($order['order_number']) ?></a></td>
          <td><?= e(format_dt($order['created_at'])) ?></td>
          <td><?= e($order['customer_name'] ?: 'Walk-in') ?></td>
          <td><?= e($order['table_number'] ? 'Table ' . $order['table_number'] : 'Takeaway') ?></td>
          <td><?= status_badge($order['status']) ?></td>
          <td><?= e(money($order['total'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php render_pagination($paged['meta']['page'], $paged['meta']['pages']); ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
