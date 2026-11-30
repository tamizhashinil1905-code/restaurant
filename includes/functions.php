<?php
declare(strict_types=1);

function e(null|string|int|float $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function base_url(string $path = ''): string
{
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $root = realpath(ROOT_PATH) ?: ROOT_PATH;
    $base = '';
    if ($docRoot !== '') {
        $docNorm = str_replace('\\', '/', $docRoot);
        $rootNorm = str_replace('\\', '/', $root);
        if (str_starts_with(strtolower($rootNorm), strtolower($docNorm))) {
            $base = substr($rootNorm, strlen($docNorm));
        }
    }
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    if (!preg_match('#^https?://#i', $path)) {
        $path = base_url($path);
    }
    header('Location: ' . $path);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function pull_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = (string) ($_POST['csrf_token'] ?? '');
    $known = (string) ($_SESSION['csrf_token'] ?? '');
    if ($known === '' || !hash_equals($known, $sent)) {
        http_response_code(419);
        exit('The form expired. Go back, refresh the page, and try again.');
    }
}

function clean_line(string $value, int $max): string
{
    $value = strip_tags($value);
    $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    return mb_substr($value, 0, $max);
}

function clean_block(string $value, int $max): string
{
    $value = strip_tags($value);
    $value = trim(str_replace("\r\n", "\n", $value));
    return mb_substr($value, 0, $max);
}

function post_line(string $key, int $max): string
{
    return clean_line((string) ($_POST[$key] ?? ''), $max);
}

function post_block(string $key, int $max): string
{
    return clean_block((string) ($_POST[$key] ?? ''), $max);
}

function valid_phone(string $phone): bool
{
    return (bool) preg_match('/^[0-9+\-\s()]{7,20}$/', $phone);
}

function valid_email(string $email): bool
{
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

function money(float|int|string|null $amount): string
{
    $symbol = get_setting('currency_symbol', '₹');
    return $symbol . number_format((float) $amount, 2);
}

function format_dt(?string $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $time = strtotime($value);
    return $time ? date('d M Y, h:i A', $time) : $value;
}

function format_date(?string $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $time = strtotime($value);
    return $time ? date('d M Y', $time) : $value;
}

function selected(mixed $current, mixed $expected): string
{
    return (string) $current === (string) $expected ? ' selected' : '';
}

function checked(mixed $current, mixed $expected): string
{
    return (string) $current === (string) $expected ? ' checked' : '';
}

function status_badge(string $status): string
{
    $classes = [
        'pending' => 'badge-pending',
        'confirmed' => 'badge-confirmed',
        'preparing' => 'badge-preparing',
        'ready' => 'badge-ready',
        'served' => 'badge-served',
        'completed' => 'badge-completed',
        'cancelled' => 'badge-cancelled',
        'seated' => 'badge-preparing',
        'active' => 'badge-ready',
        'inactive' => 'badge-cancelled',
        'available' => 'badge-ready',
        'occupied' => 'badge-preparing',
        'reserved' => 'badge-confirmed',
        'paid' => 'badge-ready',
        'failed' => 'badge-cancelled',
        'refunded' => 'badge-served',
        'veg' => 'badge-ready',
        'non-veg' => 'badge-cancelled',
    ];
    $class = $classes[$status] ?? 'badge-served';
    $label = ucwords(str_replace('-', ' ', $status));
    return '<span class="status-badge ' . $class . '">' . e($label) . '</span>';
}

function get_setting(string $key, string $default = ''): string
{
    $all = settings_all();
    return $all[$key] ?? $default;
}

function settings_all(): array
{
    static $settings = null;
    if (is_array($settings)) {
        return $settings;
    }
    $settings = [];
    foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $row) {
        $settings[$row['setting_key']] = (string) $row['setting_value'];
    }
    return $settings;
}

function save_settings(array $pairs): void
{
    $stmt = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    foreach ($pairs as $key => $value) {
        $stmt->execute([$key, $value]);
    }
}

function tax_percent(): float
{
    return max(0, (float) get_setting('tax_percent', '5'));
}

function render_pagination(int $page, int $pages): void
{
    if ($pages <= 1) {
        return;
    }
    $start = max(1, $page - 3);
    $end = min($pages, $start + 6);
    $start = max(1, $end - 6);
    echo '<nav class="pager" aria-label="Pagination"><ul class="pagination pagination-sm mb-0">';
    for ($i = $start; $i <= $end; $i++) {
        $query = $_GET;
        $query['page'] = $i;
        $href = '?' . http_build_query($query);
        $active = $i === $page ? ' active' : '';
        echo '<li class="page-item' . $active . '"><a class="page-link" href="' . e($href) . '">' . $i . '</a></li>';
    }
    echo '</ul></nav>';
}

function fetch_paged(string $sql, string $countSql, array $params, int $perPage = 10): array
{
    $count = db()->prepare($countSql);
    $count->execute($params);
    $meta = pager_meta((int) $count->fetchColumn(), $perPage);
    $stmt = db()->prepare($sql . ' LIMIT ? OFFSET ?');
    $index = 1;
    foreach ($params as $value) {
        $stmt->bindValue($index, $value);
        $index++;
    }
    $stmt->bindValue($index++, $meta['per_page'], PDO::PARAM_INT);
    $stmt->bindValue($index, $meta['offset'], PDO::PARAM_INT);
    $stmt->execute();
    return ['rows' => $stmt->fetchAll(), 'meta' => $meta];
}

function next_order_statuses(string $status, string $role): array
{
    $flow = [
        'pending' => ['confirmed', 'preparing', 'cancelled'],
        'confirmed' => ['preparing', 'cancelled'],
        'preparing' => ['ready', 'cancelled'],
        'ready' => ['served', 'cancelled'],
        'served' => ['completed', 'cancelled'],
    ];
    $roleCan = [
        'admin' => ['confirmed', 'preparing', 'ready', 'served', 'completed', 'cancelled'],
        'staff' => ['confirmed', 'served', 'completed', 'cancelled'],
        'kitchen' => ['preparing', 'ready'],
    ];
    return array_values(array_intersect($flow[$status] ?? [], $roleCan[$role] ?? []));
}

function pager_meta(int $total, int $perPage = 10): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, (int) ($_GET['page'] ?? 1));
    if ($page > $pages) {
        $page = $pages;
    }
    return [
        'page' => $page,
        'pages' => $pages,
        'per_page' => $perPage,
        'offset' => ($page - 1) * $perPage,
        'total' => $total,
    ];
}

function upload_menu_image(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Choose an image to upload.');
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The image could not be uploaded.');
    }
    if (($file['size'] ?? 0) > UPLOAD_MAX_BYTES) {
        throw new RuntimeException('Images must be 2 MB or smaller.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Upload a JPG, PNG, WEBP, or GIF image.');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $directory = ROOT_PATH . '/assets/uploads';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('The upload folder is not available.');
    }
    $destination = $directory . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('The image could not be saved.');
    }
    return 'assets/uploads/' . $name;
}

function delete_upload(?string $relative): void
{
    if ($relative === null || !preg_match('#^assets/uploads/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $relative)) {
        return;
    }
    $full = ROOT_PATH . '/' . $relative;
    if (is_file($full)) {
        unlink($full);
    }
}

function calc_totals(float $subtotal, string $discountType, float $discountValue, float $taxRate): array
{
    $subtotal = round($subtotal, 2);
    $discountAmount = 0.0;
    if ($discountType === 'percent') {
        $discountValue = min(100, max(0, $discountValue));
        $discountAmount = round($subtotal * ($discountValue / 100), 2);
    } elseif ($discountType === 'fixed') {
        $discountValue = max(0, $discountValue);
        $discountAmount = round(min($subtotal, $discountValue), 2);
    } else {
        $discountType = 'none';
        $discountValue = 0;
    }
    $taxable = round($subtotal - $discountAmount, 2);
    $taxAmount = round($taxable * ($taxRate / 100), 2);
    return [
        'subtotal' => $subtotal,
        'discount_type' => $discountType,
        'discount_value' => round($discountValue, 2),
        'discount_amount' => $discountAmount,
        'tax_percent' => round($taxRate, 2),
        'tax_amount' => $taxAmount,
        'total' => round($taxable + $taxAmount, 2),
    ];
}

function next_document_number(PDO $pdo, string $table, string $column, string $prefix): string
{
    $stamp = date('Ymd');
    $like = $prefix . '-' . $stamp . '-%';
    $stmt = $pdo->prepare("SELECT {$column} FROM {$table} WHERE {$column} LIKE ? ORDER BY {$column} DESC LIMIT 1");
    $stmt->execute([$like]);
    $last = $stmt->fetchColumn();
    $seq = 1;
    if (is_string($last) && preg_match('/(\d+)$/', $last, $matches)) {
        $seq = (int) $matches[1] + 1;
    }
    return sprintf('%s-%s-%04d', $prefix, $stamp, $seq);
}

function create_order(array $input, array $user): int
{
    $itemRows = $input['items'] ?? [];
    if (!is_array($itemRows) || $itemRows === []) {
        throw new InvalidArgumentException('Add at least one menu item.');
    }

    $merged = [];
    foreach ($itemRows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $id = (int) ($row['menu_item_id'] ?? 0);
        $qty = (int) ($row['qty'] ?? 0);
        if ($id < 1 || $qty < 1) {
            continue;
        }
        $merged[$id] = min(50, ($merged[$id] ?? 0) + $qty);
    }
    if ($merged === []) {
        throw new InvalidArgumentException('Add at least one menu item.');
    }

    $ids = array_keys($merged);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT id, name, price, is_available FROM menu_items WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    $menu = [];
    foreach ($stmt->fetchAll() as $item) {
        $menu[(int) $item['id']] = $item;
    }
    if (count($menu) !== count($ids)) {
        throw new InvalidArgumentException('One or more items are no longer on the menu.');
    }
    foreach ($menu as $item) {
        if ((int) $item['is_available'] !== 1) {
            throw new InvalidArgumentException($item['name'] . ' is currently unavailable.');
        }
    }

    $subtotal = 0.0;
    $lines = [];
    foreach ($merged as $id => $qty) {
        $price = round((float) $menu[$id]['price'], 2);
        $line = round($price * $qty, 2);
        $subtotal += $line;
        $lines[] = [
            'menu_item_id' => $id,
            'item_name' => $menu[$id]['name'],
            'quantity' => $qty,
            'unit_price' => $price,
            'line_total' => $line,
        ];
    }

    $discountType = (string) ($input['discount_type'] ?? 'none');
    if (!in_array($discountType, ['none', 'percent', 'fixed'], true)) {
        $discountType = 'none';
    }
    $totals = calc_totals($subtotal, $discountType, (float) ($input['discount_value'] ?? 0), tax_percent());

    $customerId = (int) ($input['customer_id'] ?? 0);
    if ($customerId > 0) {
        $exists = db()->prepare('SELECT id FROM customers WHERE id = ?');
        $exists->execute([$customerId]);
        if (!$exists->fetchColumn()) {
            throw new InvalidArgumentException('Select a valid customer.');
        }
    } else {
        $customerId = 0;
        $newName = clean_line((string) ($input['new_customer_name'] ?? ''), 100);
        $newPhone = clean_line((string) ($input['new_customer_phone'] ?? ''), 20);
        if ($newName !== '' || $newPhone !== '') {
            if ($newName === '' || !valid_phone($newPhone)) {
                throw new InvalidArgumentException('Enter a customer name and a valid mobile number.');
            }
            $found = db()->prepare('SELECT id FROM customers WHERE phone = ?');
            $found->execute([$newPhone]);
            $existingId = (int) $found->fetchColumn();
            if ($existingId > 0) {
                $customerId = $existingId;
            } else {
                $insertCustomer = db()->prepare('INSERT INTO customers (name, phone) VALUES (?, ?)');
                $insertCustomer->execute([$newName, $newPhone]);
                $customerId = (int) db()->lastInsertId();
            }
        }
    }

    $tableId = (int) ($input['table_id'] ?? 0);
    if ($tableId > 0) {
        $table = db()->prepare('SELECT id FROM restaurant_tables WHERE id = ?');
        $table->execute([$tableId]);
        if (!$table->fetchColumn()) {
            throw new InvalidArgumentException('Select a valid table.');
        }
    }

    $notes = clean_block((string) ($input['notes'] ?? ''), 500);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $orderId = 0;
        $orderNumber = '';
        $insert = $pdo->prepare('INSERT INTO orders (order_number, customer_id, table_id, created_by, status, subtotal, discount_type, discount_value, discount_amount, tax_percent, tax_amount, total, notes, status_updated_at) VALUES (?, ?, ?, ?, "pending", ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $orderNumber = next_document_number($pdo, 'orders', 'order_number', 'ORD');
            try {
                $insert->execute([
                    $orderNumber,
                    $customerId > 0 ? $customerId : null,
                    $tableId > 0 ? $tableId : null,
                    (int) $user['id'],
                    $totals['subtotal'],
                    $totals['discount_type'],
                    $totals['discount_value'],
                    $totals['discount_amount'],
                    $totals['tax_percent'],
                    $totals['tax_amount'],
                    $totals['total'],
                    $notes !== '' ? $notes : null,
                ]);
                $orderId = (int) $pdo->lastInsertId();
                break;
            } catch (PDOException $exception) {
                if ($exception->getCode() !== '23000' || $attempt === 2) {
                    throw $exception;
                }
            }
        }
        $itemInsert = $pdo->prepare('INSERT INTO order_items (order_id, menu_item_id, item_name, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($lines as $line) {
            $itemInsert->execute([$orderId, $line['menu_item_id'], $line['item_name'], $line['quantity'], $line['unit_price'], $line['line_total']]);
        }
        if ($tableId > 0) {
            refresh_table_status($pdo, $tableId);
        }
        $pdo->commit();
        return $orderId;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function update_order_status(int $orderId, string $status, array $user): void
{
    $allowed = ['pending', 'confirmed', 'preparing', 'ready', 'served', 'completed', 'cancelled'];
    if (!in_array($status, $allowed, true)) {
        throw new InvalidArgumentException('Unknown order status.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, status, table_id FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            throw new InvalidArgumentException('Order not found.');
        }
        if (!in_array($status, next_order_statuses((string) $order['status'], (string) $user['role']), true)) {
            throw new InvalidArgumentException('That status change is not available from ' . $order['status'] . '.');
        }
        $update = $pdo->prepare('UPDATE orders SET status = ?, status_updated_at = NOW() WHERE id = ?');
        $update->execute([$status, $orderId]);
        if (!empty($order['table_id'])) {
            refresh_table_status($pdo, (int) $order['table_id']);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function refresh_table_status(PDO $pdo, int $tableId): void
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE table_id = ? AND status IN ('pending','confirmed','preparing','ready','served')");
    $stmt->execute([$tableId]);
    if ((int) $stmt->fetchColumn() > 0) {
        $pdo->prepare("UPDATE restaurant_tables SET status = 'occupied' WHERE id = ?")->execute([$tableId]);
        return;
    }
    $pdo->prepare("UPDATE restaurant_tables SET status = 'available' WHERE id = ? AND status = 'occupied'")->execute([$tableId]);
}

function order_paid_amount(int $orderId): float
{
    $stmt = db()->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE order_id = ? AND status = 'paid'");
    $stmt->execute([$orderId]);
    return round((float) $stmt->fetchColumn(), 2);
}

function ensure_invoice(PDO $pdo, array $order, int $userId): int
{
    $existing = $pdo->prepare('SELECT id FROM invoices WHERE order_id = ?');
    $existing->execute([(int) $order['id']]);
    $id = (int) $existing->fetchColumn();
    if ($id > 0) {
        return $id;
    }
    $insert = $pdo->prepare('INSERT INTO invoices (invoice_number, order_id, customer_id, subtotal, discount_amount, tax_amount, total, issued_by, issued_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())');
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $number = next_document_number($pdo, 'invoices', 'invoice_number', 'INV');
        try {
            $insert->execute([
                $number,
                (int) $order['id'],
                $order['customer_id'] ?: null,
                $order['subtotal'],
                $order['discount_amount'],
                $order['tax_amount'],
                $order['total'],
                $userId,
            ]);
            return (int) $pdo->lastInsertId();
        } catch (PDOException $exception) {
            if ($exception->getCode() !== '23000' || $attempt === 2) {
                throw $exception;
            }
        }
    }
    throw new RuntimeException('Invoice number could not be created.');
}

function record_payment(int $orderId, float $amount, string $method, string $reference, int $userId): void
{
    if (!in_array($method, ['cash', 'upi', 'card'], true)) {
        throw new InvalidArgumentException('Select a payment method.');
    }
    $amount = round($amount, 2);
    if ($amount <= 0) {
        throw new InvalidArgumentException('Enter a payment amount greater than zero.');
    }
    $reference = clean_line($reference, 100);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            throw new InvalidArgumentException('Order not found.');
        }
        if ($order['status'] === 'cancelled') {
            throw new InvalidArgumentException('Cancelled orders cannot be paid.');
        }
        $paidStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE order_id = ? AND status = 'paid'");
        $paidStmt->execute([$orderId]);
        $paid = round((float) $paidStmt->fetchColumn(), 2);
        $balance = round((float) $order['total'] - $paid, 2);
        if ($amount - $balance > 0.009) {
            throw new InvalidArgumentException('Amount exceeds the balance of ' . number_format($balance, 2) . '.');
        }
        $invoiceId = ensure_invoice($pdo, $order, $userId);
        $insert = $pdo->prepare('INSERT INTO payments (order_id, invoice_id, amount, method, status, reference_no, received_by, paid_at) VALUES (?, ?, ?, ?, "paid", ?, ?, NOW())');
        $insert->execute([$orderId, $invoiceId, $amount, $method, $reference !== '' ? $reference : null, $userId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function reservation_conflict(int $tableId, string $reservedAt, int $duration, int $ignoreId = 0): bool
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM reservations WHERE table_id = ? AND id <> ? AND status IN ('pending','confirmed','seated') AND reserved_at < DATE_ADD(?, INTERVAL ? MINUTE) AND DATE_ADD(reserved_at, INTERVAL duration_minutes MINUTE) > ?");
    $stmt->execute([$tableId, $ignoreId, $reservedAt, $duration, $reservedAt]);
    return (int) $stmt->fetchColumn() > 0;
}

function adjust_stock(int $ingredientId, string $type, float $quantity, string $note, int $userId): void
{
    if (!in_array($type, ['in', 'out', 'adjustment'], true)) {
        throw new InvalidArgumentException('Unknown stock action.');
    }
    $quantity = round($quantity, 2);
    if ($quantity < 0 || ($type !== 'adjustment' && $quantity <= 0)) {
        throw new InvalidArgumentException('Enter a valid quantity.');
    }
    $note = clean_line($note, 255);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT stock_qty FROM ingredients WHERE id = ? FOR UPDATE');
        $stmt->execute([$ingredientId]);
        $current = $stmt->fetchColumn();
        if ($current === false) {
            throw new InvalidArgumentException('Ingredient not found.');
        }
        $current = round((float) $current, 2);
        if ($type === 'in') {
            $delta = $quantity;
            $after = round($current + $quantity, 2);
        } elseif ($type === 'out') {
            if ($quantity - $current > 0.0001) {
                throw new InvalidArgumentException('Cannot remove more than the available stock.');
            }
            $delta = -$quantity;
            $after = round($current - $quantity, 2);
        } else {
            $after = $quantity;
            $delta = round($after - $current, 2);
        }
        $pdo->prepare('UPDATE ingredients SET stock_qty = ? WHERE id = ?')->execute([$after, $ingredientId]);
        $pdo->prepare('INSERT INTO inventory_transactions (ingredient_id, user_id, type, quantity, stock_after, note) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$ingredientId, $userId, $type, $delta, $after, $note !== '' ? $note : null]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function safe_internal_redirect(string $path, string $fallback): string
{
    $path = ltrim($path, '/');
    if (preg_match('#^(index\.php|kitchen/index\.php|orders/(index|view)\.php)(\?[A-Za-z0-9_=&%.\-]*)?$#', $path)) {
        return $path;
    }
    return $fallback;
}

function slugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    return trim($value, '-') ?: 'item';
}
