<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff']);

$pageTitle = 'New order';
$activeNav = 'orders';
$error = '';
$menu = db()->query("SELECT menu_items.*, categories.name AS category_name FROM menu_items INNER JOIN categories ON categories.id = menu_items.category_id WHERE menu_items.is_available = 1 ORDER BY categories.sort_order, menu_items.name")->fetchAll();
$tables = db()->query('SELECT id, table_number, capacity, status FROM restaurant_tables ORDER BY table_number')->fetchAll();
$customers = db()->query('SELECT id, name, phone FROM customers ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $orderId = create_order($_POST, current_user());
        flash('success', 'Order created.');
        redirect('orders/view.php?id=' . $orderId);
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    }
}

$menuJson = array_map(static function (array $item): array {
    return [
        'id' => (int) $item['id'],
        'name' => $item['name'],
        'price' => (float) $item['price'],
        'category' => $item['category_name'],
        'food_type' => $item['food_type'],
        'image' => !empty($item['image_path']) ? base_url($item['image_path']) : '',
    ];
}, $menu);
$oldCart = [];
foreach ((array) ($_POST['items'] ?? []) as $row) {
    if (is_array($row)) {
        $oldCart[] = ['menu_item_id' => (int) ($row['menu_item_id'] ?? 0), 'qty' => (int) ($row['qty'] ?? 0)];
    }
}
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
require __DIR__ . '/../includes/header.php';
?>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<?php if (!$menu): ?>
  <section class="panel empty-panel"><h2>The menu is empty</h2><p>Add available dishes before taking an order.</p><?php if (current_user()['role'] === 'admin'): ?><a class="btn btn-primary" href="<?= e(base_url('menu/index.php')) ?>">Go to menu</a><?php endif; ?></section>
<?php else: ?>
<form method="post" id="order-builder" data-tax="<?= e((string) tax_percent()) ?>" data-currency="<?= e(get_setting('currency_symbol', '₹')) ?>">
  <?= csrf_field() ?>
  <div class="order-layout">
    <section class="panel menu-browser">
      <label class="form-label" for="menu-search">Menu</label>
      <input class="form-control mb-2" id="menu-search" placeholder="Search dishes">
      <div id="menu-list"></div>
    </section>
    <section class="panel cart-panel">
      <h2>Ticket</h2>
      <div class="mb-2"><label class="form-label">Table</label>
        <select class="form-select" name="table_id">
          <option value="0">Takeaway</option>
          <?php foreach ($tables as $table): ?><option value="<?= (int) $table['id'] ?>"<?= selected($_POST['table_id'] ?? 0, $table['id']) ?>><?= e($table['table_number']) ?> · <?= (int) $table['capacity'] ?> seats · <?= e($table['status']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="mb-2"><label class="form-label">Existing guest</label>
        <select class="form-select" name="customer_id">
          <option value="0">Walk-in</option>
          <?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>"<?= selected($_POST['customer_id'] ?? 0, $customer['id']) ?>><?= e($customer['name'] . ' · ' . $customer['phone']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-grid mb-2">
        <div><label class="form-label">New guest</label><input class="form-control" name="new_customer_name" value="<?= e($_POST['new_customer_name'] ?? '') ?>" placeholder="Name"></div>
        <div><label class="form-label">Mobile</label><input class="form-control" name="new_customer_phone" value="<?= e($_POST['new_customer_phone'] ?? '') ?>" placeholder="Used to save the guest"></div>
      </div>
      <div id="cart-lines"></div>
      <div id="cart-inputs"></div>
      <div class="form-grid mt-3">
        <div><label class="form-label">Discount</label>
          <select class="form-select" name="discount_type" id="discount-type">
            <option value="none"<?= selected($_POST['discount_type'] ?? '', 'none') ?>>None</option>
            <option value="percent"<?= selected($_POST['discount_type'] ?? '', 'percent') ?>>Percent</option>
            <option value="fixed"<?= selected($_POST['discount_type'] ?? '', 'fixed') ?>>Fixed amount</option>
          </select>
        </div>
        <div><label class="form-label">Discount value</label><input class="form-control" type="number" min="0" step="0.01" name="discount_value" id="discount-value" value="<?= e($_POST['discount_value'] ?? '0') ?>"></div>
      </div>
      <p class="muted mt-2 mb-1">GST <?= e((string) tax_percent()) ?>% is added on the server.</p>
      <div class="total-line"><span>Subtotal</span><strong id="sum-subtotal">0</strong></div>
      <div class="total-line"><span>Discount</span><strong id="sum-discount">0</strong></div>
      <div class="total-line"><span>GST</span><strong id="sum-tax">0</strong></div>
      <div class="total-line grand"><span>Total</span><strong id="sum-total">0</strong></div>
      <div class="mb-3"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2"><?= e($_POST['notes'] ?? '') ?></textarea></div>
      <button class="btn btn-primary w-100" type="submit">Place order</button>
    </section>
  </div>
</form>
<script type="application/json" id="menu-data"><?= json_encode($menuJson, $flags) ?></script>
<script type="application/json" id="old-cart"><?= json_encode($oldCart, $flags) ?></script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
