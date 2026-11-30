<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/init.php';

if (current_user()) {
    redirect('index.php');
}

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = clean_line((string) ($_POST['username'] ?? ''), 150);
    $password = (string) ($_POST['password'] ?? '');
    if ($username === '' || $password === '') {
        $error = 'Enter your username and password.';
    } else {
        $error = attempt_login($username, $password);
        if ($error === '') {
            redirect('index.php');
        }
    }
}
$restaurant = 'The Saffron Table';
try {
    $restaurant = get_setting('restaurant_name', APP_NAME);
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in · <?= e($restaurant) ?></title>
  <link rel="icon" href="<?= e(base_url('assets/images/favicon.svg')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,560&family=Outfit:wght@340;520&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= e(base_url('assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body>
  <main class="login-shell">
    <section class="login-story">
      <div>
        <p class="eyebrow" style="color:#ead7b2">Restaurant management</p>
        <h1><?= e($restaurant) ?></h1>
      </div>
      <p>Service, kitchen, billing, and inventory in one dining-room desk.</p>
    </section>
    <section class="login-panel">
      <form class="login-card" method="post" autocomplete="off">
        <?= csrf_field() ?>
        <p class="eyebrow">Welcome back</p>
        <h2>Sign in</h2>
        <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
        <div class="mb-3">
          <label class="form-label" for="username">Username or email</label>
          <input class="form-control" id="username" name="username" value="<?= e($username) ?>" required autofocus>
        </div>
        <div class="mb-3">
          <label class="form-label" for="password">Password</label>
          <input class="form-control" id="password" type="password" name="password" required>
        </div>
        <button class="btn btn-primary w-100" type="submit">Enter the floor</button>
        <div class="mt-4 small">
          <p class="mb-1"><strong>Local test accounts</strong></p>
          <p class="mb-0 muted">admin / Admin@123<br>staff / Staff@123<br>kitchen / Kitchen@123</p>
        </div>
      </form>
    </section>
  </main>
</body>
</html>
