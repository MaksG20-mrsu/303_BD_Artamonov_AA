<?php
declare(strict_types=1);
require dirname(__DIR__) . '/db.php';

$db = openDatabase();
$now = stationNow($db);
$today = $now->format('Y-m-d');
$stmt = $db->prepare(
    "SELECT id, trim(last_name || ' ' || first_name || ' ' || patronymic) AS full_name
     FROM masters
     WHERE dismissed_on IS NULL OR dismissed_on >= ?
     ORDER BY last_name, first_name, id"
);
$stmt->execute([$today]);
$masters = $stmt->fetchAll();

$errors = [];
$masterId = null;
$startValue = $today . 'T09:00';
$endValue = $today . 'T18:00';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $masterId = positiveId(input($_POST, 'master_id'));
    $startValue = input($_POST, 'starts_at');
    $endValue = input($_POST, 'ends_at');

    try {
        verifyCsrf();
        if (findById($masters, $masterId) === null) {
            throw new InvalidArgumentException('Выберите мастера из списка.');
        }
        $start = parseDateTime($startValue);
        $end = parseDateTime($endValue);
        if ($start === null || $end === null || $end <= $start) {
            throw new InvalidArgumentException('Окончание смены должно быть позже начала.');
        }

        $stmt = $db->prepare('INSERT INTO work_shifts (master_id, starts_at, ends_at) VALUES (?, ?, ?)');
        $stmt->execute([$masterId, $start->format('Y-m-d H:i'), $end->format('Y-m-d H:i')]);
        redirectWithNotice('shifts.php', 'Рабочая смена добавлена.');
    } catch (InvalidArgumentException $error) {
        $errors[] = $error->getMessage();
    } catch (PDOException $error) {
        $message = $error->getMessage();
        if (str_contains($message, 'Shifts overlap')) {
            $errors[] = 'Новая смена пересекается с уже существующей сменой этого мастера.';
        } elseif (str_contains($message, 'Shift is outside employment dates')) {
            $errors[] = 'Смена должна приходиться на период работы мастера.';
        } else {
            error_log($message);
            $errors[] = 'Не удалось добавить смену.';
        }
    }
}

$stmt = $db->prepare(
    "SELECT w.starts_at, w.ends_at, m.id,
            trim(m.last_name || ' ' || m.first_name || ' ' || m.patronymic) AS full_name
     FROM work_shifts AS w JOIN masters AS m ON m.id = w.master_id
     WHERE w.ends_at > ?
     ORDER BY w.starts_at, m.last_name, m.id LIMIT 20"
);
$stmt->execute([$now->format('Y-m-d H:i')]);
$shifts = $stmt->fetchAll();

$title = 'График работы';
require dirname(__DIR__) . '/header.php';
?>
<section class="panel">
    <h2>Новая смена</h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <div class="grid">
            <label>Мастер
                <select name="master_id" required>
                    <option value="">Выберите мастера</option>
                    <?php foreach ($masters as $master): ?>
                        <option value="<?= h($master['id']) ?>" <?= (int) $master['id'] === $masterId ? 'selected' : '' ?>>
                            <?= h($master['id'] . ' — ' . $master['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Начало смены
                <input type="datetime-local" name="starts_at" value="<?= h($startValue) ?>" required>
            </label>
            <label>Окончание смены
                <input type="datetime-local" name="ends_at" value="<?= h($endValue) ?>" required>
            </label>
        </div>
        <button type="submit">Сохранить смену</button>
    </form>
</section>
<section class="panel">
    <h2>Ближайшие 20 смен</h2>
    <?php if (!$shifts): ?>
        <p>Будущих смен нет.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>№</th><th>Мастер</th><th>Начало</th><th>Окончание</th></tr></thead>
                <tbody>
                <?php foreach ($shifts as $shift): ?>
                    <tr>
                        <td><?= h($shift['id']) ?></td>
                        <td><?= h($shift['full_name']) ?></td>
                        <td><?= h($shift['starts_at']) ?></td>
                        <td><?= h($shift['ends_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/footer.php'; ?>
