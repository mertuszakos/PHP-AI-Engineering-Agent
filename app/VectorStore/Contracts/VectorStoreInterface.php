<?php

namespace App\VectorStore\Contracts;

interface VectorStoreInterface
{
    /**
     * Atomically adds records to the vector store.
     *
     * @param list<array<string, mixed>> $records
     */
    public function add(array $records): void;

    /**
     * Returns the most relevant records ordered by descending similarity.
     *
     * @param list<float> $queryVector
     * @param positive-int $limit
     * @return list<array<string, mixed>>
     */
    public function search(array $queryVector, int $limit = 3): array;
}