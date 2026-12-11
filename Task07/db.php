<?php
declare(strict_types=1);

function openDatabase(): PDO
{
    $path = __DIR__ . '/data/sto.db';
    if (!is_file($path)) {
        throw new RuntimeException('Файл базы данных не найден: data/sto.db');
    }

    $db = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec('PRAGMA busy_timeout = 5000');

    return $db;
}

function getMasters(PDO $db): array
{
    $stmt = $db->prepare(
        "SELECT id, trim(last_name || ' ' || first_name || ' ' || patronymic) AS full_name,
                dismissed_on
         FROM masters
         ORDER BY last_name, first_name, patronymic, id"
    );
    $stmt->execute();

    return $stmt->fetchAll();
}

function masterIdFromInput(mixed $input, array $masters): ?int
{
    if (!is_string($input)) {
        throw new InvalidArgumentException('Номер мастера должен быть числом.');
    }

    $input = trim($input);
    if ($input === '') {
        return null;
    }

    $id = filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id !== false) {
        foreach ($masters as $master) {
            if ((int) $master['id'] === $id) {
                return $id;
            }
        }
    }

    throw new InvalidArgumentException('Введите номер мастера из списка.');
}

function getCompletedWorks(PDO $db, ?int $masterId): array
{
    $stmt = $db->prepare(
        'SELECT master_id, full_name, work_date, service_name, price_kopecks
         FROM completed_work_report
         WHERE (:master_id IS NULL OR master_id = :master_id)
         ORDER BY last_name, performed_at, first_name, patronymic, work_id'
    );
    $stmt->bindValue(':master_id', $masterId, $masterId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

function formatPrice(int $kopecks): string
{
    return number_format($kopecks / 100, 2, ',', ' ');
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
