<?php
declare(strict_types=1);
$restaurantName = $restaurantName ?? get_setting('restaurant_name', APP_NAME);
$navItems = [
    ['id' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'grid-1x2', 'href' => 'index.php', 'roles' => ['admin', 'staff']],
    ['id' => 'menu', 'label' => 'Menu', 'icon' => 'journal-richtext', 'href' => 'menu/index.php', 'roles' => ['admin', 'staff']],
    ['id' => 'tables', 'label' => 'Tables', 'icon' => 'layout-wtf', 'href' => 'tables/index.php', 'roles' => ['admin', 'staff']],
    ['id' => 'orders', 'label' => 'Orders', 'icon' => 'receipt', 'href' => 'orders/index.php', 'roles' => ['admin', 'staff']],
    ['id' => 'kitchen', 'label' => 'Kitchen', 'icon' => 'fire', 'href' => 'kitchen/index.php', 'roles' => ['admin', 'staff', 'kitchen']],
    ['id' => 'customers', 'label' => 'Customers', 'icon' => 'people', 'href' => 'customers/index.php', 'roles' => ['admin', 'staff']],
    ['id' => 'reservations', 'label' => 'Reservations', 'icon' => 'calendar-check', 'href' => 'reservations/index.php', 'roles' => ['admin', 'staff']],
    ['id' => 'inventory', 'label' => 'Inventory', 'icon' => 'box-seam', 'href' => 'inventory/index.php', 'roles' => ['admin']],
    ['id' => 'billing', 'label' => 'Billing', 'icon' => 'credit-card', 'href' => 'billing/index.php', 'roles' => ['admin', 'staff']],
    ['id' => 'reports', 'label' => 'Reports', 'icon' => 'bar-chart', 'href' => 'reports/index.php', 'roles' => ['admin']],
    ['id' => 'users', 'label' => 'Users', 'icon' => 'person-gear', 'href' => 'admin/users.php', 'roles' => ['admin']],
    ['id' => 'employees', 'label' => 'Employees', 'icon' => 'person-badge', 'href' => 'admin/employees.php', 'roles' => ['admin']],
    ['id' => 'settings', 'label' => 'Settings', 'icon' => 'sliders', 'href' => 'admin/settings.php', 'roles' => ['admin']],
];
$role = (string) (current_user()['role'] ?? '');
?>
<aside class="sidebar" id="sidebar">
  <a class="brand" href="<?= e(base_url($role === 'kitchen' ? 'kitchen/index.php' : 'index.php')) ?>">
    <span class="brand-mark">ST</span>
    <span>
      <strong><?= e($restaurantName) ?></strong>
      <small>Restaurant system</small>
    </span>
  </a>
  <nav class="side-nav">
    <?php foreach ($navItems as $item): ?>
      <?php if (!in_array($role, $item['roles'], true)) { continue; } ?>
      <a class="side-link<?= $activeNav === $item['id'] ? ' active' : '' ?>" href="<?= e(base_url($item['href'])) ?>">
        <i class="bi bi-<?= e($item['icon']) ?>"></i>
        <span><?= e($item['label']) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
  <a class="side-link logout-link" href="<?= e(base_url('logout.php')) ?>">
    <i class="bi bi-box-arrow-right"></i>
    <span>Log out</span>
  </a>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
