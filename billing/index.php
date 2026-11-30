<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff']);

$pageTitle = 'Billing';
$activeNav = 'billing';
$method = (string) ($_GET['method'] ?? '');
$status = (string) ($_GET['status'] ?? '');
$from = (string) ($_GET['from'] ?? '');
$to = (string) ($_GET['to'] ?? '');
$where = ' WHERE 1=1';
$params = [];
if (in_array($method, ['cash', 'upi', 'card'], true)) {
    $where .= ' AND p.method = ?';
    $params[] = $method;
}
if (in_array($status, ['paid', 'pending', 'failed', 'refunded'], true)) {
    $where .= ' AND p.status = ?';
    $params[] = $status;
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $where .= ' AND p.paid_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $where .= ' AND p.paid_at <= ?';
    $params[] = $to . ' 23:59:59';
}
$paged = fetch_paged(
    'SELECT p.*, o.order_number, o.total AS order_total, i.invoice_number, c.name AS customer_name FROM payments p INNER JOIN orders o ON o.id = p.order_id LEFT JOIN invoices i ON i.id = p.invoice_id LEFT JOIN customers c ON c.id = o.customer_id ' . $where . ' ORDER BY p.id DESC',
    'SELECT COUNT(*) FROM payments p ' . $where,
    $params
);
$outstanding = db()->query("SELECT o.id, o.order_number, o.total, o.status, c.name AS customer_name, COALESCE(SUM(CASE WHEN p.status = 'paid' THEN p.amount ELSE 0 END),0) AS paid FROM orders o LEFT JOIN payments p ON p.order_id = o.id LEFT JOIN customers c ON c.id = o.customer_id WHERE o.status <> 'cancelled' GROUP BY o.id HAVING paid + 0.009 < o.total ORDER BY o.id DESC LIMIT 12")->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="panel mb-3">
  <div class="panel-head"><h2>Balances due</h2></div>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Order</th><th>Guest</th><th>Status</th><th>Balance</th><th></th></tr></thead>
      <tbody>
      <?php if (!$outstanding): ?><tr><td colspan="5" class="muted">Every open bill is settled.</td></tr><?php endif; ?>
      <?php foreach ($outstanding as $order): ?>
        <tr>
          <td><?= e($order['order_number']) ?></td>
          <td><?= e($order['customer_name'] ?: 'Walk-in') ?></td>
          <td><?= status_badge($order['status']) ?></td>
          <td><?= e(money((float) $order['total'] - (float) $order['paid'])) ?></td>
          <td><a href="<?= e(base_url('orders/view.php?id=' . $order['id'])) ?>">Collect</a> · <a href="<?= e(base_url('orders/bill.php?id=' . $order['id'])) ?>" target="_blank">Bill</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<section class="panel">
  <h2>Payments</h2>
  <form class="filters" method="get">
    <select class="form-select" name="method"><option value="">All methods</option><?php foreach (['cash','upi','card'] as $item): ?><option value="<?= $item ?>"<?= selected($method, $item) ?>><?= e(strtoupper($item)) ?></option><?php endforeach; ?></select>
    <select class="form-select" name="status"><option value="">All statuses</option><?php foreach (['paid','pending','failed','refunded'] as $item): ?><option value="<?= $item ?>"<?= selected($status, $item) ?>><?= e(ucfirst($item)) ?></option><?php endforeach; ?></select>
    <input class="form-control" type="date" name="from" value="<?= e($from) ?>">
    <input class="form-control" type="date" name="to" value="<?= e($to) ?>">
    <button class="btn btn-dark" type="submit">Filter</button>
  </form>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>When</th><th>Invoice</th><th>Order</th><th>Method</th><th>Status</th><th>Amount</th></tr></thead>
      <tbody>
      <?php if (!$paged['rows']): ?><tr><td colspan="6" class="muted">No payments match this filter.</td></tr><?php endif; ?>
      <?php foreach ($paged['rows'] as $payment): ?>
        <tr>
          <td><?= e(format_dt($payment['paid_at'] ?: $payment['created_at'])) ?></td>
          <td><?= $payment['invoice_number'] ? '<a href="' . e(base_url('orders/bill.php?id=' . $payment['order_id'])) . '">' . e($payment['invoice_number']) . '</a>' : '—' ?></td>
          <td><a href="<?= e(base_url('orders/view.php?id=' . $payment['order_id'])) ?>"><?= e($payment['order_number']) ?></a></td>
          <td><?= e(strtoupper($payment['method'])) ?><?= $payment['reference_no'] ? '<br><small class="muted">' . e($payment['reference_no']) . '</small>' : '' ?></td>
          <td><?= status_badge($payment['status']) ?></td>
          <td><?= e(money($payment['amount'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php render_pagination($paged['meta']['page'], $paged['meta']['pages']); ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
