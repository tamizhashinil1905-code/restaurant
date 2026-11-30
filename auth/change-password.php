<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_login();

$pageTitle = 'Change password';
$activeNav = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $current = (string) ($_POST['current_password'] ?? '');
    $next = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    $stmt = db()->prepare('SELECT password FROM users WHERE id = ?');
    $stmt->execute([(int) current_user()['id']]);
    $hash = (string) $stmt->fetchColumn();
    if (!password_verify($current, $hash)) {
        $error = 'The current password is incorrect.';
    } elseif (strlen($next) < 8) {
        $error = 'Use at least 8 characters for the new password.';
    } elseif ($next !== $confirm) {
        $error = 'The new passwords do not match.';
    } else {
        db()->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($next, PASSWORD_DEFAULT), (int) current_user()['id']]);
        flash('success', 'Password updated.');
        redirect('auth/change-password.php');
    }
}

require __DIR__ . '/../includes/header.php';
?>
<section class="panel" style="max-width:560px">
  <h2>Update your password</h2>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="mt-3">
    <?= csrf_field() ?>
    <div class="mb-3"><label class="form-label">Current password</label><input class="form-control" type="password" name="current_password" required></div>
    <div class="mb-3"><label class="form-label">New password</label><input class="form-control" type="password" name="new_password" minlength="8" required></div>
    <div class="mb-3"><label class="form-label">Confirm new password</label><input class="form-control" type="password" name="confirm_password" minlength="8" required></div>
    <button class="btn btn-primary" type="submit">Save password</button>
  </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
