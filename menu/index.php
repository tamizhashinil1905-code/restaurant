<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';
require_role(['admin', 'staff']);

$pageTitle = 'Menu';
$activeNav = 'menu';
$isAdmin = current_user()['role'] === 'admin';
$error = '';
$editId = (int) ($_GET['edit'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin) {
        http_response_code(403);
        exit('Only an administrator can change the menu.');
    }
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save_category') {
            $name = post_line('category_name', 80);
            if ($name === '') {
                throw new InvalidArgumentException('Enter a category name.');
            }
            $base = slugify($name);
            $slug = $base;
            $check = db()->prepare('SELECT COUNT(*) FROM categories WHERE slug = ?');
            for ($i = 2; $i < 50; $i++) {
                $check->execute([$slug]);
                if ((int) $check->fetchColumn() === 0) {
                    break;
                }
                $slug = $base . '-' . $i;
            }
            $sort = (int) db()->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM categories')->fetchColumn();
            db()->prepare('INSERT INTO categories (name, slug, sort_order) VALUES (?, ?, ?)')->execute([$name, $slug, $sort]);
            flash('success', 'Category added.');
        } elseif ($action === 'delete_category') {
            db()->prepare('DELETE FROM categories WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Category removed.');
        } elseif ($action === 'toggle') {
            db()->prepare('UPDATE menu_items SET is_available = IF(is_available = 1, 0, 1) WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Availability updated.');
        } elseif ($action === 'delete_item') {
            $stmt = db()->prepare('SELECT image_path FROM menu_items WHERE id = ?');
            $stmt->execute([(int) ($_POST['id'] ?? 0)]);
            delete_upload($stmt->fetchColumn() ?: null);
            db()->prepare('DELETE FROM menu_items WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Menu item removed.');
        } elseif ($action === 'save_item') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = post_line('name', 120);
            $description = post_block('description', 1000);
            $price = round((float) ($_POST['price'] ?? -1), 2);
            $categoryId = (int) ($_POST['category_id'] ?? 0);
            $foodType = ($_POST['food_type'] ?? '') === 'non-veg' ? 'non-veg' : 'veg';
            $available = isset($_POST['is_available']) ? 1 : 0;
            $category = db()->prepare('SELECT id FROM categories WHERE id = ?');
            $category->execute([$categoryId]);
            if ($name === '' || !$category->fetchColumn() || $price < 0 || $price > 999999) {
                throw new InvalidArgumentException('Enter a name, category, and valid price.');
            }
            $imagePath = null;
            $hasUpload = isset($_FILES['image']) && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($hasUpload) {
                $imagePath = upload_menu_image($_FILES['image']);
            }
            if ($id > 0) {
                $current = db()->prepare('SELECT image_path FROM menu_items WHERE id = ?');
                $current->execute([$id]);
                $old = $current->fetchColumn();
                if ($old === false) {
                    throw new InvalidArgumentException('Menu item not found.');
                }
                if ($imagePath !== null) {
                    delete_upload(is_string($old) ? $old : null);
                } else {
                    $imagePath = is_string($old) && $old !== '' ? $old : null;
                }
                if ($imagePath === null) {
                    throw new InvalidArgumentException('Add a dish photo. Use a JPG, PNG, WEBP, or GIF under 2 MB.');
                }
                db()->prepare('UPDATE menu_items SET category_id = ?, name = ?, description = ?, price = ?, food_type = ?, is_available = ?, image_path = ? WHERE id = ?')
                    ->execute([$categoryId, $name, $description !== '' ? $description : null, $price, $foodType, $available, $imagePath, $id]);
                flash('success', 'Menu item updated.');
            } else {
                if ($imagePath === null) {
                    throw new InvalidArgumentException('Add a dish photo. Use a JPG, PNG, WEBP, or GIF under 2 MB.');
                }
                db()->prepare('INSERT INTO menu_items (category_id, name, description, price, food_type, is_available, image_path) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$categoryId, $name, $description !== '' ? $description : null, $price, $foodType, $available, $imagePath]);
                flash('success', 'Menu item added.');
            }
        }
        redirect('menu/index.php');
    } catch (InvalidArgumentException | RuntimeException $exception) {
        $error = $exception->getMessage();
        $editId = (int) ($_POST['id'] ?? 0);
    } catch (PDOException $exception) {
        $error = $exception->getCode() === '23000' ? 'That record is in use and cannot be removed.' : 'The menu could not be saved.';
    }
}

$edit = null;
if ($editId) {
    $stmt = db()->prepare('SELECT * FROM menu_items WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch() ?: null;
}
$categories = db()->query('SELECT * FROM categories ORDER BY sort_order, name')->fetchAll();
$where = ' WHERE 1=1';
$params = [];
$q = clean_line((string) ($_GET['q'] ?? ''), 80);
$categoryFilter = (int) ($_GET['category'] ?? 0);
$typeFilter = (string) ($_GET['type'] ?? '');
$availability = (string) ($_GET['availability'] ?? '');
if ($q !== '') {
    $where .= ' AND (menu_items.name LIKE ? OR menu_items.description LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($categoryFilter > 0) {
    $where .= ' AND menu_items.category_id = ?';
    $params[] = $categoryFilter;
}
if (in_array($typeFilter, ['veg', 'non-veg'], true)) {
    $where .= ' AND menu_items.food_type = ?';
    $params[] = $typeFilter;
}
if ($availability === '1' || $availability === '0') {
    $where .= ' AND menu_items.is_available = ?';
    $params[] = (int) $availability;
}
$paged = fetch_paged(
    'SELECT menu_items.*, categories.name AS category_name FROM menu_items INNER JOIN categories ON categories.id = menu_items.category_id ' . $where . ' ORDER BY categories.sort_order, menu_items.name',
    'SELECT COUNT(*) FROM menu_items ' . $where,
    $params,
    12
);
require __DIR__ . '/../includes/header.php';
?>
<section class="<?= $isAdmin ? 'split' : 'panel' ?>">
  <div class="panel">
    <div class="panel-head"><h2>Dishes</h2><span class="muted"><?= (int) $paged['meta']['total'] ?> items</span></div>
    <form class="filters" method="get">
      <input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search dishes">
      <select class="form-select" name="category"><option value="0">All categories</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"<?= selected($categoryFilter, $category['id']) ?>><?= e($category['name']) ?></option><?php endforeach; ?></select>
      <select class="form-select" name="type"><option value="">Veg and non-veg</option><option value="veg"<?= selected($typeFilter, 'veg') ?>>Veg</option><option value="non-veg"<?= selected($typeFilter, 'non-veg') ?>>Non-veg</option></select>
      <select class="form-select" name="availability"><option value="">Any availability</option><option value="1"<?= selected($availability, '1') ?>>Available</option><option value="0"<?= selected($availability, '0') ?>>Unavailable</option></select>
      <button class="btn btn-dark" type="submit">Filter</button>
    </form>
    <div class="table-responsive">
      <table class="table">
        <thead><tr><th></th><th>Item</th><th>Price</th><th>Status</th><?php if ($isAdmin): ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php if (!$paged['rows']): ?><tr><td colspan="5" class="muted">No dishes match this filter.</td></tr><?php endif; ?>
        <?php foreach ($paged['rows'] as $item): ?>
          <tr>
            <td><?php if ($item['image_path']): ?><img class="thumb" src="<?= e(base_url($item['image_path'])) ?>" alt="<?= e($item['name']) ?>"><?php else: ?><span class="muted">Add a photo</span><?php endif; ?></td>
            <td><strong><?= e($item['name']) ?></strong><br><small class="muted"><?= e($item['category_name']) ?> · <?= status_badge($item['food_type']) ?></small></td>
            <td><?= e(money($item['price'])) ?></td>
            <td><?= status_badge((int) $item['is_available'] === 1 ? 'available' : 'inactive') ?></td>
            <?php if ($isAdmin): ?>
            <td class="inline-actions">
              <a href="<?= e(base_url('menu/index.php?edit=' . $item['id'])) ?>">Edit</a>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><button class="btn btn-sm btn-light" type="submit">Toggle</button></form>
              <form method="post" data-confirm="Delete this dish?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_item"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><button class="btn btn-sm btn-light" type="submit">Delete</button></form>
            </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php render_pagination($paged['meta']['page'], $paged['meta']['pages']); ?>
  </div>
  <?php if ($isAdmin): ?>
  <div>
    <div class="panel mb-3">
      <h2><?= $edit ? 'Edit dish' : 'Add dish' ?></h2>
      <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_item">
        <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
        <div class="mb-2"><label class="form-label">Name</label><input class="form-control" name="name" value="<?= e($edit['name'] ?? ($_POST['name'] ?? '')) ?>" required></div>
        <div class="mb-2"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="3"><?= e($edit['description'] ?? ($_POST['description'] ?? '')) ?></textarea></div>
        <div class="mb-2"><label class="form-label">Category</label>
          <select class="form-select" name="category_id" required><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"<?= selected($edit['category_id'] ?? ($_POST['category_id'] ?? 0), $category['id']) ?>><?= e($category['name']) ?></option><?php endforeach; ?></select>
        </div>
        <div class="mb-2"><label class="form-label">Price</label><input class="form-control" type="number" min="0" step="0.01" name="price" value="<?= e($edit['price'] ?? ($_POST['price'] ?? '')) ?>" required></div>
        <div class="mb-2"><label class="form-label">Classification</label>
          <select class="form-select" name="food_type"><option value="veg"<?= selected($edit['food_type'] ?? '', 'veg') ?>>Veg</option><option value="non-veg"<?= selected($edit['food_type'] ?? '', 'non-veg') ?>>Non-veg</option></select>
        </div>
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_available" id="available" <?= !isset($edit['is_available']) || (int) $edit['is_available'] === 1 ? 'checked' : '' ?>><label class="form-check-label" for="available">Available to order</label></div>
        <?php $needsPhoto = empty($edit['image_path']); ?>
        <div class="mb-3">
          <label class="form-label" for="dish-photo">Dish photo<?= $needsPhoto ? '' : ' (replace)' ?></label>
          <input class="form-control" id="dish-photo" type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" <?= $needsPhoto ? 'required' : '' ?>>
          <p class="muted small mb-0 mt-1">JPG, PNG, WEBP, or GIF. Maximum 2 MB.<?= $needsPhoto ? ' A photo is required.' : ' Leave this empty to keep the current photo.' ?></p>
          <img class="thumb mt-2" id="photo-preview" alt="" <?= !empty($edit['image_path']) ? 'src="' . e(base_url($edit['image_path'])) . '"' : 'hidden' ?>>
        </div>
        <button class="btn btn-primary" type="submit">Save dish</button>
      </form>
    </div>
    <div class="panel">
      <h2>Categories</h2>
      <ul><?php foreach ($categories as $category): ?><li class="d-flex justify-content-between align-items-center mb-1"><span><?= e($category['name']) ?></span><form method="post" data-confirm="Delete this category?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_category"><input type="hidden" name="id" value="<?= (int) $category['id'] ?>"><button class="btn btn-sm btn-light" type="submit">Delete</button></form></li><?php endforeach; ?></ul>
      <form method="post" class="d-flex gap-2">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_category">
        <input class="form-control" name="category_name" placeholder="New category" required>
        <button class="btn btn-dark" type="submit">Add</button>
      </form>
    </div>
  </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
