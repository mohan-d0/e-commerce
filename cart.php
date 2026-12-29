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

    if ($action === 'update') {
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
        "SELECT id, title, price FROM products WHERE id IN ($placeholders)"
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
  <title>Shopping Cart</title>
  <style>
    body { font-family: system-ui, sans-serif; max-width: 900px; margin: 2rem auto; padding: 0 1rem; color: #0f172a; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 1.5rem; }
    th, td { border-bottom: 1px solid #e2e8f0; padding: 0.75rem; text-align: left; }
    input, button { padding: 0.65rem 1rem; border-radius: 6px; }
    button { background: #2563eb; color: #fff; border: none; font-weight: 600; cursor: pointer; }
    .danger { background: #dc2626; }
    .flash { color: #166534; }
    .cart-actions { display: flex; gap: 0.5rem; flex-wrap: wrap; }
  </style>
</head>
<body>
  <p><a href="index.php">← Back to Store</a></p>
  <h1>Shopping Cart</h1>
  <?php if (is_string($flashMessage) && $flashMessage !== ''): ?>
    <p class="flash" role="status"><?= e($flashMessage) ?></p>
  <?php endif; ?>

  <?php if (!$items): ?>
    <p>Your cart is empty.</p>
  <?php else: ?>
    <table>
      <thead><tr><th>Product</th><th>Quantity</th><th>Subtotal</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($items as $item): ?>
          <tr>
            <td><?= e($item['title']) ?></td>
            <td><?= (int) $item['quantity'] ?></td>
            <td>₹<?= e(format_cents($item['subtotal_cents'])) ?></td>
            <td>
              <form class="cart-actions" method="POST" action="cart.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
                <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>" />
                <label>
                  Quantity
                  <input type="number" name="quantity" min="0" max="99" value="<?= (int) $item['quantity'] ?>" />
                </label>
                <button type="submit" name="action" value="update">Update</button>
                <button class="danger" type="submit" name="action" value="remove">Remove</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p><strong>Total: ₹<?= e(format_cents($totalCents)) ?></strong></p>
    <form method="POST" action="checkout.php">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
      <label for="customer-name">Name</label>
      <input id="customer-name" type="text" name="customer_name" maxlength="120" autocomplete="name" required />
      <button type="submit">Place Offline Order</button>
    </form>
  <?php endif; ?>
</body>
</html>
