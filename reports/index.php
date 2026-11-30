<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/data.php';
require_role(['admin']);

$pageTitle = 'Reports';
$activeNav = 'reports';
$filters = report_filters();
$report = report_dataset($filters);
$query = $_GET;
$query['type'] = $filters['type'];
$export = base_url('reports/export.php?' . http_build_query($filters));
require __DIR__ . '/../includes/header.php';
?>
<section class="panel">
  <div class="panel-head">
    <h2>Business reports</h2>
    <a class="btn btn-dark" href="<?= e($export) ?>">Export CSV</a>
  </div>
  <form class="filters" method="get">
    <select class="form-select" name="type">
      <?php foreach (['sales' => 'Sales', 'orders' => 'Orders', 'items' => 'Popular items', 'payments' => 'Payments', 'inventory' => 'Inventory'] as $key => $label): ?>
        <option value="<?= e($key) ?>"<?= selected($filters['type'], $key) ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <select class="form-select" name="range">
      <?php foreach (['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'custom' => 'Custom dates'] as $key => $label): ?>
        <option value="<?= e($key) ?>"<?= selected($filters['range'], $key) ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <select class="form-select" name="group">
      <option value="day"<?= selected($filters['group'], 'day') ?>>Daily</option>
      <option value="week"<?= selected($filters['group'], 'week') ?>>Weekly</option>
      <option value="month"<?= selected($filters['group'], 'month') ?>>Monthly</option>
    </select>
    <input class="form-control" type="date" name="from" value="<?= e($filters['from']) ?>">
    <input class="form-control" type="date" name="to" value="<?= e($filters['to']) ?>">
    <button class="btn btn-primary" type="submit">Apply</button>
  </form>
  <p class="muted"><?= e(format_date($filters['from'])) ?> to <?= e(format_date($filters['to'])) ?></p>
  <?php if ($filters['type'] === 'inventory'): ?>
    <h3 class="h5">Current stock</h3>
    <div class="table-responsive mb-3">
      <table class="table">
        <thead><tr><th>Ingredient</th><th>On hand</th><th>Minimum</th><th>Cost / unit</th></tr></thead>
        <tbody>
        <?php foreach ($report['stock'] as $item): ?>
          <tr class="<?= (float) $item['stock_qty'] <= (float) $item['min_stock'] ? 'low-stock' : '' ?>">
            <td><?= e($item['name']) ?></td>
            <td><?= e(number_format((float) $item['stock_qty'], 2) . ' ' . $item['unit']) ?></td>
            <td><?= e(number_format((float) $item['min_stock'], 2)) ?></td>
            <td><?= e(money($item['cost_per_unit'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$report['stock']): ?><tr><td colspan="4" class="muted">No ingredients yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <h3 class="h5">Movements in this period</h3>
  <?php endif; ?>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><?php foreach ($report['columns'] as $column): ?><th><?= e($column) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php if (!$report['rows']): ?><tr><td colspan="<?= count($report['columns']) ?>" class="muted">No records in this period.</td></tr><?php endif; ?>
      <?php foreach ($report['rows'] as $row): ?>
        <tr>
          <?php if ($filters['type'] === 'sales'): ?>
            <td><?= e($row['label']) ?></td><td><?= (int) $row['orders'] ?></td><td><?= e(money($row['revenue'])) ?></td>
          <?php elseif ($filters['type'] === 'orders'): ?>
            <td><?= e($row['order_number']) ?></td><td><?= e(format_dt($row['created_at'])) ?></td><td><?= e($row['customer_name'] ?: 'Walk-in') ?></td><td><?= e($row['table_number'] ?: 'Takeaway') ?></td><td><?= status_badge($row['status']) ?></td><td><?= e(money($row['subtotal'])) ?></td><td><?= e(money($row['discount_amount'])) ?></td><td><?= e(money($row['tax_amount'])) ?></td><td><?= e(money($row['total'])) ?></td>
          <?php elseif ($filters['type'] === 'items'): ?>
            <td><?= e($row['item_name']) ?></td><td><?= (int) $row['qty'] ?></td><td><?= e(money($row['sales'])) ?></td>
          <?php elseif ($filters['type'] === 'payments'): ?>
            <td><?= e(format_dt($row['paid_at'])) ?></td><td><?= e($row['order_number']) ?></td><td><?= e($row['invoice_number'] ?: '—') ?></td><td><?= e(strtoupper($row['method'])) ?></td><td><?= status_badge($row['status']) ?></td><td><?= e(money($row['amount'])) ?></td><td><?= e($row['reference_no'] ?: '—') ?></td>
          <?php else: ?>
            <td><?= e(format_dt($row['created_at'])) ?></td><td><?= e($row['name']) ?></td><td><?= e(ucfirst($row['type'])) ?></td><td><?= e(number_format((float) $row['quantity'], 2)) ?></td><td><?= e(number_format((float) $row['stock_after'], 2)) ?></td><td><?= e($row['unit']) ?></td><td><?= e($row['user_name']) ?></td><td><?= e($row['note'] ?: '—') ?></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
