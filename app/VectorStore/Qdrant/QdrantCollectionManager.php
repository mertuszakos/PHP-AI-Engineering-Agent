<?php

namespace App\VectorStore\Qdrant;

class QdrantCollectionManager
{
    public function __construct(
        private readonly QdrantClient $client
    ) {}

    public function exists(string $collection): bool
    {
        $this->validateCollectionName($collection);

        $result = $this->client->request(
            'GET',
            '/collections/' . rawurlencode($collection) . '/exists'
        );

        $exists = $result['result']['exists'] ?? null;

        if (!is_bool($exists)) {
            throw new \RuntimeException(
                'Qdrant returned an invalid collection existence response.'
            );
        }

        return $exists;
    }

    public function create(
        string $collection,
        int $dimensions,
        string $distance = 'Cosine'
    ): void {
        $this->dataCheck($collection, $dimensions, $distance);

        $result = $this->client->request(
            'PUT',
            '/collections/' . rawurlencode($collection),
            [
                'vectors' => [
                    "size" => $dimensions,
                    "distance" => $distance,
                ],
            ]
        );

        if (!isset($result['result']) || $result['result'] !== true) {
            throw new \RuntimeException(
                'Qdrant invalid result'
            );
        }
    }

    public function getInfo(string $collection): array
    {
        $this->validateCollectionName($collection);

        $result = $this->client->request(
            'GET',
            '/collections/' . rawurlencode($collection)
        );

        $info = $result['result'] ?? null;

        if (!is_array($info)) {
            throw new \RuntimeException(
                'Qdrant returned invalid collection information.'
            );
        }

        return $info;
    }

    public function ensureCollection(
        string $collection,
        int $dimensions,
        string $distance = 'Cosine'
    ): void {
        $this->dataCheck($collection, $dimensions, $distance);

        if ($this->exists($collection)) {
            $this->validateCollection(
                $collection,
                $dimensions,
                $distance
            );
        } else {
            $this->create($collection, $dimensions, $distance);
        }
    }

    public function validateCollection(
        string $collection,
        int $dimensions,
        string $distance = 'Cosine'
    ): void {
        $this->dataCheck($collection, $dimensions, $distance);

        $collectionInfo = $this->getInfo($collection);

        $collectionSize = $collectionInfo['config']['params']['vectors']['size'] ?? null;
        $collectionDistance = $collectionInfo['config']['params']['vectors']['distance'] ?? null;
        
        if ($collectionSize !== $dimensions) {
            throw new \RuntimeException(
                'Qdrant invalid dimensions'
            );
        }

        if ($collectionDistance !== $distance) {
            throw new \RuntimeException(
                'Qdrant invalid distance'
            );
        }
    }

    private function dataCheck(
        string $collection,
        int $dimensions,
        string $distance
    ): void {
        $this->validateCollectionName($collection);

        if ($dimensions < 1) {
            throw new \InvalidArgumentException(
                'Vector dimensions must be greater than zero.'
            );
        }

        if (!in_array($distance, ['Cosine', 'Euclid', 'Dot', 'Manhattan'], true)) {
            throw new \InvalidArgumentException(
                'Vector distance type is wrong.'
            );
        }
    }

    private function validateCollectionName(string $collection): void
    {
        if (trim($collection) === '') {
            throw new \InvalidArgumentException(
                'Collection name cannot be empty.'
            );
        }
    }
}
