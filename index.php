<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/config/db.php';

$cart = current_cart();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();

    if (($_POST['action'] ?? '') !== 'add_to_cart') {
        http_response_code(400);
        exit('Invalid request.');
    }

    $productId = post_int('product_id');
    if ($productId === false || $productId < 1) {
        http_response_code(400);
        exit('Invalid product.');
    }

    $statement = $mysqli->prepare('SELECT id FROM products WHERE id = ?');
    $statement->bind_param('i', $productId);
    $statement->execute();
    if (!$statement->get_result()->fetch_assoc()) {
        http_response_code(404);
        exit('Product not found.');
    }

    $cart[$productId] = min(($cart[$productId] ?? 0) + 1, 99);
    $_SESSION['cart'] = $cart;
    header('Location: index.php');
    exit;
}

$query = $_GET['q'] ?? '';
$query = is_string($query) ? substr(trim($query), 0, 100) : '';
$categories = ['Electronics', 'Footwear', 'Apparel'];
$category = $_GET['category'] ?? '';
$category = is_string($category) && in_array($category, $categories, true) ? $category : '';

$conditions = [];
$parameters = [];
$types = '';
if ($query !== '') {
    $conditions[] = '(title LIKE ? OR brand LIKE ? OR description LIKE ?)';
    $like = '%' . $query . '%';
    $parameters = [$like, $like, $like];
    $types .= 'sss';
}
if ($category !== '') {
    $conditions[] = 'category = ?';
    $parameters[] = $category;
    $types .= 's';
}

$sql = 'SELECT id, title, brand, category, price, description, image FROM products';
if ($conditions) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$sql .= ' ORDER BY id DESC';

$statement = $mysqli->prepare($sql);
if ($parameters) {
    bind_statement_params($statement, $types, $parameters);
}
$statement->execute();
$products = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
$cartCount = array_sum($cart);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Storefront | PHP &amp; MySQL</title>
  <style>
    body { font-family: system-ui, sans-serif; margin: 0; background: #f8fafc; color: #0f172a; }
    header { display: flex; justify-content: space-between; align-items: center; padding: 1rem 6%; background: #0f172a; color: #fff; }
    header a { color: #38bdf8; text-decoration: none; margin-left: 1rem; }
    main { max-width: 1080px; margin: 2rem auto; padding: 0 1rem; }
    .toolbar { display: flex; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
    input, select, button { padding: 0.6rem 0.9rem; border-radius: 6px; border: 1px solid #cbd5e1; }
    button { background: #2563eb; color: #fff; border: none; font-weight: 600; cursor: pointer; }
    .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1.25rem; }
    .card { background: #fff; padding: 1.25rem; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.06); }
    .card img { display: block; width: 100%; max-height: 220px; object-fit: cover; border-radius: 8px; margin-bottom: 1rem; }
    .price { font-size: 1.15rem; font-weight: 700; margin: 0.5rem 0; }
  </style>
</head>
<body>
  <header>
    <strong>ShopCatalog</strong>
    <nav>
      <a href="index.php">Products</a>
      <a href="cart.php">Cart (<?= (int) $cartCount ?>)</a>
      <a href="admin/add_product.php">Admin</a>
    </nav>
  </header>
  <main>
    <form class="toolbar" method="GET" action="index.php">
      <input type="search" name="q" maxlength="100" value="<?= e($query) ?>" placeholder="Search products or brands..." aria-label="Search products" />
      <select name="category" aria-label="Category">
        <option value="">All Categories</option>
        <?php foreach ($categories as $option): ?>
          <option value="<?= e($option) ?>" <?= $category === $option ? 'selected' : '' ?>><?= e($option) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit">Filter</button>
    </form>

    <?php if (!$products): ?>
      <p>No products found.</p>
    <?php else: ?>
      <div class="grid">
        <?php foreach ($products as $product): ?>
          <article class="card">
            <?php
            $imagePath = (string) ($product['image'] ?? '');
            if (
                !preg_match('#^assets/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\.(?:png|jpe?g|webp|gif)$#iD', $imagePath)
                || !is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imagePath))
            ) {
                $imagePath = '';
            }
            ?>
            <?php if ($imagePath !== ''): ?>
              <img src="<?= e($imagePath) ?>" alt="<?= e($product['title']) ?>" loading="lazy" />
            <?php endif; ?>
            <small><?= e($product['brand']) ?> · <?= e($product['category']) ?></small>
            <h2><?= e($product['title']) ?></h2>
            <p><?= e($product['description'] ?? '') ?></p>
            <div class="price">₹<?= e(format_cents(decimal_to_cents((string) $product['price']))) ?></div>
            <form method="POST" action="index.php">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
              <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>" />
              <button type="submit" name="action" value="add_to_cart">Add to Cart</button>
            </form>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>
