<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/config/db.php';

$cart = current_cart();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();

    $action = $_POST['action'] ?? '';
    $productId = post_int('product_id');
    if ($productId === false || $productId < 1 || !isset($cart[$productId])) {
        http_response_code(400);
        exit('Invalid cart item.');
    }

    if ($action === 'increase') {
        $cart[$productId] = min($cart[$productId] + 1, 99);
    } elseif ($action === 'decrease') {
        $quantity = max(0, $cart[$productId] - 1);
        if ($quantity === 0) {
            unset($cart[$productId]);
        } else {
            $cart[$productId] = $quantity;
        }
    } elseif ($action === 'update') {
        $quantity = post_int('quantity');
        if ($quantity === false || $quantity < 0 || $quantity > 99) {
            http_response_code(400);
            exit('Quantity must be between 0 and 99.');
        }

        if ($quantity === 0) {
            unset($cart[$productId]);
        } else {
            $cart[$productId] = $quantity;
        }
    } elseif ($action === 'remove') {
        unset($cart[$productId]);
    } else {
        http_response_code(400);
        exit('Invalid cart action.');
    }

    $_SESSION['cart'] = $cart;
    header('Location: cart.php');
    exit;
}

$items = [];
$totalCents = 0;
if ($cart) {
    $ids = array_keys($cart);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $statement = $mysqli->prepare(
        "SELECT id, title, price, category, image FROM products WHERE id IN ($placeholders)"
    );
    bind_statement_params($statement, str_repeat('i', count($ids)), $ids);
    $statement->execute();
    $rows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);

    $found = [];
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $quantity = $cart[$id];
        $unitCents = decimal_to_cents((string) $row['price']);
        $row['quantity'] = $quantity;
        $row['unit_cents'] = $unitCents;
        $row['subtotal_cents'] = $unitCents * $quantity;
        $totalCents += $row['subtotal_cents'];
        $found[$id] = true;
        $items[] = $row;
    }

    foreach (array_keys($cart) as $id) {
        if (!isset($found[$id])) {
            unset($cart[$id]);
        }
    }
    $_SESSION['cart'] = $cart;
}

$flashMessage = $_SESSION['flash_message'] ?? '';
unset($_SESSION['flash_message']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="theme-color" content="#14213d" />
  <link rel="stylesheet" href="assets/store.css" />
  <title>Your Cart | ShopCatalog</title>
</head>
<body>
  <header class="store-nav">
    <a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">S</span><span>shopcatalog</span></a>
    <nav aria-label="Main navigation">
      <a href="index.php#products">Products</a>
      <a href="cart.php" aria-current="page">View Cart <span class="nav-badge"><?= (int) array_sum($cart) ?></span></a>
      <a href="admin/add_product.php">Admin</a>
    </nav>
  </header>
  <main class="store-wrap">
    <div class="page-heading">
      <div><h1>Your shopping cart</h1><p>Review your items and get ready for checkout.</p></div>
      <a class="text-link" href="index.php#products">← Continue Shopping</a>
    </div>
    <?php if (is_string($flashMessage) && $flashMessage !== ''): ?>
      <p class="flash-message" role="status"><?= e($flashMessage) ?></p>
    <?php endif; ?>
    <?php if (!$items): ?>
      <section class="empty-cart">
        <div class="empty-cart-icon" aria-hidden="true">
          <svg width="30" height="30" viewBox="0 0 24 24" fill="none"><path d="M3 4h2l2.2 11.1a2 2 0 0 0 2 1.6h8.4a2 2 0 0 0 1.9-1.4L21 8H6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="20" r="1.2" fill="currentColor"/><circle cx="18" cy="20" r="1.2" fill="currentColor"/></svg>
        </div>
        <h2>Your cart is waiting for something good</h2>
        <p>Explore the collection and add your everyday favorites.</p>
        <a class="primary-button" href="index.php#products">Continue Shopping</a>
      </section>
    <?php else: ?>
      <div class="cart-layout">
        <section class="cart-items" aria-label="Items in your cart">
          <?php foreach ($items as $item): ?>
            <?php
            $imagePath = (string) ($item['image'] ?? '');
            if (
                !preg_match('#^assets/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\.(?:png|jpe?g|webp|gif)$#iD', $imagePath)
                || !is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imagePath))
            ) {
                $imagePath = match ($item['category']) {
                    'Footwear' => 'assets/sneakers.svg',
                    'Apparel' => 'assets/hoodie.svg',
                    default => 'assets/headphones.svg',
                };
            }
            ?>
            <article class="cart-item">
              <img src="<?= e($imagePath) ?>" alt="" />
              <div>
                <h2><?= e($item['title']) ?></h2>
                <p class="unit-price">₹<?= e(format_cents($item['unit_cents'])) ?> each</p>
                <div class="cart-item-controls">
                  <form class="quantity-control" method="POST" action="cart.php" aria-label="Update quantity for <?= e($item['title']) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
                    <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>" />
                    <button type="submit" name="action" value="decrease" aria-label="Decrease quantity">−</button>
                    <span class="quantity-value"><?= (int) $item['quantity'] ?></span>
                    <button type="submit" name="action" value="increase" aria-label="Increase quantity">+</button>
                  </form>
                  <form method="POST" action="cart.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
                    <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>" />
                    <button class="remove-button" type="submit" name="action" value="remove">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                      Remove Item
                    </button>
                  </form>
                </div>
              </div>
              <strong class="line-total">₹<?= e(format_cents($item['subtotal_cents'])) ?></strong>
            </article>
          <?php endforeach; ?>
        </section>
        <aside class="order-summary">
          <h2>Order summary</h2>
          <div class="summary-row"><span>Subtotal (<?= (int) array_sum($cart) ?> items)</span><span>₹<?= e(format_cents($totalCents)) ?></span></div>
          <div class="summary-row summary-total"><span>Total</span><span>₹<?= e(format_cents($totalCents)) ?></span></div>
          <form class="checkout-form" method="POST" action="checkout.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
            <div class="field">
              <label for="customer-name">Name for this order</label>
              <input id="customer-name" type="text" name="customer_name" maxlength="120" autocomplete="name" required />
            </div>
            <button class="primary-button wide-button" type="submit">Place Offline Order <span aria-hidden="true">→</span></button>
          </form>
          <p style="margin:14px 0 0;color:var(--muted);font-size:.77rem;line-height:1.5">This demo records an offline order and does not process payments.</p>
        </aside>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>
