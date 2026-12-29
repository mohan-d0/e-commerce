<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function post_int(string $key): int|false
{
    $value = $_POST[$key] ?? null;
    return is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function require_csrf_token(): void
{
    $expected = $_SESSION['csrf_token'] ?? '';
    $provided = $_POST['csrf_token'] ?? null;

    if (!is_string($expected) || $expected === '' || !is_string($provided) || !hash_equals($expected, $provided)) {
        http_response_code(400);
        exit('Invalid or expired request token. Refresh the page and try again.');
    }
}

function current_cart(): array
{
    $storedCart = $_SESSION['cart'] ?? [];
    $cart = [];

    if (is_array($storedCart)) {
        foreach ($storedCart as $rawId => $rawQuantity) {
            if (!is_int($rawId) && !is_string($rawId)) {
                continue;
            }
            if (!is_int($rawQuantity) && !is_string($rawQuantity)) {
                continue;
            }

            $id = filter_var((string) $rawId, FILTER_VALIDATE_INT);
            $quantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);

            if ($id !== false && $id > 0 && $quantity !== false && $quantity > 0 && $quantity <= 99) {
                $cart[$id] = $quantity;
            }
        }
    }

    $_SESSION['cart'] = $cart;
    return $cart;
}

function bind_statement_params(mysqli_stmt $statement, string $types, array &$values): void
{
    if ($types === '' || strlen($types) !== count($values)) {
        throw new InvalidArgumentException('Prepared statement parameter types do not match the values.');
    }

    $arguments = [$types];
    foreach (array_keys($values) as $key) {
        $arguments[] = &$values[$key];
    }

    call_user_func_array([$statement, 'bind_param'], $arguments);
}

function decimal_to_cents(string $amount): int
{
    if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount)) {
        throw new UnexpectedValueException('The database returned an invalid product price.');
    }

    [$units, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
    return ((int) $units * 100) + (int) str_pad($fraction, 2, '0');
}

function cents_to_decimal(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

function format_cents(int $cents): string
{
    return number_format($cents / 100, 2, '.', ',');
}

function is_admin(mysqli $mysqli): bool
{
    if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id'])) {
        return false;
    }

    $userId = $_SESSION['user_id'];
    $statement = $mysqli->prepare('SELECT role FROM users WHERE id = ?');
    $statement->bind_param('i', $userId);
    $statement->execute();
    $user = $statement->get_result()->fetch_assoc();

    if (!$user || $user['role'] !== 'admin') {
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_role']);
        session_regenerate_id(true);
        return false;
    }

    $_SESSION['user_role'] = 'admin';
    return true;
}

function require_admin(mysqli $mysqli): void
{
    if (!is_admin($mysqli)) {
        http_response_code(403);
        exit('Admin access required. Please sign in with an administrator account.');
    }
}
