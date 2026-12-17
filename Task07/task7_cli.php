<?php
declare(strict_types=1);

require __DIR__ . '/db.php';

if (function_exists('sapi_windows_cp_set')) {
    sapi_windows_cp_set(65001);
}

function textWidth(string $text): int
{
    if (function_exists('mb_strwidth')) {
        return mb_strwidth($text, 'UTF-8');
    }
    return preg_match_all('/./us', $text);
}

function printTable(array $headers, array $rows): void
{
    $widths = array_map('textWidth', $headers);
    foreach ($rows as $row) {
        foreach ($row as $i => $value) {
            $widths[$i] = max($widths[$i], textWidth($value));
        }
    }

    $lines = array_map(fn($width) => str_repeat('─', $width + 2), $widths);
    $printRow = function (array $row) use ($widths): void {
        $cells = [];
        foreach ($row as $i => $value) {
            $cells[] = ' ' . $value . str_repeat(' ', $widths[$i] - textWidth($value) + 1);
        }
        fwrite(STDOUT, '│' . implode('│', $cells) . "│\n");
    };

    fwrite(STDOUT, '┌' . implode('┬', $lines) . "┐\n");
    $printRow($headers);
    fwrite(STDOUT, '├' . implode('┼', $lines) . "┤\n");
    foreach ($rows as $row) {
        $printRow($row);
    }
    fwrite(STDOUT, '└' . implode('┴', $lines) . "┘\n");
}

try {
    $db = openDatabase();
    $masters = getMasters($db);

    fwrite(STDOUT, "МАСТЕРА СТО\n");
    foreach ($masters as $master) {
        $status = $master['dismissed_on'] === null ? '' : ' (уволен)';
        fwrite(STDOUT, $master['id'] . ' — ' . $master['full_name'] . $status . "\n");
    }

    while (true) {
        fwrite(STDOUT, "\nНомер мастера (Enter — все мастера): ");
        $input = fgets(STDIN);
        if ($input === false) {
            exit(0);
        }
        try {
            $masterId = masterIdFromInput($input, $masters);
            break;
        } catch (InvalidArgumentException $error) {
            fwrite(STDOUT, $error->getMessage() . "\n");
        }
    }

    $works = getCompletedWorks($db, $masterId);
    if (!$works) {
        fwrite(STDOUT, "Выполненных работ нет.\n");
        exit(0);
    }

    $rows = [];
    foreach ($works as $work) {
        $rows[] = [
            (string) $work['master_id'],
            $work['full_name'],
            $work['work_date'],
            $work['service_name'],
            formatPrice((int) $work['price_kopecks']),
        ];
    }

    printTable(['№ мастера', 'ФИО', 'Дата работы', 'Услуга', 'Стоимость, руб.'], $rows);
} catch (Throwable $error) {
    fwrite(STDERR, "Ошибка: " . $error->getMessage() . "\n");
    exit(1);
}
