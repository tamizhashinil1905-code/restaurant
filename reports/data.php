<?php
declare(strict_types=1);

function report_filters(): array
{
    $today = date('Y-m-d');
    $range = (string) ($_GET['range'] ?? 'month');
    if ($range === 'today') {
        $from = $to = $today;
    } elseif ($range === 'week') {
        $from = date('Y-m-d', strtotime('monday this week'));
        $to = $today;
    } elseif ($range === 'custom') {
        $from = (string) ($_GET['from'] ?? $today);
        $to = (string) ($_GET['to'] ?? $today);
    } else {
        $range = 'month';
        $from = date('Y-m-01');
        $to = $today;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $from = $today;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $to = $today;
    }
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    $group = (string) ($_GET['group'] ?? 'day');
    if (!in_array($group, ['day', 'week', 'month'], true)) {
        $group = 'day';
    }
    $type = (string) ($_GET['type'] ?? 'sales');
    if (!in_array($type, ['sales', 'orders', 'items', 'payments', 'inventory'], true)) {
        $type = 'sales';
    }
    return compact('range', 'from', 'to', 'group', 'type') + [
        'from_dt' => $from . ' 00:00:00',
        'to_dt' => $to . ' 23:59:59',
    ];
}

function report_dataset(array $filters): array
{
    $from = $filters['from_dt'];
    $to = $filters['to_dt'];
    if ($filters['type'] === 'orders') {
        $stmt = db()->prepare('SELECT o.order_number, o.created_at, o.status, o.subtotal, o.discount_amount, o.tax_amount, o.total, c.name AS customer_name, t.table_number FROM orders o LEFT JOIN customers c ON c.id = o.customer_id LEFT JOIN restaurant_tables t ON t.id = o.table_id WHERE o.created_at BETWEEN ? AND ? ORDER BY o.id DESC');
        $stmt->execute([$from, $to]);
        return ['columns' => ['Order', 'When', 'Guest', 'Table', 'Status', 'Subtotal', 'Discount', 'GST', 'Total'], 'rows' => $stmt->fetchAll()];
    }
    if ($filters['type'] === 'items') {
        $stmt = db()->prepare("SELECT oi.item_name, SUM(oi.quantity) AS qty, SUM(oi.line_total) AS sales FROM order_items oi INNER JOIN orders o ON o.id = oi.order_id WHERE o.status <> 'cancelled' AND o.created_at BETWEEN ? AND ? GROUP BY oi.item_name ORDER BY qty DESC");
        $stmt->execute([$from, $to]);
        return ['columns' => ['Item', 'Quantity', 'Sales'], 'rows' => $stmt->fetchAll()];
    }
    if ($filters['type'] === 'payments') {
        $stmt = db()->prepare("SELECT p.paid_at, o.order_number, i.invoice_number, p.method, p.status, p.amount, p.reference_no FROM payments p INNER JOIN orders o ON o.id = p.order_id LEFT JOIN invoices i ON i.id = p.invoice_id WHERE p.created_at BETWEEN ? AND ? ORDER BY p.id DESC");
        $stmt->execute([$from, $to]);
        return ['columns' => ['When', 'Order', 'Invoice', 'Method', 'Status', 'Amount', 'Reference'], 'rows' => $stmt->fetchAll()];
    }
    if ($filters['type'] === 'inventory') {
        $stmt = db()->prepare('SELECT it.created_at, ig.name, it.type, it.quantity, it.stock_after, ig.unit, u.name AS user_name, it.note FROM inventory_transactions it INNER JOIN ingredients ig ON ig.id = it.ingredient_id INNER JOIN users u ON u.id = it.user_id WHERE it.created_at BETWEEN ? AND ? ORDER BY it.id DESC');
        $stmt->execute([$from, $to]);
        $stock = db()->query('SELECT name, unit, stock_qty, min_stock, cost_per_unit FROM ingredients ORDER BY name')->fetchAll();
        return ['columns' => ['When', 'Ingredient', 'Type', 'Change', 'Balance', 'Unit', 'By', 'Note'], 'rows' => $stmt->fetchAll(), 'stock' => $stock];
    }
    if ($filters['group'] === 'week') {
        $sql = "SELECT YEARWEEK(paid_at, 1) AS bucket, MIN(DATE(paid_at)) AS label, COUNT(DISTINCT order_id) AS orders, SUM(amount) AS revenue FROM payments WHERE status = 'paid' AND paid_at BETWEEN ? AND ? GROUP BY YEARWEEK(paid_at, 1) ORDER BY bucket";
    } elseif ($filters['group'] === 'month') {
        $sql = "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS bucket, DATE_FORMAT(paid_at, '%Y-%m') AS label, COUNT(DISTINCT order_id) AS orders, SUM(amount) AS revenue FROM payments WHERE status = 'paid' AND paid_at BETWEEN ? AND ? GROUP BY DATE_FORMAT(paid_at, '%Y-%m') ORDER BY bucket";
    } else {
        $sql = "SELECT DATE(paid_at) AS bucket, DATE(paid_at) AS label, COUNT(DISTINCT order_id) AS orders, SUM(amount) AS revenue FROM payments WHERE status = 'paid' AND paid_at BETWEEN ? AND ? GROUP BY DATE(paid_at) ORDER BY bucket";
    }
    $stmt = db()->prepare($sql);
    $stmt->execute([$from, $to]);
    return ['columns' => ['Period', 'Orders', 'Revenue'], 'rows' => $stmt->fetchAll()];
}
