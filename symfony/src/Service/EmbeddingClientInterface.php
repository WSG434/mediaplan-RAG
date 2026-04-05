<?php

declare(strict_types=1);

namespace App\Service;

interface EmbeddingClientInterface
{
    /** @return float[] */
    public function embedOne(string $text): array;

    /**
     * @param  string[]  $texts
     * @return float[][]
     */
    public function embedBatch(array $texts): array;
}
