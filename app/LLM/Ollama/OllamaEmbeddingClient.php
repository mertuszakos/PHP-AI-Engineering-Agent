<?php

namespace App\LLM\Ollama;

use App\LLM\Contracts\EmbeddingProviderInterface;
use App\LLM\Validation\EmbeddingVectorValidator;

class OllamaEmbeddingClient implements EmbeddingProviderInterface
{
    public function __construct(
        private readonly EmbeddingVectorValidator $validator,
        private readonly string $baseUrl,
        private readonly string $model = 'qwen3-embedding:0.6b'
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

        $ch = curl_init($this->baseUrl . '/api/embed');

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode([
                "input" => $texts,
                "model" => $this->model
            ]),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
        ]);

        $response = curl_exec($ch);

        if ($response === false) {
            throw new \RuntimeException(curl_error($ch));
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        $data = json_decode($response, true);

        if ($httpCode !== 200) {
            throw new \RuntimeException(
                'Ollama model error: ' . $response
            );
        }

        $answer = $data['embeddings'] ?? null;

        $this->validator->validateBatch(
            $answer,
            count($texts)
        );

        return $answer;
    }
}
