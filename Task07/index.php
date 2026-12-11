<?php
declare(strict_types=1);

require __DIR__ . '/db.php';

$masters = [];
$works = [];
$masterId = null;
$errorMessage = '';

try {
    $db = openDatabase();
    $masters = getMasters($db);
    $masterId = masterIdFromInput($_GET['master_id'] ?? '', $masters);
    $works = getCompletedWorks($db, $masterId);
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    $errorMessage = $error->getMessage();
} catch (Throwable $error) {
    http_response_code(500);
    $errorMessage = 'Не удалось открыть базу данных.';
    error_log($error->getMessage());
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Выполненные услуги СТО</title>
    <style>
        * { box-sizing: border-box; }
        body { font: 16px/1.5 system-ui, sans-serif; background: #f1f5f8; color: #1b2937; margin: 0; }
        main { max-width: 1120px; margin: 35px auto; padding: 0 20px; }
        h1 { margin: 0 0 6px; font-size: clamp(24px, 4vw, 34px); }
        p { margin: 6px 0 20px; color: #556575; }
        form { display: flex; flex-wrap: wrap; gap: 12px; align-items: end; padding: 18px; background: white; border: 1px solid #d9e2eb; border-radius: 10px; margin-bottom: 20px; }
        label { display: grid; gap: 5px; font-weight: 600; }
        select, button { font: inherit; padding: 9px 12px; border-radius: 6px; border: 1px solid #bac8d5; }
        select { max-width: 100%; background: white; }
        button { background: #185a72; color: white; border-color: #185a72; font-weight: 600; cursor: pointer; }
        .table-wrap { overflow-x: auto; border: 1px solid #d9e2eb; border-radius: 10px; background: white; }
        table { border-collapse: collapse; width: 100%; min-width: 670px; }
        th, td { padding: 12px 15px; border-bottom: 1px solid #e1e8ee; text-align: left; }
        th { background: #193e57; color: white; font-weight: 600; }
        tbody tr:nth-child(even) { background: #f5f8fa; }
        .price { text-align: right; white-space: nowrap; }
        .error { color: #962d26; background: #fff0ed; border-radius: 8px; padding: 12px; }
    </style>
</head>
<body>
<main>
    <h1>Выполненные услуги СТО</h1>
    <p>Журнал выполненных работ, включая историю уволенных мастеров.</p>

    <form method="get">
        <label for="master_id">Мастер
            <select id="master_id" name="master_id">
                <option value="">Все мастера</option>
                <?php foreach ($masters as $master): ?>
                    <option value="<?= h((string) $master['id']) ?>" <?= (int) $master['id'] === $masterId ? 'selected' : '' ?>>
                        <?= h($master['id'] . ' — ' . $master['full_name'] . ($master['dismissed_on'] === null ? '' : ' (уволен)')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Показать</button>
    </form>

    <?php if ($errorMessage !== ''): ?>
        <p class="error" role="alert"><?= h($errorMessage) ?></p>
    <?php elseif (!$works): ?>
        <p>Выполненных работ нет.</p>
    <?php else: ?>
        <p>Записей: <?= count($works) ?></p>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>№ мастера</th>
                    <th>ФИО</th>
                    <th>Дата работы</th>
                    <th>Услуга</th>
                    <th class="price">Стоимость, руб.</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($works as $work): ?>
                    <tr>
                        <td><?= h((string) $work['master_id']) ?></td>
                        <td><?= h($work['full_name']) ?></td>
                        <td><?= h($work['work_date']) ?></td>
                        <td><?= h($work['service_name']) ?></td>
                        <td class="price"><?= h(formatPrice((int) $work['price_kopecks'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
