<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff']);

$pageTitle = 'Reservations';
$activeNav = 'reservations';
$error = '';
$editId = (int) ($_GET['edit'] ?? 0);
$customers = db()->query('SELECT id, name, phone FROM customers ORDER BY name')->fetchAll();
$tables = db()->query('SELECT id, table_number, capacity FROM restaurant_tables ORDER BY table_number')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $id = (int) ($_POST['id'] ?? 0);
        $tableId = (int) ($_POST['table_id'] ?? 0);
        $guests = (int) ($_POST['guest_count'] ?? 0);
        $duration = (int) ($_POST['duration_minutes'] ?? 90);
        $status = (string) ($_POST['status'] ?? 'pending');
        $date = (string) ($_POST['reserve_date'] ?? '');
        $time = (string) ($_POST['reserve_time'] ?? '');
        $notes = post_block('notes', 500);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)) {
            throw new InvalidArgumentException('Choose a reservation date and time.');
        }
        $reservedAt = $date . ' ' . $time . ':00';
        if ($id === 0 && strtotime($reservedAt) < time() - 300) {
            throw new InvalidArgumentException('Choose a current or future time.');
        }
        if ($guests < 1 || $duration < 30 || $duration > 300 || !in_array($status, ['pending', 'confirmed', 'seated', 'completed', 'cancelled'], true)) {
            throw new InvalidArgumentException('Check the guest count, duration, and status.');
        }
        $tableStmt = db()->prepare('SELECT capacity FROM restaurant_tables WHERE id = ?');
        $tableStmt->execute([$tableId]);
        $capacity = $tableStmt->fetchColumn();
        if ($capacity === false) {
            throw new InvalidArgumentException('Select a table.');
        }
        if ($guests > (int) $capacity) {
            throw new InvalidArgumentException('This table seats ' . $capacity . ' guests.');
        }
        if (reservation_conflict($tableId, $reservedAt, $duration, $id)) {
            throw new InvalidArgumentException('That table already has a reservation in this time window.');
        }

        $customerId = (int) ($_POST['customer_id'] ?? 0);
        if ($customerId > 0) {
            $exists = db()->prepare('SELECT id FROM customers WHERE id = ?');
            $exists->execute([$customerId]);
            if (!$exists->fetchColumn()) {
                throw new InvalidArgumentException('Select a valid guest.');
            }
        } else {
            $name = post_line('new_customer_name', 100);
            $phone = post_line('new_customer_phone', 20);
            if ($name === '' || !valid_phone($phone)) {
                throw new InvalidArgumentException('Select a guest or enter a name and mobile number.');
            }
            $found = db()->prepare('SELECT id FROM customers WHERE phone = ?');
            $found->execute([$phone]);
            $customerId = (int) $found->fetchColumn();
            if ($customerId === 0) {
                db()->prepare('INSERT INTO customers (name, phone) VALUES (?, ?)')->execute([$name, $phone]);
                $customerId = (int) db()->lastInsertId();
            }
        }

        $pdo = db();
        $pdo->beginTransaction();
        $params = [$customerId, $tableId, $guests, $reservedAt, $duration, $status, $notes !== '' ? $notes : null];
        if ($id > 0) {
            $params[] = $id;
            $pdo->prepare('UPDATE reservations SET customer_id = ?, table_id = ?, guest_count = ?, reserved_at = ?, duration_minutes = ?, status = ?, notes = ? WHERE id = ?')->execute($params);
        } else {
            $params[] = (int) current_user()['id'];
            $pdo->prepare('INSERT INTO reservations (customer_id, table_id, guest_count, reserved_at, duration_minutes, status, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute($params);
        }
        if ($status === 'seated') {
            $pdo->prepare("UPDATE restaurant_tables SET status = 'occupied' WHERE id = ?")->execute([$tableId]);
        } elseif (in_array($status, ['completed', 'cancelled'], true)) {
            refresh_table_status($pdo, $tableId);
        }
        $pdo->commit();
        flash('success', $id > 0 ? 'Reservation updated.' : 'Reservation booked.');
        redirect('reservations/index.php');
    } catch (InvalidArgumentException $exception) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        $error = $exception->getMessage();
        $editId = (int) ($_POST['id'] ?? 0);
    } catch (PDOException $exception) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        $error = 'The reservation could not be saved.';
    }
}

$edit = null;
if ($editId) {
    $stmt = db()->prepare('SELECT * FROM reservations WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch() ?: null;
}
$filterDate = (string) ($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDate)) {
    $filterDate = date('Y-m-d');
}
$statusFilter = (string) ($_GET['status'] ?? '');
$where = ' WHERE DATE(r.reserved_at) = ?';
$params = [$filterDate];
if (in_array($statusFilter, ['pending', 'confirmed', 'seated', 'completed', 'cancelled'], true)) {
    $where .= ' AND r.status = ?';
    $params[] = $statusFilter;
}
$rows = db()->prepare('SELECT r.*, c.name AS customer_name, c.phone, t.table_number FROM reservations r INNER JOIN customers c ON c.id = r.customer_id INNER JOIN restaurant_tables t ON t.id = r.table_id ' . $where . ' ORDER BY r.reserved_at');
$rows->execute($params);
$list = $rows->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="split">
  <div class="panel">
    <h2>Bookings</h2>
    <form class="filters" method="get">
      <input class="form-control" type="date" name="date" value="<?= e($filterDate) ?>">
      <select class="form-select" name="status"><option value="">All statuses</option><?php foreach (['pending','confirmed','seated','completed','cancelled'] as $status): ?><option value="<?= $status ?>"<?= selected($statusFilter, $status) ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select>
      <button class="btn btn-dark" type="submit">Filter</button>
    </form>
    <div class="table-responsive">
      <table class="table">
        <thead><tr><th>When</th><th>Guest</th><th>Table</th><th>Guests</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php if (!$list): ?><tr><td colspan="6" class="muted">No reservations on this date.</td></tr><?php endif; ?>
        <?php foreach ($list as $reservation): ?>
          <tr>
            <td><?= e(date('h:i A', strtotime($reservation['reserved_at']))) ?><br><small class="muted"><?= (int) $reservation['duration_minutes'] ?> min</small></td>
            <td><?= e($reservation['customer_name']) ?><br><small class="muted"><?= e($reservation['phone']) ?></small></td>
            <td><?= e($reservation['table_number']) ?></td>
            <td><?= (int) $reservation['guest_count'] ?></td>
            <td><?= status_badge($reservation['status']) ?></td>
            <td><a href="<?= e(base_url('reservations/index.php?edit=' . $reservation['id'] . '&date=' . $filterDate)) ?>">Edit</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="panel">
    <h2><?= $edit ? 'Edit reservation' : 'Book a table' ?></h2>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <div class="mb-2"><label class="form-label">Guest</label>
        <select class="form-select" name="customer_id"><option value="0">New guest</option><?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>"<?= selected($edit['customer_id'] ?? 0, $customer['id']) ?>><?= e($customer['name'] . ' · ' . $customer['phone']) ?></option><?php endforeach; ?></select>
      </div>
      <div class="form-grid mb-2">
        <div><label class="form-label">New guest name</label><input class="form-control" name="new_customer_name"></div>
        <div><label class="form-label">Mobile</label><input class="form-control" name="new_customer_phone"></div>
      </div>
      <div class="mb-2"><label class="form-label">Table</label>
        <select class="form-select" name="table_id" required><?php foreach ($tables as $table): ?><option value="<?= (int) $table['id'] ?>"<?= selected($edit['table_id'] ?? 0, $table['id']) ?>><?= e($table['table_number']) ?> · <?= (int) $table['capacity'] ?> seats</option><?php endforeach; ?></select>
      </div>
      <div class="form-grid mb-2">
        <div><label class="form-label">Date</label><input class="form-control" type="date" name="reserve_date" value="<?= e($edit ? date('Y-m-d', strtotime($edit['reserved_at'])) : date('Y-m-d')) ?>" required></div>
        <div><label class="form-label">Time</label><input class="form-control" type="time" name="reserve_time" value="<?= e($edit ? date('H:i', strtotime($edit['reserved_at'])) : '19:00') ?>" required></div>
      </div>
      <div class="form-grid mb-2">
        <div><label class="form-label">Guests</label><input class="form-control" type="number" min="1" name="guest_count" value="<?= e($edit['guest_count'] ?? 2) ?>" required></div>
        <div><label class="form-label">Duration (minutes)</label><input class="form-control" type="number" min="30" max="300" name="duration_minutes" value="<?= e($edit['duration_minutes'] ?? 90) ?>" required></div>
      </div>
      <div class="mb-2"><label class="form-label">Status</label>
        <select class="form-select" name="status"><?php foreach (['pending','confirmed','seated','completed','cancelled'] as $status): ?><option value="<?= $status ?>"<?= selected($edit['status'] ?? 'confirmed', $status) ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select>
      </div>
      <div class="mb-3"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2"><?= e($edit['notes'] ?? '') ?></textarea></div>
      <button class="btn btn-primary" type="submit"><?= $edit ? 'Update reservation' : 'Book table' ?></button>
    </form>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
