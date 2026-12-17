<?php
declare(strict_types=1);
require dirname(__DIR__) . '/db.php';
$title = 'Станция технического обслуживания';
require dirname(__DIR__) . '/header.php';
?>
<div class="grid">
    <section class="panel home-card">
        <h2>Мастера</h2>
        <p>Добавление сотрудников и выбор услуг, которые они выполняют.</p>
        <a class="button" href="masters.php">Добавить мастера</a>
    </section>
    <section class="panel home-card">
        <h2>Рабочий график</h2>
        <p>Добавление индивидуальных рабочих смен для мастеров.</p>
        <a class="button" href="shifts.php">Добавить смену</a>
    </section>
    <section class="panel home-card">
        <h2>Предварительная запись</h2>
        <p>Выбор услуги, мастера и доступного времени.</p>
        <a class="button" href="booking.php">Записать клиента</a>
    </section>
</div>
<?php require dirname(__DIR__) . '/footer.php'; ?>
