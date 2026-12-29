<?php
declare(strict_types=1);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$localEnv = [];
$envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
if (is_file($envFile)) {
    $envLines = file($envFile, FILE_IGNORE_NEW_LINES);
    if ($envLines === false) {
        throw new RuntimeException('Could not read the local .env configuration file.');
    }

    foreach ($envLines as $lineNumber => $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (!str_contains($line, '=')) {
            throw new RuntimeException('Invalid .env entry on line ' . ($lineNumber + 1) . '.');
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);

        if (!preg_match('/^[A-Z][A-Z0-9_]*$/D', $name)) {
            throw new RuntimeException('Invalid .env variable name on line ' . ($lineNumber + 1) . '.');
        }

        if (
            strlen($value) >= 2
            && (($value[0] === '"' && str_ends_with($value, '"'))
                || ($value[0] === "'" && str_ends_with($value, "'")))
        ) {
            $value = substr($value, 1, -1);
        }

        $localEnv[$name] = $value;
    }
}

$readConfig = static function (string $name, string $default) use ($localEnv): string {
    $processValue = getenv($name);
    if ($processValue !== false) {
        return $processValue;
    }

    return $localEnv[$name] ?? $default;
};

$host = $readConfig('DB_HOST', '127.0.0.1') ?: '127.0.0.1';
$database = $readConfig('DB_NAME', 'ecommerce_store') ?: 'ecommerce_store';
$username = $readConfig('DB_USER', 'root') ?: 'root';
$password = $readConfig('DB_PASS', '');

try {
    $mysqli = new mysqli($host, $username, $password, $database);
    $mysqli->set_charset('utf8mb4');
} catch (mysqli_sql_exception $exception) {
    error_log('E-commerce database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('The store database is unavailable. Check the local MySQL setup and credentials.');
}