<?php
declare(strict_types=1);
require dirname(__DIR__) . '/db.php';
require dirname(__DIR__) . '/booking_data.php';

$db = openDatabase();
$services = getServices($db);
$today = stationNow($db)->format('Y-m-d');
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$source = $isPost ? $_POST : $_GET;
$serviceId = positiveId(input($source, 'service_id'));
$masterId = positiveId(input($source, 'master_id'));
$day = input($source, 'day');
$day = $day === '' ? $today : $day;
$customerName = input($source, 'customer_name');
$customerPhone = input($source, 'customer_phone');
$slot = input($source, 'slot');
$errors = [];

$service = findById($services, $serviceId);
if (input($source, 'service_id') !== '' && $service === null) {
    $errors[] = 'Выберите услугу из списка.';
}
if (!validDate($day) || $day < $today) {
    $errors[] = 'Выберите сегодняшнюю или будущую дату.';
    $day = $today;
}

$masters = $service === null ? [] : qualifiedMasters($db, $serviceId, $day);
$master = findById($masters, $masterId);
if ($masterId !== null && $master === null) {
    $errors[] = 'Выберите мастера, который оказывает эту услугу в указанную дату.';
}

if ($isPost) {
    try {
        verifyCsrf();
        if ($errors || $service === null || $master === null) {
            throw new InvalidArgumentException('Проверьте выбранные услугу, дату и мастера.');
        }
        $name = textValue($customerName, 'Имя клиента', 150);
        $phone = textValue($customerPhone, 'Телефон клиента', 40, false);

        // Lock writes while checking the slot again and inserting the reservation.
        $db->exec('BEGIN IMMEDIATE');
        try {
            $slots = availableSlots($db, $serviceId, $masterId, $day);
            if (!isset($slots[$slot])) {
                throw new InvalidArgumentException('Это время уже недоступно. Выберите другое.');
            }

            $stmt = $db->prepare(
                'INSERT INTO appointments (master_id, service_id, starts_at, ends_at, customer_name, customer_phone)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$masterId, $serviceId, $slot, $slots[$slot], $name, $phone]);
            $appointmentId = (int) $db->lastInsertId();
            $db->exec('COMMIT');
        } catch (Throwable $error) {
            $db->exec('ROLLBACK');
            throw $error;
        }

        $query = http_build_query(['service_id' => $serviceId, 'day' => $day, 'master_id' => $masterId]);
        redirectWithNotice('booking.php?' . $query, 'Запись № ' . $appointmentId . ' сохранена на ' . $slot . '.');
    } catch (InvalidArgumentException $error) {
        $errors[] = $error->getMessage();
    } catch (PDOException $error) {
        error_log($error->getMessage());
        $errors[] = 'Не удалось сохранить запись. Проверьте свободное время и повторите попытку.';
    }
}

$slots = $master === null ? [] : availableSlots($db, $serviceId, $masterId, $day);

$stmt = $db->prepare(
    "SELECT a.starts_at, a.ends_at, a.customer_name, s.name AS service_name,
            trim(m.last_name || ' ' || m.first_name || ' ' || m.patronymic) AS full_name
     FROM appointments AS a
     JOIN masters AS m ON m.id = a.master_id
     JOIN services AS s ON s.id = a.service_id
     WHERE a.is_cancelled = 0 AND a.starts_at >= ?
       AND NOT EXISTS (SELECT 1 FROM completed_works AS w WHERE w.appointment_id = a.id)
     ORDER BY a.starts_at, a.id LIMIT 20"
);
$stmt->execute([stationNow($db)->format('Y-m-d H:i')]);
$appointments = $stmt->fetchAll();

$title = 'Предварительная запись';
require dirname(__DIR__) . '/header.php';
?>
<section class="panel">
    <h2>Услуга и дата</h2>
    <form method="get">
        <div class="grid">
            <label>Услуга
                <select name="service_id" required>
                    <option value="">Выберите услугу</option>
                    <?php foreach ($services as $item): ?>
                        <option value="<?= h($item['id']) ?>" <?= (int) $item['id'] === $serviceId ? 'selected' : '' ?>>
                            <?= h($item['name']) ?> — <?= h($item['duration_minutes']) ?> мин, <?= h(formatPrice((int) $item['price_kopecks'])) ?> руб.
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Дата
                <input type="date" name="day" value="<?= h($day) ?>" min="<?= h($today) ?>" required>
            </label>
        </div>
        <button type="submit">Найти мастеров</button>
    </form>
</section>

<?php if ($service !== null): ?>
    <section class="panel">
        <h2>Мастер</h2>
        <?php if (!$masters): ?>
            <p>На выбранную дату нет мастеров, оказывающих эту услугу.</p>
        <?php else: ?>
            <form method="get">
                <input type="hidden" name="service_id" value="<?= h($serviceId) ?>">
                <input type="hidden" name="day" value="<?= h($day) ?>">
                <label>Мастера, оказывающие услугу «<?= h($service['name']) ?>»
                    <select name="master_id" required>
                        <option value="">Выберите мастера</option>
                        <?php foreach ($masters as $item): ?>
                            <option value="<?= h($item['id']) ?>" <?= (int) $item['id'] === $masterId ? 'selected' : '' ?>>
                                <?= h($item['id'] . ' — ' . $item['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit">Показать свободное время</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($master !== null): ?>
    <section class="panel">
        <h2>Время и данные клиента</h2>
        <?php if (!$slots): ?>
            <p>Нет свободных интервалов для выбранной услуги. Выберите другую дату или мастера.</p>
        <?php else: ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="service_id" value="<?= h($serviceId) ?>">
                <input type="hidden" name="day" value="<?= h($day) ?>">
                <input type="hidden" name="master_id" value="<?= h($masterId) ?>">
                <div class="grid">
                    <label>Свободное время
                        <select name="slot" required>
                            <option value="">Выберите время</option>
                            <?php foreach ($slots as $start => $end): ?>
                                <option value="<?= h($start) ?>" <?= $start === $slot ? 'selected' : '' ?>>
                                    <?= h(substr($start, 11)) ?> – <?= h(substr($end, 11)) ?><?= substr($end, 0, 10) !== $day ? ' (+1 день)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Имя клиента
                        <input name="customer_name" value="<?= h($customerName) ?>" maxlength="150" required>
                    </label>
                    <label>Телефон (необязательно)
                        <input type="tel" name="customer_phone" value="<?= h($customerPhone) ?>" maxlength="40">
                    </label>
                </div>
                <p class="help">Учитываются длительность услуги, рабочая смена и все действующие записи мастера. Начало интервала предлагается с шагом 15 минут.</p>
                <button type="submit">Сохранить запись</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="panel">
    <h2>Ближайшие записи</h2>
    <?php if (!$appointments): ?>
        <p>Будущих записей пока нет.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Начало</th><th>Окончание</th><th>Мастер</th><th>Услуга</th><th>Клиент</th></tr></thead>
                <tbody>
                <?php foreach ($appointments as $appointment): ?>
                    <tr>
                        <td><?= h($appointment['starts_at']) ?></td>
                        <td><?= h($appointment['ends_at']) ?></td>
                        <td><?= h($appointment['full_name']) ?></td>
                        <td><?= h($appointment['service_name']) ?></td>
                        <td><?= h($appointment['customer_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/footer.php'; ?>
