<?php
declare(strict_types=1);
require dirname(__DIR__) . '/db.php';

$db = openDatabase();
$services = getServices($db);
$errors = [];
$today = stationNow($db)->format('Y-m-d');
$values = [
    'last_name' => '',
    'first_name' => '',
    'patronymic' => '',
    'hired_on' => $today,
    'commission_percent' => '',
];
$selectedServices = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $key => $unused) {
        $values[$key] = input($_POST, $key);
    }

    try {
        verifyCsrf();
        $lastName = textValue($values['last_name'], 'Фамилия');
        $firstName = textValue($values['first_name'], 'Имя');
        $patronymic = textValue($values['patronymic'], 'Отчество', 100, false);
        if (!validDate($values['hired_on'])) {
            throw new InvalidArgumentException('Укажите действительную дату приёма.');
        }
        $percent = filter_var($values['commission_percent'], FILTER_VALIDATE_FLOAT);
        if ($percent === false || !is_finite($percent) || $percent < 0 || $percent > 100) {
            throw new InvalidArgumentException('Процент от выручки должен быть от 0 до 100.');
        }

        $postedServices = $_POST['service_ids'] ?? [];
        if (!is_array($postedServices) || !$postedServices) {
            throw new InvalidArgumentException('Выберите хотя бы одну услугу.');
        }
        foreach ($postedServices as $rawId) {
            $id = is_string($rawId) ? positiveId($rawId) : null;
            if (findById($services, $id) === null) {
                throw new InvalidArgumentException('Выбрана неизвестная услуга.');
            }
            $selectedServices[] = $id;
        }
        $selectedServices = array_unique($selectedServices);

        $db->beginTransaction();
        $stmt = $db->prepare(
            'INSERT INTO masters (last_name, first_name, patronymic, hired_on, commission_percent)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$lastName, $firstName, $patronymic, $values['hired_on'], $percent]);
        $masterId = (int) $db->lastInsertId();

        $stmt = $db->prepare('INSERT INTO master_services (master_id, service_id) VALUES (?, ?)');
        foreach ($selectedServices as $serviceId) {
            $stmt->execute([$masterId, $serviceId]);
        }
        $db->commit();
        redirectWithNotice('masters.php', 'Мастер № ' . $masterId . ' добавлен. Услуги сохранены.');
    } catch (InvalidArgumentException $error) {
        $errors[] = $error->getMessage();
    } catch (PDOException $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log($error->getMessage());
        $errors[] = 'Не удалось сохранить мастера и его услуги.';
    }
}

$masters = $db->query(
    "SELECT m.id, trim(m.last_name || ' ' || m.first_name || ' ' || m.patronymic) AS full_name,
            m.hired_on, m.dismissed_on, m.commission_percent,
            (SELECT group_concat(s.name, ', ')
             FROM master_services AS ms JOIN services AS s ON s.id = ms.service_id
             WHERE ms.master_id = m.id) AS service_names
     FROM masters AS m ORDER BY m.last_name, m.first_name, m.id"
)->fetchAll();

$title = 'Мастера';
require dirname(__DIR__) . '/header.php';
?>
<section class="panel">
    <h2>Новый мастер</h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <div class="grid">
            <label>Фамилия
                <input name="last_name" value="<?= h($values['last_name']) ?>" required maxlength="100">
            </label>
            <label>Имя
                <input name="first_name" value="<?= h($values['first_name']) ?>" required maxlength="100">
            </label>
            <label>Отчество
                <input name="patronymic" value="<?= h($values['patronymic']) ?>" maxlength="100">
            </label>
            <label>Дата приёма
                <input type="date" name="hired_on" value="<?= h($values['hired_on']) ?>" required>
            </label>
            <label>Процент от выручки
                <input type="number" name="commission_percent" value="<?= h($values['commission_percent']) ?>" min="0" max="100" step="0.01" required>
            </label>
        </div>
        <fieldset>
            <legend>Услуги мастера</legend>
            <?php foreach ($services as $service): ?>
                <label class="option">
                    <input type="checkbox" name="service_ids[]" value="<?= h($service['id']) ?>" <?= in_array((int) $service['id'], $selectedServices, true) ? 'checked' : '' ?>>
                    <?= h($service['name']) ?> (<?= h($service['duration_minutes']) ?> мин)
                </label>
            <?php endforeach; ?>
        </fieldset>
        <button type="submit">Сохранить мастера</button>
    </form>
</section>

<section class="panel">
    <h2>Список мастеров</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>№</th><th>ФИО</th><th>Дата приёма</th><th>Услуги</th><th>Процент</th><th>Статус</th></tr></thead>
            <tbody>
            <?php foreach ($masters as $master): ?>
                <tr>
                    <td><?= h($master['id']) ?></td>
                    <td><?= h($master['full_name']) ?></td>
                    <td><?= h($master['hired_on']) ?></td>
                    <td><?= h($master['service_names'] ?? '—') ?></td>
                    <td><?= h($master['commission_percent']) ?>%</td>
                    <td><?= $master['dismissed_on'] === null ? 'Работает' : 'Дата увольнения: ' . h($master['dismissed_on']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require dirname(__DIR__) . '/footer.php'; ?>
