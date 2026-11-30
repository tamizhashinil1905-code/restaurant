<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);

$pageTitle = 'Employees';
$activeNav = 'employees';
$error = '';
$editId = (int) ($_GET['edit'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'delete') {
            db()->prepare('DELETE FROM employees WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Employee removed.');
            redirect('admin/employees.php');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $name = post_line('name', 100);
        $phone = post_line('phone', 20);
        $email = post_line('email', 150);
        $designation = post_line('designation', 80);
        $joinDate = (string) ($_POST['join_date'] ?? '');
        $salary = ($_POST['salary'] ?? '') === '' ? null : round((float) $_POST['salary'], 2);
        $status = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';
        $userId = (int) ($_POST['user_id'] ?? 0);
        if ($name === '' || !valid_phone($phone) || $designation === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $joinDate)) {
            throw new InvalidArgumentException('Name, mobile, designation, and join date are required.');
        }
        if ($email !== '' && !valid_email($email)) {
            throw new InvalidArgumentException('Enter a valid email or leave it blank.');
        }
        if ($salary !== null && $salary < 0) {
            throw new InvalidArgumentException('Salary cannot be negative.');
        }
        if ($userId > 0) {
            $user = db()->prepare('SELECT id FROM users WHERE id = ?');
            $user->execute([$userId]);
            if (!$user->fetchColumn()) {
                throw new InvalidArgumentException('Select a valid user account.');
            }
        }
        $params = [$userId > 0 ? $userId : null, $name, $phone, $email !== '' ? $email : null, $designation, $salary, $joinDate, $status];
        if ($id > 0) {
            $params[] = $id;
            db()->prepare('UPDATE employees SET user_id = ?, name = ?, phone = ?, email = ?, designation = ?, salary = ?, join_date = ?, status = ? WHERE id = ?')->execute($params);
            flash('success', 'Employee updated.');
        } else {
            db()->prepare('INSERT INTO employees (user_id, name, phone, email, designation, salary, join_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute($params);
            flash('success', 'Employee added.');
        }
        redirect('admin/employees.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
        $editId = (int) ($_POST['id'] ?? 0);
    } catch (PDOException $exception) {
        $error = $exception->getCode() === '23000' ? 'That user account is already linked to an employee.' : 'The employee could not be saved.';
    }
}

$edit = null;
if ($editId) {
    $stmt = db()->prepare('SELECT * FROM employees WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch() ?: null;
}
$users = db()->query('SELECT id, name, username FROM users ORDER BY name')->fetchAll();
$employees = db()->query('SELECT employees.*, users.username FROM employees LEFT JOIN users ON users.id = employees.user_id ORDER BY employees.name')->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="split">
  <div class="panel">
    <div class="panel-head"><h2>Team</h2></div>
    <div class="table-responsive">
      <table class="table">
        <thead><tr><th>Name</th><th>Role</th><th>Joined</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($employees as $employee): ?>
          <tr>
            <td><?= e($employee['name']) ?><br><small class="muted"><?= e($employee['phone']) ?><?= $employee['username'] ? ' · ' . e($employee['username']) : '' ?></small></td>
            <td><?= e($employee['designation']) ?></td>
            <td><?= e(format_date($employee['join_date'])) ?></td>
            <td><?= status_badge($employee['status']) ?></td>
            <td class="inline-actions">
              <a href="<?= e(base_url('admin/employees.php?edit=' . $employee['id'])) ?>">Edit</a>
              <form method="post" data-confirm="Remove this employee record?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $employee['id'] ?>">
                <button class="btn btn-sm btn-light" type="submit">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="panel">
    <h2><?= $edit ? 'Edit employee' : 'Add employee' ?></h2>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <div class="mb-2"><label class="form-label">Name</label><input class="form-control" name="name" value="<?= e($edit['name'] ?? '') ?>" required></div>
      <div class="mb-2"><label class="form-label">Mobile</label><input class="form-control" name="phone" value="<?= e($edit['phone'] ?? '') ?>" required></div>
      <div class="mb-2"><label class="form-label">Email</label><input class="form-control" name="email" value="<?= e($edit['email'] ?? '') ?>"></div>
      <div class="mb-2"><label class="form-label">Designation</label><input class="form-control" name="designation" value="<?= e($edit['designation'] ?? '') ?>" required></div>
      <div class="mb-2"><label class="form-label">Join date</label><input class="form-control" type="date" name="join_date" value="<?= e($edit['join_date'] ?? date('Y-m-d')) ?>" required></div>
      <div class="mb-2"><label class="form-label">Salary</label><input class="form-control" type="number" min="0" step="0.01" name="salary" value="<?= e($edit['salary'] ?? '') ?>"></div>
      <div class="mb-2"><label class="form-label">Linked login</label>
        <select class="form-select" name="user_id">
          <option value="0">No login</option>
          <?php foreach ($users as $user): ?><option value="<?= (int) $user['id'] ?>"<?= selected($edit['user_id'] ?? 0, $user['id']) ?>><?= e($user['name'] . ' (' . $user['username'] . ')') ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="mb-3"><label class="form-label">Status</label>
        <select class="form-select" name="status"><option value="active"<?= selected($edit['status'] ?? 'active', 'active') ?>>Active</option><option value="inactive"<?= selected($edit['status'] ?? '', 'inactive') ?>>Inactive</option></select>
      </div>
      <button class="btn btn-primary" type="submit">Save employee</button>
    </form>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
