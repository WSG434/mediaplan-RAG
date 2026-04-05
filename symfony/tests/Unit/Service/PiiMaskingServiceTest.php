<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\PiiMaskingService;
use PHPUnit\Framework\TestCase;

final class PiiMaskingServiceTest extends TestCase
{
    private PiiMaskingService $service;

    protected function setUp(): void
    {
        $this->service = new PiiMaskingService();
    }

    // --- Email ---

    public function testMasksEmail(): void
    {
        self::assertSame('contact [EMAIL] for details', $this->service->mask('contact user@example.com for details'));
    }

    public function testMasksEmailWithPlusAndDots(): void
    {
        self::assertSame('[EMAIL]', $this->service->mask('first.last+tag@sub.domain.org'));
    }

    // --- Phone ---

    public function testMasksPhoneWithPlusCode(): void
    {
        self::assertSame('[PHONE]', $this->service->mask('+79991234567'));
    }

    public function testMasksPhoneFormatted(): void
    {
        self::assertSame('[PHONE]', $this->service->mask('+7 (999) 123-45-67'));
    }

    public function testMasksPhoneWith8Prefix(): void
    {
        self::assertSame('[PHONE]', $this->service->mask('8 999 123 45 67'));
    }

    public function testDoesNotMaskBudgetNumber(): void
    {
        self::assertSame('бюджет 14442000 рублей', $this->service->mask('бюджет 14442000 рублей'));
    }

    public function testDoesNotMaskSevenDigitNumber(): void
    {
        self::assertSame('охват 1234567', $this->service->mask('охват 1234567'));
    }

    // --- Bank card ---

    public function testMasksCardWithSpaces(): void
    {
        self::assertSame('[CARD]', $this->service->mask('4111 1111 1111 1111'));
    }

    public function testMasksCardWithDashes(): void
    {
        self::assertSame('[CARD]', $this->service->mask('4111-1111-1111-1111'));
    }

    public function testDoesNotMaskCardWithoutSeparators(): void
    {
        // Raw 16-digit number without separators should not be masked
        // to avoid false positives on budget/metric values
        self::assertSame('4111111111111111', $this->service->mask('4111111111111111'));
    }

    // --- Passport ---

    public function testMasksPassportWithSpace(): void
    {
        self::assertSame('[PASSPORT]', $this->service->mask('4510 123456'));
    }

    public function testDoesNotMaskPassportWithoutSpace(): void
    {
        self::assertSame('4510123456', $this->service->mask('4510123456'));
    }

    // --- Full name (ФИО) ---

    public function testMasksFio(): void
    {
        self::assertSame('[NAME]', $this->service->mask('Иванов Иван Иванович'));
    }

    public function testMasksFioInSentence(): void
    {
        self::assertSame(
            'Контакт: [NAME], тел: [PHONE]',
            $this->service->mask('Контакт: Петрова Мария Сергеевна, тел: +7 (999) 123-45-67'),
        );
    }

    public function testDoesNotMaskTwoWordName(): void
    {
        // Two-word combinations are skipped to avoid masking city/brand names
        self::assertSame('Красная Площадь', $this->service->mask('Красная Площадь'));
    }

    public function testDoesNotMaskCyrillicBrandName(): void
    {
        self::assertSame('Сбер Банк Онлайн', $this->service->mask('Сбер Банк Онлайн'));
    }

    // --- maskJson ---

    public function testMaskJsonMasksStringValues(): void
    {
        $input = json_encode(['email' => 'user@test.com', 'budget' => 5000000, 'count' => 3]);

        $result = json_decode($this->service->maskJson($input), true);

        self::assertSame('[EMAIL]', $result['email']);
        self::assertSame(5000000, $result['budget']);   // numeric untouched
        self::assertSame(3, $result['count']);           // numeric untouched
    }

    public function testMaskJsonHandlesNestedArrays(): void
    {
        $input = json_encode(['rows' => [['contact' => 'a@b.com'], ['contact' => 'c@d.com']]]);

        $result = json_decode($this->service->maskJson($input), true);

        self::assertSame('[EMAIL]', $result['rows'][0]['contact']);
        self::assertSame('[EMAIL]', $result['rows'][1]['contact']);
    }

    public function testMaskJsonFallsBackOnInvalidJson(): void
    {
        $plain = 'call +79991234567 now';

        self::assertSame('call [PHONE] now', $this->service->maskJson($plain));
    }
}
