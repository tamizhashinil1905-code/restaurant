<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff', 'kitchen']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    try {
        update_order_status($id, (string) ($_POST['status'] ?? ''), current_user());
        flash('success', 'Kitchen status updated.');
    } catch (InvalidArgumentException $exception) {
        flash('danger', $exception->getMessage());
    }
    redirect('kitchen/index.php');
}

$pageTitle = 'Kitchen';
$activeNav = 'kitchen';
$autoRefresh = 15;
$active = db()->query("SELECT o.*, t.table_number, c.name AS customer_name, TIMESTAMPDIFF(MINUTE, o.created_at, NOW()) AS age_minutes FROM orders o LEFT JOIN restaurant_tables t ON t.id = o.table_id LEFT JOIN customers c ON c.id = o.customer_id WHERE o.status IN ('pending','confirmed','preparing','ready') ORDER BY o.created_at")->fetchAll();
$ids = array_map(static fn (array $order): int => (int) $order['id'], $active);
$itemsByOrder = [];
if ($ids) {
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT oi.order_id, oi.item_name, oi.quantity, mi.food_type, mi.image_path FROM order_items oi LEFT JOIN menu_items mi ON mi.id = oi.menu_item_id WHERE oi.order_id IN ($placeholders)");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $item) {
        $itemsByOrder[(int) $item['order_id']][] = $item;
    }
}
$done = db()->query("SELECT o.order_number, o.status, t.table_number FROM orders o LEFT JOIN restaurant_tables t ON t.id = o.table_id WHERE o.status IN ('served','completed') AND DATE(o.status_updated_at) = CURDATE() ORDER BY o.status_updated_at DESC LIMIT 12")->fetchAll();
$columns = [
    'Incoming' => array_values(array_filter($active, static fn ($order) => in_array($order['status'], ['pending', 'confirmed'], true))),
    'Preparing' => array_values(array_filter($active, static fn ($order) => $order['status'] === 'preparing')),
    'Ready' => array_values(array_filter($active, static fn ($order) => $order['status'] === 'ready')),
];
require __DIR__ . '/../includes/header.php';
?>
<div class="panel-head mb-3">
  <h2 class="h4" id="refreshLabel">Refreshing in 15s</h2>
  <button class="btn btn-light" type="button" id="refreshToggle">Pause refresh</button>
</div>
<section class="kitchen-board">
  <?php foreach ($columns as $label => $orders): ?>
    <div>
      <h2 class="h5"><?= e($label) ?> <span class="muted"><?= count($orders) ?></span></h2>
      <?php if (!$orders): ?><p class="muted">Nothing here.</p><?php endif; ?>
      <?php foreach ($orders as $order): ?>
        <?php $next = next_order_statuses((string) $order['status'], (string) current_user()['role']); ?>
        <article class="ticket<?= ((int) $order['age_minutes'] >= 20 && $order['status'] !== 'ready') ? ' late' : '' ?>">
          <header>
            <strong><?= e($order['order_number']) ?></strong>
            <?= status_badge($order['status']) ?>
          </header>
          <p class="mb-1"><?= e($order['table_number'] ? 'Table ' . $order['table_number'] : 'Takeaway') ?> · <?= e($order['customer_name'] ?: 'Walk-in') ?></p>
          <p class="muted"><?= (int) $order['age_minutes'] ?> min since the ticket opened</p>
          <ul>
            <?php foreach ($itemsByOrder[(int) $order['id']] ?? [] as $item): ?>
              <li class="ticket-item"><?php if (!empty($item['image_path'])): ?><img class="thumb" src="<?= e(base_url($item['image_path'])) ?>" alt="<?= e($item['item_name']) ?>"><?php endif; ?><span><?= (int) $item['quantity'] ?> × <?= e($item['item_name']) ?></span></li>
            <?php endforeach; ?>
          </ul>
          <?php if ($order['notes']): ?><p><?= e($order['notes']) ?></p><?php endif; ?>
          <?php foreach ($next as $status): ?>
            <?php if (!in_array($status, ['preparing', 'ready'], true)) { continue; } ?>
            <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="status" value="<?= e($status) ?>"><button class="btn btn-sm btn-dark" type="submit"><?= $status === 'preparing' ? 'Start' : 'Mark ready' ?></button></form>
          <?php endforeach; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  <div>
    <h2 class="h5">Finished today</h2>
    <?php if (!$done): ?><p class="muted">Served tickets show up here.</p><?php endif; ?>
    <?php foreach ($done as $order): ?>
      <article class="ticket"><header><strong><?= e($order['order_number']) ?></strong><?= status_badge($order['status']) ?></header><p class="mb-0"><?= e($order['table_number'] ? 'Table ' . $order['table_number'] : 'Takeaway') ?></p></article>
    <?php endforeach; ?>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
