<?php

namespace App\LLM\OpenAI;

use App\LLM\Contracts\EmbeddingProviderInterface;
use App\LLM\Validation\EmbeddingVectorValidator;

class OpenAIEmbeddingClient implements EmbeddingProviderInterface
{
    public function __construct(
        private readonly EmbeddingVectorValidator $validator,
        private readonly string $apiKey
    ) {}

    public function embed(string $text): array
    {
        return $this->embedBatch([$text])[0];
    }

    public function embedBatch(array $texts): array
    {
        if ($texts === []) {
            return [];
        }

        $ch = curl_init('https://api.openai.com/v1/embeddings');

        if ($ch === false) {
            throw new \RuntimeException(
                'Failed to initialize cURL for URL: https://api.openai.com/v1/embeddings'
            );
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode([
                "input" => $texts,
                "model" => "text-embedding-3-small"
            ], JSON_THROW_ON_ERROR),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
        ]);

        $response = curl_exec($ch);

        if ($response === false) {
            throw new \RuntimeException(curl_error($ch));
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($httpCode !== 200) {
            throw new \RuntimeException(
                'OpenAI API error: ' . $response
            );
        }

        $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($data)) {
            throw new \RuntimeException(
                'OpenAI API returned an invalid response.'
            );
        }

        $answer = $data['data'] ?? null;

        if (!is_array($answer)) {
            throw new \RuntimeException(
                'OpenAI embedding API returned invalid data.'
            );
        }

        $vectors = [];

        foreach ($answer as $value) {
            if (!is_array($value)) {
                throw new \RuntimeException(
                    'OpenAI embedding API returned an invalid record.'
                );
            }

            $index = $value['index'] ?? null;

            if (
                !is_int($index)
                || $index < 0
                || $index >= count($texts)
                || array_key_exists($index, $vectors)
            ) {
                throw new \RuntimeException(
                    'OpenAI embedding API returned an invalid index.'
                );
            }

            $vectors[$index] = $value['embedding'] ?? null;
        }

        ksort($vectors);

        $this->validator->validateBatch(
            $vectors,
            count($texts)
        );

        return $vectors;
    }
}
