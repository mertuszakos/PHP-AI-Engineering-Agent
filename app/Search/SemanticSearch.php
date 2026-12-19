<?php

namespace App\Search;

use App\LLM\Contracts\EmbeddingProviderInterface;
use App\VectorStore\Contracts\VectorStoreInterface;

class SemanticSearch
{
    public function __construct(
        private readonly EmbeddingProviderInterface $embeddingClient,
        private readonly VectorStoreInterface $vectorStore
    ) {}

    public function search(string $query, int $limit = 3): array
    {
        $queryVector = $this->embeddingClient->embed($query);

        return $this->vectorStore->search($queryVector, $limit);
    }
}
