<?php

namespace App\VectorStore;

use App\Search\VectorMath;
use App\VectorStore\Contracts\VectorStoreInterface;

class InMemoryVectorStore implements VectorStoreInterface
{
    private array $index = [];

    public function __construct(
        private readonly VectorMath $vectorMath
    ) {}

    public function add(array $records): void
    {
        $this->index = [...$this->index, ...$records];
    }

    public function search(array $queryVector, int $limit = 3): array
    {
        if ($limit < 1) {
            throw new \InvalidArgumentException(
                'Limit must be greater than zero.'
            );
        }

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

        return array_slice($result, 0, $limit);
    }
}