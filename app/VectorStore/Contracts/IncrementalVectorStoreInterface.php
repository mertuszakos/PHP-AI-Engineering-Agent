<?php

namespace App\VectorStore\Contracts;

interface IncrementalVectorStoreInterface extends VectorStoreInterface
{
    /**
     * Returns indexed metadata keyed by point ID.
     *
     * @return array<string, array{
     *     content_hash: string|null,
     *     start_line: int|null,
     *     end_line: int|null
     * }>
     */
    public function getIndexedMetadata(): array;
}
