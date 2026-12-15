<?php

namespace App\VectorStore\Qdrant;

class QdrantClient
{
    public function __construct(
        private readonly string $baseUrl
    ) {}

    public function request(
        string $method,
        string $endpoint,
        ?array $payload = null
    ): array {
        $url = rtrim($this->baseUrl, '/') . $endpoint;

        $ch = curl_init($url);

        if ($ch === false) {
            throw new \RuntimeException(
                sprintf('Failed to initialize cURL for URL: %s', $url)
            );
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
            ],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
        ]);

        if ($payload !== null) {
            curl_setopt(
                $ch,
                CURLOPT_POSTFIELDS,
                json_encode($payload, JSON_THROW_ON_ERROR)
            );
        }

        $response = curl_exec($ch);

        if ($response === false) {
            $error = curl_error($ch);

            throw new \RuntimeException($error);
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new \RuntimeException(
                "Qdrant API HTTP {$httpCode}: {$response}"
            );
        }

        $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($data)) {
            throw new \RuntimeException(
                'Qdrant API returned an invalid response.'
            );
        }

        return $data;
    }
}