<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);

$pageTitle = 'Users';
$activeNav = 'users';
$error = '';
$editId = (int) ($_GET['edit'] ?? 0);
$roles = db()->query('SELECT id, name, slug FROM roles ORDER BY id')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = post_line('name', 100);
            $username = post_line('username', 50);
            $email = post_line('email', 150);
            $phone = post_line('phone', 20);
            $roleId = (int) ($_POST['role_id'] ?? 0);
            $status = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';
            $password = (string) ($_POST['password'] ?? '');
            if ($name === '' || !preg_match('/^[A-Za-z0-9_.]{3,50}$/', $username) || !valid_email($email)) {
                throw new InvalidArgumentException('Enter a name, a username of 3–50 letters or numbers, and a valid email.');
            }
            if ($phone !== '' && !valid_phone($phone)) {
                throw new InvalidArgumentException('Enter a valid phone number.');
            }
            $roleOk = db()->prepare('SELECT id FROM roles WHERE id = ?');
            $roleOk->execute([$roleId]);
            if (!$roleOk->fetchColumn()) {
                throw new InvalidArgumentException('Select a role.');
            }
            if ($id === (int) current_user()['id'] && $status === 'inactive') {
                throw new InvalidArgumentException('You cannot deactivate your own account.');
            }
            if ($id > 0) {
                $current = db()->prepare('SELECT role_id, status FROM users WHERE id = ?');
                $current->execute([$id]);
                $existing = $current->fetch();
                if (!$existing) {
                    throw new InvalidArgumentException('User not found.');
                }
                $adminRole = (int) db()->query("SELECT id FROM roles WHERE slug = 'admin'")->fetchColumn();
                if ((int) $existing['role_id'] === $adminRole && ($roleId !== $adminRole || $status === 'inactive')) {
                    $admins = db()->prepare("SELECT COUNT(*) FROM users WHERE role_id = ? AND status = 'active' AND id <> ?");
                    $admins->execute([$adminRole, $id]);
                    if ((int) $admins->fetchColumn() < 1) {
                        throw new InvalidArgumentException('Keep at least one active administrator.');
                    }
                }
                if ($password !== '' && strlen($password) < 8) {
                    throw new InvalidArgumentException('New passwords need at least 8 characters.');
                }
                $sql = 'UPDATE users SET role_id = ?, name = ?, username = ?, email = ?, phone = ?, status = ?';
                $params = [$roleId, $name, $username, $email, $phone !== '' ? $phone : null, $status];
                if ($password !== '') {
                    $sql .= ', password = ?';
                    $params[] = password_hash($password, PASSWORD_DEFAULT);
                }
                $sql .= ' WHERE id = ?';
                $params[] = $id;
                db()->prepare($sql)->execute($params);
                flash('success', 'User updated.');
            } else {
                if (strlen($password) < 8) {
                    throw new InvalidArgumentException('Set a password of at least 8 characters.');
                }
                db()->prepare('INSERT INTO users (role_id, name, username, email, password, phone, status) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$roleId, $name, $username, $email, password_hash($password, PASSWORD_DEFAULT), $phone !== '' ? $phone : null, $status]);
                flash('success', 'User created.');
            }
            redirect('admin/users.php');
        }
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
        $editId = (int) ($_POST['id'] ?? 0);
    } catch (PDOException $exception) {
        $error = $exception->getCode() === '23000' ? 'That username or email is already in use.' : 'The user could not be saved.';
        $editId = (int) ($_POST['id'] ?? 0);
    }
}

$edit = null;
if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch() ?: null;
}
$users = db()->query('SELECT users.*, roles.name AS role_name FROM users INNER JOIN roles ON roles.id = users.role_id ORDER BY users.name')->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="split-even split">
  <div class="panel">
    <h2><?= $edit ? 'Edit user' : 'New user' ?></h2>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form-grid">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <div><label class="form-label">Name</label><input class="form-control" name="name" value="<?= e($edit['name'] ?? '') ?>" required></div>
      <div><label class="form-label">Username</label><input class="form-control" name="username" value="<?= e($edit['username'] ?? '') ?>" required></div>
      <div><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="<?= e($edit['email'] ?? '') ?>" required></div>
      <div><label class="form-label">Phone</label><input class="form-control" name="phone" value="<?= e($edit['phone'] ?? '') ?>"></div>
      <div><label class="form-label">Role</label>
        <select class="form-select" name="role_id" required>
          <?php foreach ($roles as $role): ?><option value="<?= (int) $role['id'] ?>"<?= selected($edit['role_id'] ?? 2, $role['id']) ?>><?= e($role['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="form-label">Status</label>
        <select class="form-select" name="status">
          <option value="active"<?= selected($edit['status'] ?? 'active', 'active') ?>>Active</option>
          <option value="inactive"<?= selected($edit['status'] ?? '', 'inactive') ?>>Inactive</option>
        </select>
      </div>
      <div class="full"><label class="form-label"><?= $edit ? 'New password (optional)' : 'Password' ?></label><input class="form-control" type="password" name="password" <?= $edit ? '' : 'required' ?> minlength="8"></div>
      <div class="full"><button class="btn btn-primary" type="submit">Save user</button> <?php if ($edit): ?><a href="<?= e(base_url('admin/users.php')) ?>">Cancel</a><?php endif; ?></div>
    </form>
  </div>
  <div class="panel">
    <h2>Accounts</h2>
    <div class="table-responsive">
      <table class="table">
        <thead><tr><th>Name</th><th>Role</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $user): ?>
          <tr>
            <td><?= e($user['name']) ?><br><small class="muted"><?= e($user['username']) ?> · <?= e($user['email']) ?></small></td>
            <td><?= e($user['role_name']) ?></td>
            <td><?= status_badge($user['status']) ?><br><small class="muted"><?= e($user['last_login_at'] ? format_dt($user['last_login_at']) : 'Never signed in') ?></small></td>
            <td><a href="<?= e(base_url('admin/users.php?edit=' . $user['id'])) ?>">Edit</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
