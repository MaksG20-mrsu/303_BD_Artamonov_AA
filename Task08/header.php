<?php $notice = takeNotice(); ?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> | СТО</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="top">
    <nav>
        <a class="brand" href="index.php">СТО</a>
        <a href="masters.php">Мастера</a>
        <a href="shifts.php">График</a>
        <a href="booking.php">Запись</a>
    </nav>
</header>
<main>
    <h1><?= h($title) ?></h1>
    <?php if ($notice !== ''): ?>
        <p class="message success" role="status"><?= h($notice) ?></p>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
        <ul class="message error" role="alert">
            <?php foreach ($errors as $error): ?>
                <li><?= h($error) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
