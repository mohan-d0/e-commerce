<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: cart.php');
    exit;
}

require_csrf_token();
$cart = current_cart();
$customerName = trim(post_string('customer_name'));

if (!$cart || $customerName === '' || strlen($customerName) > 120) {
    $_SESSION['flash_message'] = 'Your cart or customer name is invalid. Please review the checkout form.';
    header('Location: cart.php');
    exit;
}

$transactionStarted = false;
try {
    $mysqli->begin_transaction();
    $transactionStarted = true;

    $ids = array_keys($cart);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $statement = $mysqli->prepare(
        "SELECT id, title, price FROM products WHERE id IN ($placeholders) FOR UPDATE"
    );
    bind_statement_params($statement, str_repeat('i', count($ids)), $ids);
    $statement->execute();
    $rows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);

    $products = [];
    $totalCents = 0;
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $products[$id] = $row;
        $totalCents += decimal_to_cents((string) $row['price']) * $cart[$id];
    }

    if (count($products) !== count($cart)) {
        $mysqli->rollback();
        $transactionStarted = false;
        $_SESSION['flash_message'] = 'A product in your cart is no longer available. Please review your cart.';
        header('Location: cart.php');
        exit;
    }

    $total = cents_to_decimal($totalCents);
    $paymentMode = 'Offline/UPI';
    $status = 'Pending';
    $orderStatement = $mysqli->prepare(
        'INSERT INTO orders (customer_name, total, payment_mode, status) VALUES (?, ?, ?, ?)'
    );
    $orderStatement->bind_param('ssss', $customerName, $total, $paymentMode, $status);
    $orderStatement->execute();
    $orderId = $mysqli->insert_id;

    $itemStatement = $mysqli->prepare(
        'INSERT INTO order_items (order_id, product_id, product_title, quantity, unit_price) VALUES (?, ?, ?, ?, ?)'
    );
    foreach ($products as $productId => $product) {
        $productTitle = (string) $product['title'];
        $quantity = $cart[$productId];
        $unitPrice = (string) $product['price'];
        $itemStatement->bind_param('iisis', $orderId, $productId, $productTitle, $quantity, $unitPrice);
        $itemStatement->execute();
    }

    $mysqli->commit();
    $transactionStarted = false;
    $_SESSION['cart'] = [];
    $_SESSION['flash_message'] = 'Order placed and saved. Payment is pending offline confirmation. Total: ₹' . format_cents($totalCents);
} catch (mysqli_sql_exception $exception) {
    if ($transactionStarted) {
        $mysqli->rollback();
    }
    error_log('E-commerce checkout failed: ' . $exception->getMessage());
    $_SESSION['flash_message'] = 'The order could not be saved. Your cart is unchanged; please try again.';
}

header('Location: cart.php');
exit;
