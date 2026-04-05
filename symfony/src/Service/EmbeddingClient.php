<?php

declare(strict_types=1);

namespace App\Service;

use OpenAI\Client;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class EmbeddingClient implements EmbeddingClientInterface
{
    private const int BATCH_SIZE = 20;

    private ?Client $client = null;

    public function __construct(
        #[Autowire(env: 'OPENAI_API_KEY')]
        private readonly string $apiKey,
        #[Autowire(env: 'OPENAI_BASE_URL')]
        private readonly string $baseUrl,
        #[Autowire(env: 'OPENAI_EMBEDDING_MODEL')]
        private readonly string $model,
    ) {}

    /**
     * Embed a single text. Returns a float[1536] vector.
     *
     * @return float[]
     */
    public function embedOne(string $text): array
    {
        $response = $this->client()->embeddings()->create([
            'model' => $this->model,
            'input' => [$text],
        ]);

        return $response->embeddings[0]->embedding;
    }

    /**
     * Embed multiple texts in batches of 20.
     * Returns vectors in the same order as input.
     *
     * @param  string[]   $texts
     * @return float[][]
     */
    public function embedBatch(array $texts): array
    {
        $results = [];

        foreach (array_chunk($texts, self::BATCH_SIZE) as $batch) {
            $response = $this->client()->embeddings()->create([
                'model' => $this->model,
                'input' => $batch,
            ]);

            foreach ($response->embeddings as $embedding) {
                $results[] = $embedding->embedding;
            }
        }

        return $results;
    }

    private function client(): Client
    {
        return $this->client ??= \OpenAI::factory()
            ->withApiKey($this->apiKey)
            ->withBaseUri($this->baseUrl)
            ->make();
    }
}
