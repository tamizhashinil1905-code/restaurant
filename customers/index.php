<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff']);

$pageTitle = 'Customers';
$activeNav = 'customers';
$isAdmin = current_user()['role'] === 'admin';
$error = '';
$editId = (int) ($_GET['edit'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');
    try {
        if ($action === 'delete') {
            if (!$isAdmin) {
                throw new InvalidArgumentException('Only an administrator can delete customers.');
            }
            db()->prepare('DELETE FROM customers WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Customer removed.');
            redirect('customers/index.php');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $name = post_line('name', 100);
        $phone = post_line('phone', 20);
        $email = post_line('email', 150);
        $address = post_line('address', 255);
        $notes = post_block('notes', 500);
        if ($name === '' || !valid_phone($phone)) {
            throw new InvalidArgumentException('Enter the guest name and a valid mobile number.');
        }
        if ($email !== '' && !valid_email($email)) {
            throw new InvalidArgumentException('Enter a valid email or leave it blank.');
        }
        $params = [$name, $phone, $email !== '' ? $email : null, $address !== '' ? $address : null, $notes !== '' ? $notes : null];
        if ($id > 0) {
            $params[] = $id;
            db()->prepare('UPDATE customers SET name = ?, phone = ?, email = ?, address = ?, notes = ? WHERE id = ?')->execute($params);
            flash('success', 'Customer updated.');
        } else {
            db()->prepare('INSERT INTO customers (name, phone, email, address, notes) VALUES (?, ?, ?, ?, ?)')->execute($params);
            flash('success', 'Customer added.');
        }
        redirect('customers/index.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
        $editId = (int) ($_POST['id'] ?? $editId);
    } catch (PDOException $exception) {
        $error = $exception->getCode() === '23000'
            ? 'That mobile number is already used, or the guest has orders and cannot be deleted.'
            : 'The customer could not be saved.';
    }
}

$edit = null;
if ($editId) {
    $stmt = db()->prepare('SELECT * FROM customers WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch() ?: null;
}
$q = clean_line((string) ($_GET['q'] ?? ''), 80);
$where = '';
$params = [];
if ($q !== '') {
    $where = ' WHERE name LIKE ? OR phone LIKE ? OR email LIKE ?';
    $params = ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%'];
}
$paged = fetch_paged(
    "SELECT customers.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = customers.id AND o.status <> 'cancelled') AS order_count, (SELECT COALESCE(SUM(p.amount),0) FROM payments p INNER JOIN orders o ON o.id = p.order_id WHERE o.customer_id = customers.id AND p.status = 'paid') AS spent FROM customers " . $where . ' ORDER BY customers.name',
    'SELECT COUNT(*) FROM customers ' . $where,
    $params
);
require __DIR__ . '/../includes/header.php';
?>
<section class="split">
  <div class="panel">
    <div class="panel-head"><h2>Guests</h2></div>
    <form class="filters" method="get"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Name, mobile, or email"><button class="btn btn-dark" type="submit">Search</button></form>
    <div class="table-responsive">
      <table class="table">
        <thead><tr><th>Guest</th><th>Orders</th><th>Spent</th><th></th></tr></thead>
        <tbody>
        <?php if (!$paged['rows']): ?><tr><td colspan="4" class="muted">No guests yet.</td></tr><?php endif; ?>
        <?php foreach ($paged['rows'] as $customer): ?>
          <tr>
            <td><a href="<?= e(base_url('customers/view.php?id=' . $customer['id'])) ?>"><?= e($customer['name']) ?></a><br><small class="muted"><?= e($customer['phone']) ?></small></td>
            <td><?= (int) $customer['order_count'] ?></td>
            <td><?= e(money($customer['spent'])) ?></td>
            <td class="inline-actions">
              <a href="<?= e(base_url('customers/index.php?edit=' . $customer['id'])) ?>">Edit</a>
              <?php if ($isAdmin): ?><form method="post" data-confirm="Delete this customer?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $customer['id'] ?>"><button class="btn btn-sm btn-light" type="submit">Delete</button></form><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php render_pagination($paged['meta']['page'], $paged['meta']['pages']); ?>
  </div>
  <div class="panel">
    <h2><?= $edit ? 'Edit guest' : 'Add guest' ?></h2>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <div class="mb-2"><label class="form-label">Name</label><input class="form-control" name="name" value="<?= e($edit['name'] ?? '') ?>" required></div>
      <div class="mb-2"><label class="form-label">Mobile</label><input class="form-control" name="phone" value="<?= e($edit['phone'] ?? '') ?>" required></div>
      <div class="mb-2"><label class="form-label">Email</label><input class="form-control" name="email" value="<?= e($edit['email'] ?? '') ?>"></div>
      <div class="mb-2"><label class="form-label">Address</label><input class="form-control" name="address" value="<?= e($edit['address'] ?? '') ?>"></div>
      <div class="mb-3"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="3"><?= e($edit['notes'] ?? '') ?></textarea></div>
      <button class="btn btn-primary" type="submit">Save guest</button>
    </form>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
