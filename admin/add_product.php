<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/db.php';

$errorMessage = '';
$isAdmin = is_admin($mysqli);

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
    } elseif ($action === 'add_product') {
        require_admin($mysqli);

        $title = trim(post_string('title'));
        $brand = trim(post_string('brand'));
        $category = post_string('category');
        $priceInput = trim(post_string('price'));
        $description = trim(post_string('description'));
        $categories = ['Electronics', 'Footwear', 'Apparel'];

        if ($title === '' || strlen($title) > 150 || $brand === '' || strlen($brand) > 80) {
            $errorMessage = 'Enter a title (up to 150 characters) and brand (up to 80 characters).';
        } elseif (!is_string($category) || !in_array($category, $categories, true)) {
            $errorMessage = 'Choose a valid category.';
        } elseif (strlen($description) > 2000) {
            $errorMessage = 'Description must be 2,000 characters or fewer.';
        } elseif (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $priceInput) || decimal_to_cents($priceInput) < 1) {
            $errorMessage = 'Enter a price greater than zero with up to two decimal places.';
        } else {
            $price = cents_to_decimal(decimal_to_cents($priceInput));
            try {
                $statement = $mysqli->prepare(
                    'INSERT INTO products (title, brand, category, price, description) VALUES (?, ?, ?, ?, ?)'
                );
                $statement->bind_param('sssss', $title, $brand, $category, $price, $description);
                $statement->execute();
                $_SESSION['admin_flash_message'] = 'Product added successfully.';
                header('Location: add_product.php');
                exit;
            } catch (mysqli_sql_exception $exception) {
                if ((int) $exception->getCode() === 1062) {
                    $errorMessage = 'A product with this brand and title already exists.';
                } else {
                    error_log('E-commerce product insert failed: ' . $exception->getMessage());
                    http_response_code(500);
                    $errorMessage = 'The product could not be saved. Please try again.';
                }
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
$products = [];

if ($isAdmin) {
    $products = $mysqli->query(
        'SELECT id, title, brand, category, price FROM products ORDER BY id DESC'
    )->fetch_all(MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Product Administration</title>
  <style>
    body { font-family: system-ui, sans-serif; max-width: 760px; margin: 2rem auto; padding: 0 1rem; color: #0f172a; }
    label { display: block; margin-top: 0.8rem; }
    input, select, textarea, button { width: 100%; box-sizing: border-box; padding: 0.65rem; margin-top: 0.25rem; }
    button { border: 0; border-radius: 6px; background: #2563eb; color: #fff; font-weight: 600; cursor: pointer; }
    .error { color: #b91c1c; }
    .success { color: #166534; }
    li { margin: 0.5rem 0; }
  </style>
</head>
<body>
  <p><a href="../index.php">← Back to Store</a></p>
  <h1>Product Administration</h1>
  <?php if ($errorMessage !== ''): ?><p class="error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
  <?php if (is_string($successMessage) && $successMessage !== ''): ?><p class="success" role="status"><?= e($successMessage) ?></p><?php endif; ?>

  <?php if (!$isAdmin): ?>
    <h2>Administrator sign in</h2>
    <form method="POST" action="add_product.php">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
      <label for="email">Email</label>
      <input id="email" type="email" name="email" maxlength="150" autocomplete="username" required />
      <label for="password">Password</label>
      <input id="password" type="password" name="password" autocomplete="current-password" required />
      <button type="submit" name="action" value="login">Sign In</button>
    </form>
  <?php else: ?>
    <p>Signed in as <?= e($_SESSION['user_name'] ?? 'Administrator') ?>.</p>
    <form method="POST" action="add_product.php">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
      <button type="submit" name="action" value="logout">Sign Out</button>
    </form>

    <h2>Add a Product</h2>
    <form method="POST" action="add_product.php">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
      <label for="title">Title</label>
      <input id="title" type="text" name="title" maxlength="150" required />
      <label for="brand">Brand</label>
      <input id="brand" type="text" name="brand" maxlength="80" required />
      <label for="category">Category</label>
      <select id="category" name="category" required>
        <option value="">Choose a category</option>
        <option value="Electronics">Electronics</option>
        <option value="Footwear">Footwear</option>
        <option value="Apparel">Apparel</option>
      </select>
      <label for="price">Price (₹)</label>
      <input id="price" type="number" name="price" min="0.01" step="0.01" required />
      <label for="description">Description</label>
      <textarea id="description" name="description" rows="4" maxlength="2000"></textarea>
      <button type="submit" name="action" value="add_product">Add Product</button>
    </form>

    <h2>Products</h2>
    <?php if (!$products): ?>
      <p>No products are available.</p>
    <?php else: ?>
      <ul>
        <?php foreach ($products as $product): ?>
          <li><?= e($product['title']) ?> — <?= e($product['brand']) ?> (<?= e($product['category']) ?>), ₹<?= e(format_cents(decimal_to_cents((string) $product['price']))) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  <?php endif; ?>
</body>
</html>
