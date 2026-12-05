<?php

namespace App\Search;

use App\LLM\Contracts\EmbeddingProviderInterface;

class SemanticSearch
{
    public $index = [];

    public function __construct(
        private readonly EmbeddingProviderInterface $embeddingClient,
        private readonly VectorMath $vectorMath,
        private readonly int $batchSize = 32
    ) {
        if ($this->batchSize < 1) {
            throw new \InvalidArgumentException(
                'Batch size must be greater than zero.'
            );
        }
    }

    public function index(array $chunks): void
    {
        $index = [];
        $batches = array_chunk($chunks, $this->batchSize);

        foreach ($batches as $batch) {
            $embedding = [];

            foreach ($batch as $chunk) {
                $embedding[] = $this->buildEmbeddingText($chunk);
            }

            $vectors = $this->embeddingClient->embedBatch($embedding);

            foreach ($batch as $key => $chunk) {
                $index[] = [
                    ...$chunk,
                    'vector' => $vectors[$key],
                ];
            }
        }

        $this->index = [...$this->index, ...$index];
    }

    public function search(string $query): array
    {
        $queryVector = $this->embeddingClient->embed($query);

        $result = [];

        foreach ($this->index as $value) {
            $record = [
                ...$value,
                'similarity' => $this->vectorMath->cosineSimilarity(
                    $queryVector,
                    $value['vector']
                ),
            ];

            unset($record['vector']);

            $result[] = $record;
        }

        usort($result, function ($a, $b) {
            return $b['similarity'] <=> $a['similarity'];
        });

        return $result;
    }

    private function buildEmbeddingText(array $chunk): string
    {
        return sprintf(
            "File: %s\nSymbol: %s\nType: %s\n\n%s",
            $chunk['file'],
            $chunk['symbol'],
            $chunk['type'],
            $chunk['content']
        );
    }
}
