<?php
declare(strict_types=1);

function envOrDefault(string $key, string $default): string
{
    $value = getenv($key);
    if ($value !== false && trim((string) $value) !== '') {
        return trim((string) $value);
    }

    $serverValue = $_SERVER[$key] ?? '';
    if (is_string($serverValue) && trim($serverValue) !== '') {
        return trim($serverValue);
    }

    $envValue = $_ENV[$key] ?? '';
    if (is_string($envValue) && trim($envValue) !== '') {
        return trim($envValue);
    }

    return $default;
}

$databaseUrl = envOrDefault('DATABASE_URL', '');
$host = envOrDefault('DB_HOST', '127.0.0.1');
$port = envOrDefault('DB_PORT', '3306');
$dbName = envOrDefault('DB_NAME', 'qr_platform');
$dbUser = envOrDefault('DB_USER', 'root');
$dbPass = envOrDefault('DB_PASS', '');
$charset = envOrDefault('DB_CHARSET', 'utf8mb4');

if ($databaseUrl !== '') {
    $parts = parse_url($databaseUrl);
    if (is_array($parts)) {
        $host = (string) ($parts['host'] ?? $host);
        $port = isset($parts['port']) ? (string) $parts['port'] : $port;
        $dbUser = isset($parts['user']) ? urldecode((string) $parts['user']) : $dbUser;
        $dbPass = isset($parts['pass']) ? urldecode((string) $parts['pass']) : $dbPass;

        $path = (string) ($parts['path'] ?? '');
        if ($path !== '') {
            $dbName = ltrim($path, '/');
        }
    }
}

$dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
} catch (PDOException $e) {
    http_response_code(500);
    exit('Database connection failed. Please check config/db.php');
}
