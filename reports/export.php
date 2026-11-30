<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/data.php';
require_role(['admin']);

$filters = report_filters();
$report = report_dataset($filters);
$filename = $filters['type'] . '-' . $filters['from'] . '-to-' . $filters['to'] . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, $report['columns']);
foreach ($report['rows'] as $row) {
    if ($filters['type'] === 'sales') {
        fputcsv($out, [$row['label'], $row['orders'], $row['revenue']]);
    } elseif ($filters['type'] === 'orders') {
        fputcsv($out, [$row['order_number'], $row['created_at'], $row['customer_name'] ?: 'Walk-in', $row['table_number'] ?: 'Takeaway', $row['status'], $row['subtotal'], $row['discount_amount'], $row['tax_amount'], $row['total']]);
    } elseif ($filters['type'] === 'items') {
        fputcsv($out, [$row['item_name'], $row['qty'], $row['sales']]);
    } elseif ($filters['type'] === 'payments') {
        fputcsv($out, [$row['paid_at'], $row['order_number'], $row['invoice_number'], $row['method'], $row['status'], $row['amount'], $row['reference_no']]);
    } else {
        fputcsv($out, [$row['created_at'], $row['name'], $row['type'], $row['quantity'], $row['stock_after'], $row['unit'], $row['user_name'], $row['note']]);
    }
}
if ($filters['type'] === 'inventory') {
    fputcsv($out, []);
    fputcsv($out, ['Ingredient', 'Unit', 'On hand', 'Minimum', 'Cost per unit']);
    foreach ($report['stock'] as $item) {
        fputcsv($out, [$item['name'], $item['unit'], $item['stock_qty'], $item['min_stock'], $item['cost_per_unit']]);
    }
}
fclose($out);
exit;
