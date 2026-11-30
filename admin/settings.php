<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);

$pageTitle = 'Settings';
$activeNav = 'settings';
$error = '';
$keys = ['restaurant_name', 'restaurant_address', 'restaurant_phone', 'restaurant_email', 'gstin', 'tax_percent', 'currency_symbol', 'invoice_footer'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = post_line('restaurant_name', 120);
    $tax = (float) ($_POST['tax_percent'] ?? 0);
    $email = post_line('restaurant_email', 150);
    if ($name === '') {
        $error = 'Restaurant name is required.';
    } elseif ($tax < 0 || $tax > 28) {
        $error = 'Enter a GST rate between 0 and 28.';
    } elseif ($email !== '' && !valid_email($email)) {
        $error = 'Enter a valid restaurant email.';
    } else {
        save_settings([
            'restaurant_name' => $name,
            'restaurant_address' => post_line('restaurant_address', 255),
            'restaurant_phone' => post_line('restaurant_phone', 30),
            'restaurant_email' => $email,
            'gstin' => post_line('gstin', 20),
            'tax_percent' => (string) round($tax, 2),
            'currency_symbol' => post_line('currency_symbol', 5) ?: '₹',
            'invoice_footer' => post_line('invoice_footer', 255),
        ]);
        flash('success', 'Restaurant settings saved.');
        redirect('admin/settings.php');
    }
}

$values = [];
foreach ($keys as $key) {
    $values[$key] = $_POST[$key] ?? get_setting($key);
}
require __DIR__ . '/../includes/header.php';
?>
<section class="panel" style="max-width:760px">
  <h2>Restaurant profile</h2>
  <p class="muted">These details appear on bills and invoices. GST is calculated on every new order.</p>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="form-grid">
    <?= csrf_field() ?>
    <div><label class="form-label">Restaurant name</label><input class="form-control" name="restaurant_name" value="<?= e($values['restaurant_name']) ?>" required></div>
    <div><label class="form-label">Phone</label><input class="form-control" name="restaurant_phone" value="<?= e($values['restaurant_phone']) ?>"></div>
    <div class="full"><label class="form-label">Address</label><input class="form-control" name="restaurant_address" value="<?= e($values['restaurant_address']) ?>"></div>
    <div><label class="form-label">Email</label><input class="form-control" name="restaurant_email" value="<?= e($values['restaurant_email']) ?>"></div>
    <div><label class="form-label">GSTIN</label><input class="form-control" name="gstin" value="<?= e($values['gstin']) ?>"></div>
    <div><label class="form-label">GST %</label><input class="form-control" type="number" min="0" max="28" step="0.01" name="tax_percent" value="<?= e($values['tax_percent']) ?>" required></div>
    <div><label class="form-label">Currency symbol</label><input class="form-control" name="currency_symbol" value="<?= e($values['currency_symbol']) ?>" required></div>
    <div class="full"><label class="form-label">Invoice footer</label><input class="form-control" name="invoice_footer" value="<?= e($values['invoice_footer']) ?>"></div>
    <div class="full"><button class="btn btn-primary" type="submit">Save settings</button></div>
  </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
