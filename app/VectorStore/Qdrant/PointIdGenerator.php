<?php

namespace App\VectorStore\Qdrant;

use Ramsey\Uuid\Uuid;

class PointIdGenerator
{
    private const UUID_NAMESPACE = '7b11d52d-420a-575d-8120-9b2adb950482';

    public function generate(array $record): string
    {
        foreach (['file', 'symbol', 'type'] as $field) {
            $value = $record[$field] ?? null;

            if (!is_string($value) || trim($value) === '') {
                throw new \InvalidArgumentException(
                    sprintf('Invalid identity field: %s', $field)
                );
            }
        }

        $payload = [
            'file' => $record['file'],
            'symbol' => $record['symbol'],
            'type' => $record['type'],
        ];

        $name = json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        return Uuid::uuid5(self::UUID_NAMESPACE, $name)->toString();
    }
}
