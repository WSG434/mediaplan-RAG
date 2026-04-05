<?php

declare(strict_types=1);

namespace App\Service;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Row;

final class ExcelParser
{
    /**
     * @return array{columns: string[], rows: \Generator<int, array<string, mixed>>}
     */
    public function parse(string $filePath): array
    {
        $worksheet   = IOFactory::load($filePath)->getActiveSheet();
        $rowIterator = $worksheet->getRowIterator();

        $columns = $this->readColumns($rowIterator->current());
        $rowIterator->next();

        return [
            'columns' => $columns,
            'rows'    => $this->generateRows($rowIterator, $columns),
        ];
    }

    /** @return string[] */
    private function readColumns(Row $row): array
    {
        $columns = [];
        $cellIterator = $row->getCellIterator();
        $cellIterator->setIterateOnlyExistingCells(false);

        foreach ($cellIterator as $cell) {
            $columns[] = trim((string) $cell->getValue());
        }

        return $columns;
    }

    /**
     * @param string[] $columns
     * @return \Generator<int, array<string, mixed>>
     */
    private function generateRows(\PhpOffice\PhpSpreadsheet\Worksheet\RowIterator $rowIterator, array $columns): \Generator
    {
        // foreach вызывает rewind() и повторно читает заголовок — используем while
        while ($rowIterator->valid()) {
            $row          = $rowIterator->current();
            $cellIterator = $row->getCellIterator();
            $cellIterator->setIterateOnlyExistingCells(false);

            $record = [];
            $i      = 0;
            foreach ($cellIterator as $cell) {
                $header = $columns[$i++] ?? '';
                if ($header !== '') {
                    $record[$header] = $cell->getValue();
                }
            }

            if (array_filter($record, static fn ($v) => $v !== null && $v !== '') !== []) {
                yield $record;
            }

            $rowIterator->next();
        }
    }
}
