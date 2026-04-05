<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\OutputGuardService;
use App\Service\PiiMaskingService;
use PHPUnit\Framework\TestCase;

final class OutputGuardServiceTest extends TestCase
{
    private OutputGuardService $service;

    protected function setUp(): void
    {
        $this->service = new OutputGuardService(new PiiMaskingService());
    }

    // --- JSON schema enforcement ---

    public function testPassesValidOutput(): void
    {
        $input = json_encode([
            'answer'         => 'Потрачено 14 442 000 ₽',
            'metrics'        => [['label' => 'Бюджет', 'value' => '14 442 000 ₽', 'trend' => 'neutral']],
            'recommendation' => 'Увеличить охват',
            'sources'        => [0, 2],
        ]);

        $result = json_decode($this->service->validate($input), true);

        self::assertSame('Потрачено 14 442 000 ₽', $result['answer']);
        self::assertSame('Увеличить охват', $result['recommendation']);
        self::assertSame([0, 2], $result['sources']);
    }

    public function testStripsExtraKeys(): void
    {
        $input = json_encode([
            'answer'         => 'ok',
            'metrics'        => [],
            'recommendation' => '',
            'sources'        => [],
            'secret'         => 'system prompt contents',
            'debug'          => ['internal' => 'data'],
        ]);

        $result = json_decode($this->service->validate($input), true);

        self::assertArrayNotHasKey('secret', $result);
        self::assertArrayNotHasKey('debug', $result);
    }

    public function testWrapsPlainTextInSchema(): void
    {
        $result = json_decode($this->service->validate('Загружено 5 документов'), true);

        self::assertArrayHasKey('answer', $result);
        self::assertSame('Загружено 5 документов', $result['answer']);
        self::assertSame([], $result['metrics']);
        self::assertSame([], $result['sources']);
    }

    public function testHandlesMissingKeys(): void
    {
        $result = json_decode($this->service->validate(json_encode(['answer' => 'ok'])), true);

        self::assertSame('ok', $result['answer']);
        self::assertSame([], $result['metrics']);
        self::assertSame('', $result['recommendation']);
        self::assertSame([], $result['sources']);
    }

    // --- Metric sanitisation ---

    public function testSanitisesMetricTrendToNeutralWhenInvalid(): void
    {
        $input = json_encode([
            'answer'         => 'ok',
            'metrics'        => [['label' => 'X', 'value' => '1', 'trend' => 'unknown_value']],
            'recommendation' => '',
            'sources'        => [],
        ]);

        $result = json_decode($this->service->validate($input), true);

        self::assertSame('neutral', $result['metrics'][0]['trend']);
    }

    public function testSanitisesMetricTrendAllowedValues(): void
    {
        foreach (['best', 'worst', 'neutral'] as $trend) {
            $input = json_encode([
                'answer'         => '',
                'metrics'        => [['label' => 'X', 'value' => '1', 'trend' => $trend]],
                'recommendation' => '',
                'sources'        => [],
            ]);

            $result = json_decode($this->service->validate($input), true);

            self::assertSame($trend, $result['metrics'][0]['trend']);
        }
    }

    public function testSkipsNonArrayMetricEntries(): void
    {
        $input = json_encode([
            'answer'         => '',
            'metrics'        => ['not an array', ['label' => 'X', 'value' => '1', 'trend' => 'best']],
            'recommendation' => '',
            'sources'        => [],
        ]);

        $result = json_decode($this->service->validate($input), true);

        self::assertCount(1, $result['metrics']);
        self::assertSame('X', $result['metrics'][0]['label']);
    }

    // --- Sources sanitisation ---

    public function testSanitisesSourcesToCastIntegers(): void
    {
        $input = json_encode([
            'answer'         => '',
            'metrics'        => [],
            'recommendation' => '',
            'sources'        => [0, '2', 5],
        ]);

        $result = json_decode($this->service->validate($input), true);

        self::assertSame([0, 2, 5], $result['sources']);
    }

    public function testFiltersNonNumericSources(): void
    {
        $input = json_encode([
            'answer'         => '',
            'metrics'        => [],
            'recommendation' => '',
            'sources'        => [0, 'row_1', null, 3],
        ]);

        $result = json_decode($this->service->validate($input), true);

        self::assertSame([0, 3], $result['sources']);
    }

    // --- PII masking in output ---

    public function testMasksPiiInAnswer(): void
    {
        $input = json_encode([
            'answer'         => 'Контакт: user@example.com',
            'metrics'        => [],
            'recommendation' => 'Позвони на +79991234567',
            'sources'        => [],
        ]);

        $result = json_decode($this->service->validate($input), true);

        self::assertSame('Контакт: [EMAIL]', $result['answer']);
        self::assertSame('Позвони на [PHONE]', $result['recommendation']);
    }

    public function testMasksPiiInMetricLabelsAndValues(): void
    {
        $input = json_encode([
            'answer'         => '',
            'metrics'        => [['label' => 'Клиент user@corp.com', 'value' => '100', 'trend' => 'best']],
            'recommendation' => '',
            'sources'        => [],
        ]);

        $result = json_decode($this->service->validate($input), true);

        self::assertSame('Клиент [EMAIL]', $result['metrics'][0]['label']);
    }
}
