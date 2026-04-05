<?php

/**
 * Генератор fixture-файлов для тестов ExcelParser.
 * Запуск: php tests/Fixtures/generate.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Writer\Xls;

$dir = __DIR__;

// --- normal.xlsx / normal.xls -------------------------------------------

$normalData = [
    ['Канал', 'Площадка', 'Формат', 'Бюджет', 'Показы', 'Клики'],
    ['Digital', 'Яндекс', 'Баннер', 50000, 1000000, 5000],
    ['Digital', 'VK', 'Видео', 120000, 2500000, 8000],
    ['OOH', 'Москва ТТК', 'Билборд 6x3', 80000, null, null],
    ['TV', 'Первый', 'Ролик 30с', 500000, 10000000, null],
    ['Digital', 'Google', 'Баннер', 30000, 600000, 3200],
    ['Radio', 'Европа Плюс', 'Джингл', 15000, null, null],
    ['Digital', 'MyTarget', 'Карусель', 45000, 900000, 4100],
    ['OOH', 'СПб Невский', 'Ситиформат', 35000, null, null],
    ['Digital', 'Яндекс', 'Видео', 75000, 1500000, 6200],
    ['TV', 'НТВ', 'Ролик 15с', 200000, 5000000, null],
];

function writeSheet(Spreadsheet $spreadsheet, array $data): void
{
    $sheet = $spreadsheet->getActiveSheet();
    foreach ($data as $rowIndex => $row) {
        foreach ($row as $colIndex => $value) {
            $sheet->setCellValue([$colIndex + 1, $rowIndex + 1], $value);
        }
    }
}

$spreadsheet = new Spreadsheet();
writeSheet($spreadsheet, $normalData);
(new Xlsx($spreadsheet))->save("{$dir}/normal.xlsx");
(new Xls($spreadsheet))->save("{$dir}/normal.xls");
echo "✓ normal.xlsx, normal.xls\n";

// --- edge_cases.xlsx -------------------------------------------------------
// Пустые строки между данными, нули, длинные строки, кириллица, спецсимволы

$edgeData = [
    ['Канал', 'Площадка', 'Формат', 'Бюджет', 'Комментарий'],
    // нормальная строка
    ['Digital', 'Яндекс', 'Баннер', 50000, 'Обычная строка'],
    // полностью пустая строка — должна быть пропущена парсером
    [null, null, null, null, null],
    // частично заполненная
    ['OOH', null, 'Билборд', null, null],
    // ещё одна пустая
    [null, null, null, null, null],
    // нулевое значение (не null) — должна остаться
    ['Digital', 'VK', 'Видео', 0, ''],
    // очень длинная строка
    ['Digital', 'Очень длинное название площадки которое превышает обычные ограничения и содержит много символов подряд без переносов строк', 'Формат', 12345, str_repeat('А', 500)],
    // спецсимволы и эмодзи
    ['OOH', 'Площадка №1 (Тест)', 'Формат "Премиум"', 99999, 'Спец: <>& \' " / \\ 🎯'],
    // числа как строки
    ['Radio', '101.7', '30"', '75000', '2024-01-15'],
    // строка с только пробелами в некоторых ячейках — парсер должен их оставить
    ['TV', '   ', 'Ролик', 100000, '   '],
];

$spreadsheet = new Spreadsheet();
writeSheet($spreadsheet, $edgeData);
(new Xlsx($spreadsheet))->save("{$dir}/edge_cases.xlsx");
echo "✓ edge_cases.xlsx\n";

// --- headers_only.xlsx -----------------------------------------------------

$spreadsheet = new Spreadsheet();
writeSheet($spreadsheet, [
    ['Канал', 'Площадка', 'Формат', 'Бюджет'],
]);
(new Xlsx($spreadsheet))->save("{$dir}/headers_only.xlsx");
echo "✓ headers_only.xlsx\n";

// --- empty_rows_only.xlsx --------------------------------------------------

$spreadsheet = new Spreadsheet();
writeSheet($spreadsheet, [
    ['Канал', 'Площадка', 'Формат', 'Бюджет'],
    [null, null, null, null],
    [null, null, null, null],
    [null, null, null, null],
]);
(new Xlsx($spreadsheet))->save("{$dir}/empty_rows_only.xlsx");
echo "✓ empty_rows_only.xlsx\n";

// --- not_excel.txt ---------------------------------------------------------

file_put_contents("{$dir}/not_excel.txt", "это не excel файл\nпросто текст\n");
// бинарный мусор — PhpSpreadsheet не может прочитать как таблицу
file_put_contents("{$dir}/invalid.bin", random_bytes(64));
echo "✓ not_excel.txt\n";

echo "\nВсе фикстуры созданы в {$dir}\n";
