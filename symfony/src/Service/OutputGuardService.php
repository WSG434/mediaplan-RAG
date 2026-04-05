<?php

declare(strict_types=1);

namespace App\Service;

final class OutputGuardService
{
    public function __construct(
        private readonly PiiMaskingService $pii,
    ) {}

    /**
     * Validate and sanitize LLM output.
     * - Enforces expected JSON schema
     * - Applies PII masking to text fields
     * - Falls back gracefully if LLM returned non-JSON
     */
    public function validate(string $raw): string
    {
        $raw  = trim($raw);
        $data = json_decode($raw, true);

        if (!is_array($data)) {
            // LLM returned plain text — wrap it
            return json_encode([
                'answer'         => $this->pii->mask($raw),
                'metrics'        => [],
                'recommendation' => '',
                'sources'        => [],
            ], JSON_UNESCAPED_UNICODE);
        }

        return json_encode([
            'answer'         => $this->pii->mask((string) ($data['answer'] ?? '')),
            'metrics'        => $this->sanitizeMetrics($data['metrics'] ?? []),
            'recommendation' => $this->pii->mask((string) ($data['recommendation'] ?? '')),
            'sources'        => $this->sanitizeSources($data['sources'] ?? []),
        ], JSON_UNESCAPED_UNICODE);
    }

    private function sanitizeMetrics(mixed $metrics): array
    {
        if (!is_array($metrics)) {
            return [];
        }

        $result = [];
        foreach ($metrics as $metric) {
            if (!is_array($metric)) {
                continue;
            }
            $result[] = [
                'label' => $this->pii->mask((string) ($metric['label'] ?? '')),
                'value' => $this->pii->mask((string) ($metric['value'] ?? '')),
                'trend' => in_array($metric['trend'] ?? '', ['best', 'worst', 'neutral'], true)
                    ? $metric['trend']
                    : 'neutral',
            ];
        }

        return $result;
    }

    private function sanitizeSources(mixed $sources): array
    {
        if (!is_array($sources)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn($s) => is_numeric($s) ? (int) $s : null,
            $sources,
        ), static fn($s) => $s !== null));
    }
}
