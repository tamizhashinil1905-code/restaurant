<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);

$pageTitle = 'Inventory';
$activeNav = 'inventory';
$error = '';
$editId = (int) ($_GET['edit'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'stock') {
            adjust_stock((int) ($_POST['id'] ?? 0), (string) ($_POST['type'] ?? ''), (float) ($_POST['quantity'] ?? 0), (string) ($_POST['note'] ?? ''), (int) current_user()['id']);
            flash('success', 'Stock updated.');
            redirect('inventory/index.php');
        }
        if ($action === 'delete') {
            db()->prepare('DELETE FROM ingredients WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Ingredient removed.');
            redirect('inventory/index.php');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $name = post_line('name', 120);
        $unit = post_line('unit', 30);
        $min = round((float) ($_POST['min_stock'] ?? 0), 2);
        $cost = round((float) ($_POST['cost_per_unit'] ?? 0), 2);
        if ($name === '' || $unit === '' || $min < 0 || $cost < 0) {
            throw new InvalidArgumentException('Enter a name, unit, and non-negative stock levels.');
        }
        if ($id > 0) {
            db()->prepare('UPDATE ingredients SET name = ?, unit = ?, min_stock = ?, cost_per_unit = ? WHERE id = ?')->execute([$name, $unit, $min, $cost, $id]);
            flash('success', 'Ingredient updated.');
        } else {
            $opening = round((float) ($_POST['opening_stock'] ?? 0), 2);
            if ($opening < 0) {
                throw new InvalidArgumentException('Opening stock cannot be negative.');
            }
            $pdo = db();
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO ingredients (name, unit, stock_qty, min_stock, cost_per_unit) VALUES (?, ?, 0, ?, ?)')->execute([$name, $unit, $min, $cost]);
            $newId = (int) $pdo->lastInsertId();
            $pdo->commit();
            if ($opening > 0) {
                adjust_stock($newId, 'in', $opening, 'Opening stock', (int) current_user()['id']);
            }
            flash('success', 'Ingredient added.');
        }
        redirect('inventory/index.php');
    } catch (InvalidArgumentException $exception) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        $error = $exception->getCode() === '23000' ? 'That ingredient already exists or has stock history.' : 'Inventory could not be saved.';
    }
}

$edit = null;
if ($editId) {
    $stmt = db()->prepare('SELECT * FROM ingredients WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch() ?: null;
}
$ingredients = db()->query('SELECT * FROM ingredients ORDER BY name')->fetchAll();
$history = db()->query('SELECT inventory_transactions.*, ingredients.name, ingredients.unit, users.name AS user_name FROM inventory_transactions INNER JOIN ingredients ON ingredients.id = inventory_transactions.ingredient_id INNER JOIN users ON users.id = inventory_transactions.user_id ORDER BY inventory_transactions.id DESC LIMIT 25')->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="split">
  <div class="panel">
    <h2>Stock</h2>
    <div class="table-responsive">
      <table class="table">
        <thead><tr><th>Ingredient</th><th>On hand</th><th>Minimum</th><th>Update</th></tr></thead>
        <tbody>
        <?php if (!$ingredients): ?><tr><td colspan="4" class="muted">No ingredients yet.</td></tr><?php endif; ?>
        <?php foreach ($ingredients as $item): ?>
          <?php $low = (float) $item['stock_qty'] <= (float) $item['min_stock']; ?>
          <tr>
            <td><a href="<?= e(base_url('inventory/index.php?edit=' . $item['id'])) ?>"><?= e($item['name']) ?></a><?php if ($low): ?><br><span class="low-stock">Low stock</span><?php endif; ?></td>
            <td class="<?= $low ? 'low-stock' : '' ?>"><?= e(number_format((float) $item['stock_qty'], 2)) ?> <?= e($item['unit']) ?></td>
            <td><?= e(number_format((float) $item['min_stock'], 2)) ?></td>
            <td>
              <form method="post" class="d-flex gap-1 flex-wrap">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="stock">
                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                <select class="form-select form-select-sm" name="type" style="width:auto"><option value="in">Add</option><option value="out">Use</option><option value="adjustment">Set to</option></select>
                <input class="form-control form-control-sm" type="number" min="0" step="0.01" name="quantity" style="width:90px" required>
                <input class="form-control form-control-sm" name="note" placeholder="Note" style="width:120px">
                <button class="btn btn-sm btn-dark" type="submit">Save</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="panel">
    <h2><?= $edit ? 'Edit ingredient' : 'Add ingredient' ?></h2>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <div class="mb-2"><label class="form-label">Name</label><input class="form-control" name="name" value="<?= e($edit['name'] ?? '') ?>" required></div>
      <div class="mb-2"><label class="form-label">Unit</label><input class="form-control" name="unit" value="<?= e($edit['unit'] ?? 'kg') ?>" required></div>
      <?php if (!$edit): ?><div class="mb-2"><label class="form-label">Opening stock</label><input class="form-control" type="number" min="0" step="0.01" name="opening_stock" value="0"></div><?php endif; ?>
      <div class="mb-2"><label class="form-label">Minimum stock</label><input class="form-control" type="number" min="0" step="0.01" name="min_stock" value="<?= e($edit['min_stock'] ?? '0') ?>" required></div>
      <div class="mb-3"><label class="form-label">Cost per unit</label><input class="form-control" type="number" min="0" step="0.01" name="cost_per_unit" value="<?= e($edit['cost_per_unit'] ?? '0') ?>" required></div>
      <button class="btn btn-primary" type="submit">Save ingredient</button>
      <?php if ($edit): ?>
        <button class="btn btn-light" type="submit" name="action" value="delete" formnovalidate onclick="return confirm('Delete this ingredient?')">Delete</button>
      <?php endif; ?>
    </form>
  </div>
</section>
<section class="panel mt-3">
  <h2>Stock history</h2>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>When</th><th>Ingredient</th><th>Type</th><th>Change</th><th>Balance</th><th>By</th><th>Note</th></tr></thead>
      <tbody>
      <?php if (!$history): ?><tr><td colspan="7" class="muted">No stock movements yet.</td></tr><?php endif; ?>
      <?php foreach ($history as $row): ?>
        <tr>
          <td><?= e(format_dt($row['created_at'])) ?></td>
          <td><?= e($row['name']) ?></td>
          <td><?= e(ucfirst($row['type'])) ?></td>
          <td><?= e(number_format((float) $row['quantity'], 2)) ?> <?= e($row['unit']) ?></td>
          <td><?= e(number_format((float) $row['stock_after'], 2)) ?></td>
          <td><?= e($row['user_name']) ?></td>
          <td><?= e($row['note'] ?: '—') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
