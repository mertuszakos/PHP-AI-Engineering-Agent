<?php

namespace App\VectorStore\Qdrant;

use App\VectorStore\Contracts\VectorStoreInterface;

class QdrantVectorStore implements VectorStoreInterface
{
    public function __construct(
        private readonly QdrantClient $client,
        private readonly string $collection,
        private readonly PointIdGenerator $pointIdGenerator
    ) {}

    public function add(array $records): void
    {
        if (empty($records)) {
            return;
        }

        $points = [];
        
        foreach ($records as $record) {
            $uuid = $this->pointIdGenerator->generate($record);

            if (
                !array_key_exists('vector', $record)
                || !is_array($record['vector'])
                || !array_is_list($record['vector'])
                || $record['vector'] === []
            ) {
                throw new \InvalidArgumentException('Invalid vector.');
            }

            foreach ($record['vector'] as $value) {
                if ((!is_int($value) && !is_float($value)) || !is_finite($value)) {
                    throw new \InvalidArgumentException('Invalid vector.');
                }
            }

            $vector = $record['vector'];

            $payload = array_diff_key($record, ['vector' => null]);

            $points[] = [
                "id" => $uuid,
                "vector" => $vector,
                "payload" => $payload,
            ];
        }

        $result = $this->client->request(
            'PUT',
            '/collections/' . $this->collection . '/points?wait=true',
            [
                'points' => $points,
            ]
        );

        if (($result['result']['status'] ?? null) !== 'completed') {
            throw new \RuntimeException(
                'Qdrant upsert operation did not complete successfully.'
            );
        }
    }

    public function search(array $queryVector, int $limit = 3): array
    {
        if ($limit < 1) {
            throw new \InvalidArgumentException(
                'Limit must be greater than zero.'
            );
        }

        $result = $this->client->request(
            'POST',
            '/collections/' . $this->collection . '/points/query',
            [
                'query' => $queryVector,
                'limit' => $limit,
                'with_payload' => true,
                'with_vector' => false,
            ]
        );

        $points = $result['result']['points'] ?? null;

        if (!is_array($points) || !array_is_list($points)) {
            throw new \RuntimeException(
                'Qdrant API returned an invalid points list.'
            );
        }

        return array_map(
            static function (mixed $point): array {
                if (!is_array($point)) {
                    throw new \RuntimeException(
                        'Qdrant API returned an invalid point.'
                    );
                }

                $payload = $point['payload'] ?? null;

                if (!is_array($payload)) {
                    throw new \RuntimeException(
                        'Qdrant API returned an invalid payload.'
                    );
                }

                $score = $point['score'] ?? null;

                if (
                    (!is_int($score) && !is_float($score))
                    || !is_finite((float) $score)
                ) {
                    throw new \RuntimeException(
                        'Qdrant API returned an invalid score.'
                    );
                }

                return [
                    ...$payload,
                    'similarity' => (float) $score,
                ];
            },
            $points
        );
    }
}
