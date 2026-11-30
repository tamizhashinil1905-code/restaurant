<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/init.php';
require_login();

if ((current_user()['role'] ?? '') === 'kitchen') {
    redirect('kitchen/index.php');
}

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
$isAdmin = current_user()['role'] === 'admin';
$loadChart = $isAdmin;

$totalOrders = (int) db()->query("SELECT COUNT(*) FROM orders WHERE status <> 'cancelled'")->fetchColumn();
$pendingOrders = (int) db()->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn();
$completedOrders = (int) db()->query("SELECT COUNT(*) FROM orders WHERE status = 'completed'")->fetchColumn();
$menuCount = (int) db()->query('SELECT COUNT(*) FROM menu_items')->fetchColumn();
$openTables = (int) db()->query("SELECT COUNT(*) FROM restaurant_tables WHERE status = 'available'")->fetchColumn();
$lowStock = (int) db()->query('SELECT COUNT(*) FROM ingredients WHERE stock_qty <= min_stock')->fetchColumn();
$totalSales = (float) db()->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'paid'")->fetchColumn();
$todaySales = (float) db()->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'paid' AND DATE(paid_at) = CURDATE()")->fetchColumn();

$recent = db()->query("SELECT o.*, c.name AS customer_name, t.table_number FROM orders o LEFT JOIN customers c ON c.id = o.customer_id LEFT JOIN restaurant_tables t ON t.id = o.table_id ORDER BY o.id DESC LIMIT 8")->fetchAll();
$reservations = db()->query("SELECT r.*, c.name AS customer_name, t.table_number FROM reservations r INNER JOIN customers c ON c.id = r.customer_id INNER JOIN restaurant_tables t ON t.id = r.table_id WHERE DATE(r.reserved_at) = CURDATE() AND r.status IN ('pending','confirmed','seated') ORDER BY r.reserved_at LIMIT 6")->fetchAll();

$chart = ['labels' => [], 'values' => []];
if ($isAdmin) {
    $rows = db()->query("SELECT DATE(paid_at) AS day, SUM(amount) AS total FROM payments WHERE status = 'paid' AND paid_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(paid_at)")->fetchAll();
    $map = [];
    foreach ($rows as $row) {
        $map[$row['day']] = (float) $row['total'];
    }
    for ($i = 6; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime('-' . $i . ' days'));
        $chart['labels'][] = date('d M', strtotime($day));
        $chart['values'][] = $map[$day] ?? 0;
    }
    $popular = db()->query("SELECT oi.item_name, SUM(oi.quantity) AS qty FROM order_items oi INNER JOIN orders o ON o.id = oi.order_id WHERE o.status <> 'cancelled' AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY oi.item_name ORDER BY qty DESC LIMIT 5")->fetchAll();
} else {
    $popular = [];
}

require __DIR__ . '/includes/header.php';
?>
<section class="stat-grid">
  <?php if ($isAdmin): ?>
    <a class="stat-card" href="<?= e(base_url('reports/index.php')) ?>"><i class="bi bi-cash-stack"></i><span>Total sales</span><strong><?= e(money($totalSales)) ?></strong></a>
    <a class="stat-card" href="<?= e(base_url('reports/index.php?range=today')) ?>"><i class="bi bi-sunrise"></i><span>Today's revenue</span><strong><?= e(money($todaySales)) ?></strong></a>
  <?php endif; ?>
  <a class="stat-card" href="<?= e(base_url('orders/index.php')) ?>"><i class="bi bi-receipt"></i><span>Total orders</span><strong><?= $totalOrders ?></strong></a>
  <a class="stat-card" href="<?= e(base_url('orders/index.php?status=pending')) ?>"><i class="bi bi-hourglass-split"></i><span>Pending orders</span><strong><?= $pendingOrders ?></strong></a>
  <a class="stat-card" href="<?= e(base_url('orders/index.php?status=completed')) ?>"><i class="bi bi-check2-circle"></i><span>Completed orders</span><strong><?= $completedOrders ?></strong></a>
  <a class="stat-card" href="<?= e(base_url('menu/index.php')) ?>"><i class="bi bi-journal-richtext"></i><span>Menu items</span><strong><?= $menuCount ?></strong></a>
  <a class="stat-card" href="<?= e(base_url('tables/index.php')) ?>"><i class="bi bi-layout-wtf"></i><span>Available tables</span><strong><?= $openTables ?></strong></a>
  <?php if ($isAdmin): ?>
    <a class="stat-card" href="<?= e(base_url('inventory/index.php')) ?>"><i class="bi bi-exclamation-triangle"></i><span>Low-stock items</span><strong><?= $lowStock ?></strong></a>
  <?php endif; ?>
</section>

<section class="split">
  <div class="panel">
    <div class="panel-head">
      <h2>Recent orders</h2>
      <a href="<?= e(base_url('orders/create.php')) ?>">New order</a>
    </div>
    <div class="table-responsive">
      <table class="table">
        <thead><tr><th>Order</th><th>Guest</th><th>Status</th><th>Total</th></tr></thead>
        <tbody>
        <?php if (!$recent): ?><tr><td colspan="4" class="muted">No orders yet.</td></tr><?php endif; ?>
        <?php foreach ($recent as $order): ?>
          <tr>
            <td><a href="<?= e(base_url('orders/view.php?id=' . $order['id'])) ?>"><?= e($order['order_number']) ?></a><br><small class="muted"><?= e($order['table_number'] ? 'Table ' . $order['table_number'] : 'Takeaway') ?></small></td>
            <td><?= e($order['customer_name'] ?: 'Walk-in') ?></td>
            <td><?= status_badge($order['status']) ?></td>
            <td><?= e(money($order['total'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div>
    <?php if ($isAdmin): ?>
      <div class="panel mb-3">
        <h2>Last 7 days</h2>
        <div class="chart-wrap"><canvas id="salesChart" data-chart="<?= e(json_encode($chart, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>"></canvas></div>
      </div>
      <div class="panel">
        <h2>Popular this month</h2>
        <?php if (!$popular): ?><p class="muted">Sales will appear here after completed tickets.</p><?php endif; ?>
        <ul class="mb-0">
          <?php foreach ($popular as $item): ?><li><?= e($item['item_name']) ?> · <?= (int) $item['qty'] ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php else: ?>
      <div class="panel">
        <h2>Today's reservations</h2>
        <?php if (!$reservations): ?><p class="muted">No reservations for today.</p><?php endif; ?>
        <?php foreach ($reservations as $reservation): ?>
          <p class="mb-2"><strong><?= e(date('h:i A', strtotime($reservation['reserved_at']))) ?></strong> <?= e($reservation['customer_name']) ?><br><small class="muted">Table <?= e($reservation['table_number']) ?> · <?= (int) $reservation['guest_count'] ?> guests</small></p>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php if ($isAdmin && $reservations): ?>
<section class="panel mt-3">
  <h2>Reservations today</h2>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Time</th><th>Guest</th><th>Table</th><th>Guests</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($reservations as $reservation): ?>
        <tr>
          <td><?= e(date('h:i A', strtotime($reservation['reserved_at']))) ?></td>
          <td><?= e($reservation['customer_name']) ?></td>
          <td><?= e($reservation['table_number']) ?></td>
          <td><?= (int) $reservation['guest_count'] ?></td>
          <td><?= status_badge($reservation['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
