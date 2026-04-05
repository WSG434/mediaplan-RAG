<?php

declare(strict_types=1);

namespace App\Service;

final class PiiMaskingService
{
    private const array PATTERNS = [
        // Email: user@domain.tld
        '[EMAIL]'    => '/[\w.+\-]+@[\w\-]+\.[\w.]+/u',

        // Phone RU: requires country code +7 or 8, then 10 digits in various formats
        // Matches: +7 (999) 123-45-67 | +79991234567 | 8 999 123 45 67
        '[PHONE]'    => '/(?:\+7|8)[\s\-]?\(?\d{3}\)?[\s\-]?\d{3}[\s\-]?\d{2}[\s\-]?\d{2}\b/',

        // Bank card: 4 groups of 4 digits WITH separators (space or dash required)
        // Avoids matching plain large numbers like budgets
        '[CARD]'     => '/\b\d{4}[\s\-]\d{4}[\s\-]\d{4}[\s\-]\d{4}\b/',

        // Passport RU: 4 digits, mandatory space, 6 digits
        '[PASSPORT]' => '/\b\d{4} \d{6}\b/',
    ];

    public function mask(string $text): string
    {
        foreach (self::PATTERNS as $replacement => $pattern) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return $text;
    }

    public function maskJson(string $json): string
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return $this->mask($json);
        }

        array_walk_recursive($data, function (mixed &$value): void {
            if (is_string($value)) {
                $value = $this->mask($value);
            }
        });

        return json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}
