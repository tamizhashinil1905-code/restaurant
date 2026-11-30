<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff']);

$pageTitle = 'Tables';
$activeNav = 'tables';
$isAdmin = current_user()['role'] === 'admin';
$error = '';
$editId = (int) ($_GET['edit'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');
    try {
        if ($action === 'status') {
            $status = (string) ($_POST['status'] ?? '');
            if (!in_array($status, ['available', 'occupied', 'reserved'], true)) {
                throw new InvalidArgumentException('Unknown table status.');
            }
            db()->prepare('UPDATE restaurant_tables SET status = ? WHERE id = ?')->execute([$status, (int) ($_POST['id'] ?? 0)]);
            flash('success', 'Table status updated.');
            redirect('tables/index.php');
        }
        if (!$isAdmin) {
            throw new InvalidArgumentException('Only an administrator can add or remove tables.');
        }
        if ($action === 'delete') {
            db()->prepare('DELETE FROM restaurant_tables WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Table removed.');
            redirect('tables/index.php');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $number = post_line('table_number', 20);
        $capacity = (int) ($_POST['capacity'] ?? 0);
        $location = post_line('location', 80);
        $notes = post_line('notes', 255);
        $status = (string) ($_POST['status'] ?? 'available');
        if ($number === '' || $capacity < 1 || $capacity > 30 || !in_array($status, ['available', 'occupied', 'reserved'], true)) {
            throw new InvalidArgumentException('Enter a table number and a capacity between 1 and 30.');
        }
        $params = [$number, $capacity, $status, $location !== '' ? $location : null, $notes !== '' ? $notes : null];
        if ($id > 0) {
            $params[] = $id;
            db()->prepare('UPDATE restaurant_tables SET table_number = ?, capacity = ?, status = ?, location = ?, notes = ? WHERE id = ?')->execute($params);
            flash('success', 'Table updated.');
        } else {
            db()->prepare('INSERT INTO restaurant_tables (table_number, capacity, status, location, notes) VALUES (?, ?, ?, ?, ?)')->execute($params);
            flash('success', 'Table added.');
        }
        redirect('tables/index.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        $error = $exception->getCode() === '23000' ? 'That table number already exists, or the table is used by an order or reservation.' : 'The table could not be saved.';
    }
}

$edit = null;
if ($isAdmin && $editId) {
    $stmt = db()->prepare('SELECT * FROM restaurant_tables WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch() ?: null;
}
$tables = db()->query("SELECT restaurant_tables.*, (SELECT COUNT(*) FROM orders o WHERE o.table_id = restaurant_tables.id AND o.status IN ('pending','confirmed','preparing','ready','served')) AS open_orders FROM restaurant_tables ORDER BY table_number")->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="split">
  <div class="panel">
    <h2>Floor plan</h2>
    <div class="table-responsive">
      <table class="table">
        <thead><tr><th>Table</th><th>Seats</th><th>Location</th><th>Open orders</th><th>Status</th><?php if ($isAdmin): ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($tables as $table): ?>
          <tr>
            <td><strong><?= e($table['table_number']) ?></strong></td>
            <td><?= (int) $table['capacity'] ?></td>
            <td><?= e($table['location'] ?: '—') ?></td>
            <td><?= (int) $table['open_orders'] ?></td>
            <td>
              <form method="post" class="d-flex gap-2">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="status">
                <input type="hidden" name="id" value="<?= (int) $table['id'] ?>">
                <select class="form-select form-select-sm" name="status">
                  <?php foreach (['available', 'occupied', 'reserved'] as $status): ?><option value="<?= $status ?>"<?= selected($table['status'], $status) ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?>
                </select>
                <button class="btn btn-sm btn-dark" type="submit">Update</button>
              </form>
            </td>
            <?php if ($isAdmin): ?>
            <td class="inline-actions">
              <a href="<?= e(base_url('tables/index.php?edit=' . $table['id'])) ?>">Edit</a>
              <form method="post" data-confirm="Delete this table?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $table['id'] ?>"><button class="btn btn-sm btn-light" type="submit">Delete</button></form>
            </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php if ($isAdmin): ?>
  <div class="panel">
    <h2><?= $edit ? 'Edit table' : 'Add table' ?></h2>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <div class="mb-2"><label class="form-label">Table number</label><input class="form-control" name="table_number" value="<?= e($edit['table_number'] ?? '') ?>" required></div>
      <div class="mb-2"><label class="form-label">Capacity</label><input class="form-control" type="number" min="1" max="30" name="capacity" value="<?= e($edit['capacity'] ?? 4) ?>" required></div>
      <div class="mb-2"><label class="form-label">Location</label><input class="form-control" name="location" value="<?= e($edit['location'] ?? '') ?>"></div>
      <div class="mb-2"><label class="form-label">Notes</label><input class="form-control" name="notes" value="<?= e($edit['notes'] ?? '') ?>"></div>
      <div class="mb-3"><label class="form-label">Status</label>
        <select class="form-select" name="status"><?php foreach (['available', 'occupied', 'reserved'] as $status): ?><option value="<?= $status ?>"<?= selected($edit['status'] ?? 'available', $status) ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select>
      </div>
      <button class="btn btn-primary" type="submit">Save table</button>
    </form>
  </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
