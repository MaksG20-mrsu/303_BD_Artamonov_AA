<?php
declare(strict_types=1);

date_default_timezone_set('UTC'); // Arithmetic on local civil times stored by SQLite.
session_start();

function openDatabase(): PDO
{
    $path = __DIR__ . '/data/sto.db';
    if (!is_file($path)) {
        throw new RuntimeException('База данных data/sto.db не найдена.');
    }

    $db = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec('PRAGMA busy_timeout = 5000');

    return $db;
}

function stationNow(PDO $db): DateTimeImmutable
{
    return new DateTimeImmutable($db->query("SELECT datetime('now', 'localtime')")->fetchColumn());
}

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function input(array $source, string $key): string
{
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : '';
}

function positiveId(string $value): ?int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function findById(array $rows, ?int $id): ?array
{
    foreach ($rows as $row) {
        if ((int) $row['id'] === $id) {
            return $row;
        }
    }
    return null;
}

function validDate(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function parseDateTime(string $value): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    return $date !== false && $date->format('Y-m-d\TH:i') === $value ? $date : null;
}

function textValue(string $value, string $label, int $limit = 100, bool $required = true): string
{
    if (($required && $value === '') || preg_match('//u', $value) !== 1
        || preg_match('/[\x00-\x1F\x7F]/u', $value) || preg_match_all('/./us', $value) > $limit) {
        throw new InvalidArgumentException('Проверьте поле «' . $label . '».');
    }
    return $value;
}

function getServices(PDO $db): array
{
    return $db->query('SELECT id, name, duration_minutes, price_kopecks FROM services ORDER BY name')->fetchAll();
}

function formatPrice(int $kopecks): string
{
    return number_format($kopecks / 100, 2, ',', ' ');
}

function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void
{
    if (!hash_equals(csrfToken(), input($_POST, 'csrf_token'))) {
        throw new InvalidArgumentException('Форма устарела. Обновите страницу и попробуйте снова.');
    }
}

function redirectWithNotice(string $url, string $message): never
{
    $_SESSION['notice'] = $message;
    header('Location: ' . $url, true, 303);
    exit;
}

function takeNotice(): string
{
    $message = $_SESSION['notice'] ?? '';
    unset($_SESSION['notice']);
    return $message;
}
