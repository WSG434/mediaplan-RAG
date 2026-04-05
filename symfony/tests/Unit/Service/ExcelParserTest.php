<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\ExcelParser;
use PHPUnit\Framework\TestCase;

final class ExcelParserTest extends TestCase
{
    private ExcelParser $parser;
    private string $fixtures;

    protected function setUp(): void
    {
        $this->parser   = new ExcelParser();
        $this->fixtures = __DIR__ . '/../../Fixtures';
    }

    public function testParsesXlsxColumns(): void
    {
        ['columns' => $columns] = $this->parser->parse("{$this->fixtures}/normal.xlsx");

        self::assertSame(['Канал', 'Площадка', 'Формат', 'Бюджет', 'Показы', 'Клики'], $columns);
    }

    public function testParsesXlsxRows(): void
    {
        ['rows' => $rows] = $this->parser->parse("{$this->fixtures}/normal.xlsx");

        self::assertCount(10, iterator_to_array($rows));
    }

    public function testParsesXlsFormat(): void
    {
        ['columns' => $columns, 'rows' => $rows] = $this->parser->parse("{$this->fixtures}/normal.xls");

        self::assertSame(['Канал', 'Площадка', 'Формат', 'Бюджет', 'Показы', 'Клики'], $columns);
        self::assertCount(10, iterator_to_array($rows));
    }

    public function testRowKeysMatchColumns(): void
    {
        ['columns' => $columns, 'rows' => $rows] = $this->parser->parse("{$this->fixtures}/normal.xlsx");

        $first = iterator_to_array($rows)[0];

        foreach ($columns as $col) {
            self::assertArrayHasKey($col, $first);
        }
    }

    public function testSkipsFullyEmptyRows(): void
    {
        ['rows' => $rows] = $this->parser->parse("{$this->fixtures}/edge_cases.xlsx");

        // 2 полностью пустые строки должны быть пропущены, остальные 7 — нет
        self::assertCount(7, iterator_to_array($rows));
    }

    public function testReturnsNoRowsForHeadersOnly(): void
    {
        ['rows' => $rows] = $this->parser->parse("{$this->fixtures}/headers_only.xlsx");

        self::assertCount(0, iterator_to_array($rows));
    }

    public function testReturnsNoRowsWhenAllRowsEmpty(): void
    {
        ['rows' => $rows] = $this->parser->parse("{$this->fixtures}/empty_rows_only.xlsx");

        self::assertCount(0, iterator_to_array($rows));
    }

    public function testThrowsOnInvalidFile(): void
    {
        $this->expectException(\Throwable::class);

        $this->parser->parse("{$this->fixtures}/invalid.bin");
    }

    public function testRowsIsGenerator(): void
    {
        ['rows' => $rows] = $this->parser->parse("{$this->fixtures}/normal.xlsx");

        self::assertInstanceOf(\Generator::class, $rows);
    }
}
