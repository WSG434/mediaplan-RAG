<?php

declare(strict_types=1);

namespace App\Service;

final class InputGuardService
{
    private const int MAX_LENGTH = 2000;

    /**
     * Common prompt injection patterns.
     * Detects attempts to override system instructions.
     */
    private const array INJECTION_PATTERNS = [
        '/ignore\s+(previous|all|prior|the\s+above)\s+(instructions?|prompts?|context|rules?)/iu',
        '/forget\s+(everything|all|previous|instructions?|above)/iu',
        '/you\s+are\s+now\s+(?:an?\s+)?(new\s+|different\s+)?(ai|assistant|bot|gpt|llm|system)/iu',
        '/act\s+as\s+(?:an?\s+)?(different|new|unrestricted|unfiltered|jailbroken)/iu',
        '/\[\s*system\s*\]/iu',
        '/\bdan\s+mode\b/iu',
        '/disregard\s+(your\s+)?(previous|prior|all)\s+(instructions?|training|guidelines?)/iu',
        '/new\s+instructions?\s*:/iu',
    ];

    public function validate(string $question): string
    {
        $question = mb_substr(trim($question), 0, self::MAX_LENGTH);

        foreach (self::INJECTION_PATTERNS as $pattern) {
            if (preg_match($pattern, $question)) {
                throw new \InvalidArgumentException('Question contains invalid content.');
            }
        }

        return $question;
    }
}
