<?php

namespace App\Search;

use App\LLM\Contracts\EmbeddingProviderInterface;
use App\VectorStore\Contracts\VectorStoreInterface;

class SemanticSearch
{
    public function __construct(
        private readonly EmbeddingProviderInterface $embeddingClient,
        private readonly VectorStoreInterface $vectorStore,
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

        $this->vectorStore->add($index);
    }

    public function search(string $query, int $limit = 3): array
    {
        $queryVector = $this->embeddingClient->embed($query);

        return $this->vectorStore->search($queryVector, $limit);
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
