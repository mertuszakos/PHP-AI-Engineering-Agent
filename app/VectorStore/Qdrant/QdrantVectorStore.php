<?php

namespace App\VectorStore\Qdrant;

use App\VectorStore\Contracts\IncrementalVectorStoreInterface;
use App\VectorStore\PointIdGenerator;
use Ramsey\Uuid\Uuid;

class QdrantVectorStore implements IncrementalVectorStoreInterface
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

    public function getIndexedMetadata(): array
    {
        $metadata = [];
        $offset = null;
        $seenOffsets = [];

        do {
            $body = [
                'limit' => 100,
                'with_payload' => [
                    'content_hash',
                    'start_line',
                    'end_line',
                ],
                'with_vector' => false,
            ];

            if ($offset !== null) {
                $body['offset'] = $offset;
            }

            $result = $this->client->request(
                'POST',
                '/collections/' . $this->collection . '/points/scroll',
                $body
            );

            $scrollResult = $result['result'] ?? null;

            if (!is_array($scrollResult)) {
                throw new \RuntimeException(
                    'Qdrant API returned an invalid scroll result.'
                );
            }

            if (!array_key_exists('next_page_offset', $scrollResult)) {
                throw new \RuntimeException(
                    'Qdrant API response is missing next_page_offset.'
                );
            }

            $nextPageOffset = $scrollResult['next_page_offset'];

            if (
                $nextPageOffset !== null
                && (
                    !is_string($nextPageOffset)
                    || !Uuid::isValid($nextPageOffset)
                )
            ) {
                throw new \RuntimeException(
                    'Qdrant API returned an invalid next_page_offset.'
                );
            }

            if ($nextPageOffset !== null) {
                if (isset($seenOffsets[$nextPageOffset])) {
                    throw new \RuntimeException(
                        'Qdrant API returned a duplicate pagination cursor.'
                    );
                }

                $seenOffsets[$nextPageOffset] = true;
            }

            $points = $scrollResult['points'] ?? null;

            if (!is_array($points) || !array_is_list($points)) {
                throw new \RuntimeException(
                    'Qdrant API returned an invalid points list.'
                );
            }

            foreach ($points as $point) {
                if (!is_array($point)) {
                    throw new \RuntimeException(
                        'Qdrant API returned an invalid point.'
                    );
                }

                $id = $point['id'] ?? null;

                if (!is_string($id) || !Uuid::isValid($id)) {
                    throw new \RuntimeException(
                        'Qdrant API returned an invalid point ID.'
                    );
                }

                $payload = $point['payload'] ?? null;

                if (!is_array($payload)) {
                    throw new \RuntimeException(
                        'Qdrant API returned an invalid payload.'
                    );
                }

                $contentHash = $payload['content_hash'] ?? null;
                if ($contentHash !== null && !is_string($contentHash)) {
                    throw new \RuntimeException(
                        'Qdrant API returned an invalid content_hash metadata type.'
                    );
                }

                $startLine = $payload['start_line'] ?? null;
                if ($startLine !== null && !is_int($startLine)) {
                    throw new \RuntimeException(
                        'Qdrant API returned an invalid start_line metadata type.'
                    );
                }

                $endLine = $payload['end_line'] ?? null;
                if ($endLine !== null && !is_int($endLine)) {
                    throw new \RuntimeException(
                        'Qdrant API returned an invalid end_line metadata type.'
                    );
                }

                if (isset($metadata[$id])) {
                    throw new \RuntimeException(
                        'Qdrant API returned a duplicate point ID.'
                    );
                }

                $metadata[$id] = [
                    'content_hash' => $contentHash,
                    'start_line' => $startLine,
                    'end_line' => $endLine,
                ];
            }

            $offset = $nextPageOffset;
        } while ($offset !== null);

        return $metadata;
    }
}
