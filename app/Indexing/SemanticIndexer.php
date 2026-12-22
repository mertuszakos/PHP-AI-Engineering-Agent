<?php

namespace App\Indexing;

use App\LLM\Contracts\EmbeddingProviderInterface;
use App\VectorStore\Contracts\VectorStoreInterface;

class SemanticIndexer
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
            $texts = [];
            $hashes = [];

            foreach ($batch as $key => $chunk) {
                $text = $this->buildEmbeddingText($chunk);
                $texts[$key] = $text;
                $hashes[$key] = hash('sha256', $text);
            }

            $vectors = $this->embeddingClient->embedBatch($texts);

            foreach ($batch as $key => $chunk) {
                $index[] = [
                    ...$chunk,
                    'content_hash' => $hashes[$key],
                    'vector' => $vectors[$key],
                ];
            }
        }

        $this->vectorStore->add($index);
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