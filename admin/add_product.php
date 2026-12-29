<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/db.php';

$errorMessage = '';
$isAdmin = is_admin($mysqli);
$categories = ['Electronics', 'Footwear', 'Apparel'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    $action = $_POST['action'] ?? '';

    if ($action === 'login' && !$isAdmin) {
        $email = trim(post_string('email'));
        $password = post_string('password');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150 || $password === '' || strlen($password) > 1024) {
            $errorMessage = 'Enter a valid email and password.';
        } else {
            $statement = $mysqli->prepare(
                'SELECT id, name, password_hash, role FROM users WHERE email = ? LIMIT 1'
            );
            $statement->bind_param('s', $email);
            $statement->execute();
            $user = $statement->get_result()->fetch_assoc();

            if ($user && $user['role'] === 'admin' && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['user_name'] = (string) $user['name'];
                $_SESSION['user_role'] = 'admin';
                unset($_SESSION['csrf_token']);
                header('Location: add_product.php');
                exit;
            }

            $errorMessage = 'Invalid administrator credentials.';
        }
    } elseif ($action === 'logout') {
        require_admin($mysqli);
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_role'], $_SESSION['csrf_token']);
        session_regenerate_id(true);
        header('Location: add_product.php');
        exit;
    } elseif (in_array($action, ['add_product', 'edit_product'], true)) {
        require_admin($mysqli);
        $productId = $action === 'edit_product' ? post_int('product_id') : null;
        $title = trim(post_string('title'));
        $brand = trim(post_string('brand'));
        $category = post_string('category');
        $priceInput = trim(post_string('price'));
        $description = trim(post_string('description'));

        if ($action === 'edit_product' && ($productId === false || $productId < 1)) {
            $errorMessage = 'Choose a valid product to edit.';
        } elseif ($title === '' || strlen($title) > 150 || $brand === '' || strlen($brand) > 80) {
            $errorMessage = 'Enter a title (up to 150 characters) and brand (up to 80 characters).';
        } elseif (!in_array($category, $categories, true)) {
            $errorMessage = 'Choose a valid category.';
        } elseif (strlen($description) > 2000) {
            $errorMessage = 'Description must be 2,000 characters or fewer.';
        } elseif (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $priceInput) || decimal_to_cents($priceInput) < 1) {
            $errorMessage = 'Enter a price greater than zero with up to two decimal places.';
        } else {
            $price = cents_to_decimal(decimal_to_cents($priceInput));
            try {
                if ($action === 'add_product') {
                    $statement = $mysqli->prepare(
                        'INSERT INTO products (title, brand, category, price, description) VALUES (?, ?, ?, ?, ?)'
                    );
                    $statement->bind_param('sssss', $title, $brand, $category, $price, $description);
                    $statement->execute();
                    $_SESSION['admin_flash_message'] = 'Product added successfully.';
                } else {
                    $existingStatement = $mysqli->prepare('SELECT id FROM products WHERE id = ?');
                    $existingStatement->bind_param('i', $productId);
                    $existingStatement->execute();
                    if (!$existingStatement->get_result()->fetch_assoc()) {
                        $errorMessage = 'That product no longer exists.';
                    } else {
                        $statement = $mysqli->prepare(
                            'UPDATE products SET title = ?, brand = ?, category = ?, price = ?, description = ? WHERE id = ?'
                        );
                        $statement->bind_param('sssssi', $title, $brand, $category, $price, $description, $productId);
                        $statement->execute();
                        $_SESSION['admin_flash_message'] = 'Product updated successfully.';
                    }
                }
                if ($errorMessage === '') {
                    header('Location: add_product.php?section=products');
                    exit;
                }
            } catch (mysqli_sql_exception $exception) {
                if ((int) $exception->getCode() === 1062) {
                    $errorMessage = 'A product with this brand and title already exists.';
                } else {
                    error_log('E-commerce product save failed: ' . $exception->getMessage());
                    http_response_code(500);
                    $errorMessage = 'The product could not be saved. Please try again.';
                }
            }
        }
    } elseif ($action === 'delete_product') {
        require_admin($mysqli);
        $productId = post_int('product_id');
        if ($productId === false || $productId < 1) {
            $errorMessage = 'Choose a valid product to delete.';
        } else {
            $statement = $mysqli->prepare('DELETE FROM products WHERE id = ?');
            $statement->bind_param('i', $productId);
            $statement->execute();
            if ($statement->affected_rows < 1) {
                $errorMessage = 'That product no longer exists.';
            } else {
                $_SESSION['admin_flash_message'] = 'Product deleted.';
                header('Location: add_product.php?section=products');
                exit;
            }
        }
    } else {
        http_response_code(400);
        exit('Invalid request.');
    }
}

$isAdmin = is_admin($mysqli);
$successMessage = $_SESSION['admin_flash_message'] ?? '';
unset($_SESSION['admin_flash_message']);
$section = $_GET['section'] ?? 'dashboard';
$sections = ['dashboard', 'products', 'orders', 'users'];
$section = is_string($section) && in_array($section, $sections, true) ? $section : 'dashboard';
$products = [];
$orders = [];
$users = [];
$stats = ['products' => 0, 'orders' => 0, 'users' => 0, 'sales' => '0.00'];
$editingProduct = null;

if ($isAdmin) {
    $statsRow = $mysqli->query(
        "SELECT
            (SELECT COUNT(*) FROM products) AS products,
            (SELECT COUNT(*) FROM orders) AS orders,
            (SELECT COUNT(*) FROM users) AS users,
            (SELECT COALESCE(SUM(total), 0) FROM orders WHERE status = 'Paid') AS sales"
    )->fetch_assoc();
    $stats = [
        'products' => (int) $statsRow['products'],
        'orders' => (int) $statsRow['orders'],
        'users' => (int) $statsRow['users'],
        'sales' => format_cents(decimal_to_cents((string) $statsRow['sales'])),
    ];

    if ($section === 'dashboard' || $section === 'products') {
        $products = $mysqli->query(
            'SELECT id, title, brand, category, price, image FROM products ORDER BY id DESC'
        )->fetch_all(MYSQLI_ASSOC);
    }
    if ($section === 'dashboard' || $section === 'orders') {
        $orders = $mysqli->query(
            'SELECT id, customer_name, total, status, created_at FROM orders ORDER BY id DESC LIMIT 10'
        )->fetch_all(MYSQLI_ASSOC);
    }
    if ($section === 'users') {
        $users = $mysqli->query(
            'SELECT id, name, email, role, created_at FROM users ORDER BY id DESC'
        )->fetch_all(MYSQLI_ASSOC);
    }

    $editId = $_GET['edit'] ?? null;
    if ($section === 'products' && is_string($editId) && ctype_digit($editId) && (int) $editId > 0) {
        $statement = $mysqli->prepare('SELECT id, title, brand, category, price, description FROM products WHERE id = ?');
        $editProductId = (int) $editId;
        $statement->bind_param('i', $editProductId);
        $statement->execute();
        $editingProduct = $statement->get_result()->fetch_assoc() ?: null;
    }
}

$imageForProduct = static function (array $product): string {
    $imagePath = (string) ($product['image'] ?? '');
    if (
        preg_match('#^assets/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\.(?:png|jpe?g|webp|gif)$#iD', $imagePath)
        && is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imagePath))
    ) {
        return '../' . $imagePath;
    }

    return match ($product['category'] ?? '') {
        'Footwear' => '../assets/sneakers.svg',
        'Apparel' => '../assets/hoodie.svg',
        default => '../assets/headphones.svg',
    };
};

if (!$isAdmin):
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="theme-color" content="#14213d" />
  <link rel="stylesheet" href="../assets/store.css" />
  <title>Admin Sign In | ShopCatalog</title>
</head>
<body>
  <main class="login-wrap">
    <section class="login-card">
      <a class="brand" href="../index.php"><span class="brand-mark" aria-hidden="true">S</span><span>shopcatalog</span></a>
      <h1>Welcome back</h1>
      <p>Sign in with an existing administrator account.</p>
      <?php if ($errorMessage !== ''): ?><p class="flash-message" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
      <form method="POST" action="add_product.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
        <div class="field"><label for="email">Email address</label><input id="email" type="email" name="email" maxlength="150" autocomplete="username" required /></div>
        <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required /></div>
        <button class="primary-button wide-button" type="submit" name="action" value="login">Sign In</button>
      </form>
      <p style="margin:22px 0 0;text-align:center"><a class="text-link" href="../index.php">← Back to Store</a></p>
    </section>
  </main>
</body>
</html>
<?php
exit;
endif;

$sectionTitles = ['dashboard' => 'Dashboard', 'products' => 'Products', 'orders' => 'Orders', 'users' => 'Users'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="theme-color" content="#14213d" />
  <link rel="stylesheet" href="../assets/store.css" />
  <title><?= e($sectionTitles[$section]) ?> | ShopCatalog Admin</title>
</head>
<body>
  <div class="admin-shell">
    <aside class="admin-sidebar">
      <a class="brand" href="add_product.php"><span class="brand-mark" aria-hidden="true">S</span><span>shopcatalog</span></a>
      <span class="sidebar-label">Workspace</span>
      <nav class="sidebar-links" aria-label="Admin sections">
        <?php foreach ($sectionTitles as $key => $label): ?>
          <a class="<?= $section === $key ? 'active' : '' ?>" href="add_product.php?section=<?= e($key) ?>" <?= $section === $key ? 'aria-current="page"' : '' ?>>
            <span aria-hidden="true"><?= ['dashboard' => '▦', 'products' => '◈', 'orders' => '▤', 'users' => '♙'][$key] ?></span><?= e($label) ?>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="admin-sidebar-bottom"><a href="../index.php">← View Storefront</a></div>
    </aside>
    <div class="admin-main">
      <header class="admin-topbar">
        <span class="crumb">Store management / <?= e($sectionTitles[$section]) ?></span>
        <form method="POST" action="add_product.php">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
          <button class="secondary-button" type="submit" name="action" value="logout">Sign Out</button>
        </form>
      </header>
      <main class="admin-content">
        <div class="admin-title-row">
          <div><h1><?= e($sectionTitles[$section]) ?></h1><p>Manage your store and keep an eye on activity.</p></div>
          <?php if ($section === 'products' && !$editingProduct): ?>
            <a class="primary-button" href="add_product.php?section=products&amp;add=1#product-form">＋ Add New Product</a>
          <?php endif; ?>
        </div>
        <?php if ($errorMessage !== ''): ?><p class="flash-message" role="alert" style="border-color:#fecaca;color:#b42332;background:#fff1f2"><?= e($errorMessage) ?></p><?php endif; ?>
        <?php if (is_string($successMessage) && $successMessage !== ''): ?><p class="flash-message" role="status"><?= e($successMessage) ?></p><?php endif; ?>

        <?php if ($section === 'dashboard'): ?>
          <section class="stats-grid" aria-label="Store statistics">
            <?php foreach ([
                ['label' => 'Total products', 'value' => number_format($stats['products']), 'icon' => '◈'],
                ['label' => 'Total orders', 'value' => number_format($stats['orders']), 'icon' => '▤'],
                ['label' => 'Registered users', 'value' => number_format($stats['users']), 'icon' => '♙'],
                ['label' => 'Paid sales', 'value' => '₹' . $stats['sales'], 'icon' => '₹'],
            ] as $stat): ?>
              <article class="stat-card"><span class="stat-icon" aria-hidden="true"><?= e($stat['icon']) ?></span><span class="stat-label"><?= e($stat['label']) ?></span><strong class="stat-value"><?= e($stat['value']) ?></strong></article>
            <?php endforeach; ?>
          </section>
          <section class="panel">
            <div class="panel-header"><h2>Recent orders</h2><a class="text-link" href="add_product.php?section=orders">View All Orders</a></div>
            <?php if (!$orders): ?><div class="admin-empty">No orders have been placed yet.</div><?php else: ?>
              <div class="table-wrap"><table class="data-table">
                <thead><tr><th>Order</th><th>Customer</th><th>Date</th><th>Total</th><th>Status</th></tr></thead>
                <tbody><?php foreach ($orders as $order): ?><tr>
                  <td>#<?= (int) $order['id'] ?></td><td><?= e($order['customer_name']) ?></td>
                  <td><?= e(date('M j, Y', strtotime((string) $order['created_at']))) ?></td>
                  <td>₹<?= e(format_cents(decimal_to_cents((string) $order['total']))) ?></td>
                  <td><span class="status-pill <?= $order['status'] === 'Paid' ? 'paid' : '' ?>"><?= e($order['status']) ?></span></td>
                </tr><?php endforeach; ?></tbody>
              </table></div>
            <?php endif; ?>
          </section>
          <section class="panel">
            <div class="panel-header"><h2>Products</h2><a class="text-link" href="add_product.php?section=products">Manage Products</a></div>
            <?php if (!$products): ?><div class="admin-empty">No products are available.</div><?php else: ?>
              <div class="table-wrap"><table class="data-table"><thead><tr><th>Product</th><th>Category</th><th>Price</th><th></th></tr></thead><tbody>
                <?php foreach (array_slice($products, 0, 5) as $product): ?><tr>
                  <td><div class="product-cell"><img src="<?= e($imageForProduct($product)) ?>" alt="" /><span><?= e($product['title']) ?><br /><small><?= e($product['brand']) ?></small></span></div></td>
                  <td><?= e($product['category']) ?></td><td>₹<?= e(format_cents(decimal_to_cents((string) $product['price']))) ?></td>
                  <td><a class="text-link" href="add_product.php?section=products&amp;edit=<?= (int) $product['id'] ?>">Edit Product</a></td>
                </tr><?php endforeach; ?>
              </tbody></table></div>
            <?php endif; ?>
          </section>
        <?php elseif ($section === 'products'): ?>
          <?php if ($editingProduct || ($errorMessage !== '' && ($_POST['action'] ?? '') === 'edit_product')): ?>
            <section class="panel" id="product-form">
              <div class="panel-header"><h2><?= $editingProduct ? 'Edit Product' : 'Edit Product Details' ?></h2><a class="text-link" href="add_product.php?section=products">Cancel</a></div>
              <div class="panel-body"><form method="POST" action="add_product.php?section=products">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
                <input type="hidden" name="product_id" value="<?= (int) ($editingProduct['id'] ?? (post_int('product_id') ?: 0)) ?>" />
                <div class="form-grid">
                  <div class="field"><label for="title">Product name</label><input id="title" name="title" maxlength="150" value="<?= e($editingProduct['title'] ?? post_string('title')) ?>" required /></div>
                  <div class="field"><label for="brand">Brand</label><input id="brand" name="brand" maxlength="80" value="<?= e($editingProduct['brand'] ?? post_string('brand')) ?>" required /></div>
                  <div class="field"><label for="category">Category</label><select id="category" name="category" required><option value="">Choose category</option><?php foreach ($categories as $option): ?><option value="<?= e($option) ?>" <?= ($editingProduct['category'] ?? post_string('category')) === $option ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?></select></div>
                  <div class="field"><label for="price">Price (₹)</label><input id="price" type="number" name="price" min="0.01" step="0.01" value="<?= e($editingProduct['price'] ?? post_string('price')) ?>" required /></div>
                  <div class="field full"><label for="description">Description</label><textarea id="description" name="description" maxlength="2000"><?= e($editingProduct['description'] ?? post_string('description')) ?></textarea></div>
                </div>
                <div class="form-actions"><button class="primary-button" type="submit" name="action" value="edit_product">Save Changes</button><a class="secondary-button" href="add_product.php?section=products">Cancel</a></div>
              </form></div>
            </section>
          <?php elseif (isset($_GET['add']) || ($errorMessage !== '' && ($_POST['action'] ?? '') === 'add_product')): ?>
            <section class="panel" id="product-form">
              <div class="panel-header"><h2>Add New Product</h2><a class="text-link" href="add_product.php?section=products">Cancel</a></div>
              <div class="panel-body"><form method="POST" action="add_product.php?section=products">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
                <div class="form-grid">
                  <div class="field"><label for="title">Product name</label><input id="title" name="title" maxlength="150" value="<?= e(post_string('title')) ?>" required /></div>
                  <div class="field"><label for="brand">Brand</label><input id="brand" name="brand" maxlength="80" value="<?= e(post_string('brand')) ?>" required /></div>
                  <div class="field"><label for="category">Category</label><select id="category" name="category" required><option value="">Choose category</option><?php foreach ($categories as $option): ?><option value="<?= e($option) ?>" <?= post_string('category') === $option ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?></select></div>
                  <div class="field"><label for="price">Price (₹)</label><input id="price" type="number" name="price" min="0.01" step="0.01" value="<?= e(post_string('price')) ?>" required /></div>
                  <div class="field full"><label for="description">Description</label><textarea id="description" name="description" maxlength="2000"><?= e(post_string('description')) ?></textarea></div>
                </div>
                <div class="form-actions"><button class="primary-button" type="submit" name="action" value="add_product">Add Product</button><a class="secondary-button" href="add_product.php?section=products">Cancel</a></div>
              </form></div>
            </section>
          <?php endif; ?>
          <section class="panel">
            <div class="panel-header"><h2>Product catalog <span class="stat-label">(<?= count($products) ?>)</span></h2></div>
            <?php if (!$products): ?><div class="admin-empty">No products yet. Add your first product to populate the store.</div><?php else: ?>
              <div class="table-wrap"><table class="data-table">
                <thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Actions</th></tr></thead>
                <tbody><?php foreach ($products as $product): ?><tr>
                  <td><div class="product-cell"><img src="<?= e($imageForProduct($product)) ?>" alt="" /><span><?= e($product['title']) ?><br /><small><?= e($product['brand']) ?></small></span></div></td>
                  <td><?= e($product['category']) ?></td><td>₹<?= e(format_cents(decimal_to_cents((string) $product['price']))) ?></td>
                  <td><div class="table-actions">
                    <a class="primary-button" href="add_product.php?section=products&amp;edit=<?= (int) $product['id'] ?>">Edit Product</a>
                    <form method="POST" action="add_product.php?section=products" onsubmit="return confirm('Delete this product? Existing order snapshots will be retained.');">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" /><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>" />
                      <button class="danger-button" type="submit" name="action" value="delete_product">Delete Product</button>
                    </form>
                  </div></td>
                </tr><?php endforeach; ?></tbody>
              </table></div>
            <?php endif; ?>
          </section>
        <?php elseif ($section === 'orders'): ?>
          <section class="panel">
            <div class="panel-header"><h2>Recent orders</h2><span class="stat-label">Latest 10 orders</span></div>
            <?php if (!$orders): ?><div class="admin-empty">No orders have been placed yet.</div><?php else: ?>
              <div class="table-wrap"><table class="data-table"><thead><tr><th>Order</th><th>Customer</th><th>Date</th><th>Total</th><th>Status</th></tr></thead><tbody>
                <?php foreach ($orders as $order): ?><tr><td>#<?= (int) $order['id'] ?></td><td><?= e($order['customer_name']) ?></td><td><?= e(date('M j, Y g:i a', strtotime((string) $order['created_at']))) ?></td><td>₹<?= e(format_cents(decimal_to_cents((string) $order['total']))) ?></td><td><span class="status-pill <?= $order['status'] === 'Paid' ? 'paid' : '' ?>"><?= e($order['status']) ?></span></td></tr><?php endforeach; ?>
              </tbody></table></div>
            <?php endif; ?>
          </section>
        <?php else: ?>
          <section class="panel">
            <div class="panel-header"><h2>Registered users</h2><span class="stat-label"><?= count($users) ?> users</span></div>
            <?php if (!$users): ?><div class="admin-empty">No users are registered.</div><?php else: ?>
              <div class="table-wrap"><table class="data-table"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Joined</th></tr></thead><tbody>
                <?php foreach ($users as $user): ?><tr><td><?= e($user['name']) ?></td><td><?= e($user['email']) ?></td><td><span class="status-pill <?= $user['role'] === 'admin' ? 'paid' : '' ?>"><?= e(ucfirst((string) $user['role'])) ?></span></td><td><?= e(date('M j, Y', strtotime((string) $user['created_at']))) ?></td></tr><?php endforeach; ?>
              </tbody></table></div>
            <?php endif; ?>
          </section>
        <?php endif; ?>
      </main>
    </div>
  </div>
</body>
</html>
