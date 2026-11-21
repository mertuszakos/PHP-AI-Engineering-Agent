<?php

namespace App\LLM\Ollama;

use App\LLM\Contracts\EmbeddingProviderInterface;

class OllamaEmbeddingClient implements EmbeddingProviderInterface
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $model = 'qwen3-embedding:0.6b'
    ) {}

    public function embed(string $text): array
    {
        $ch = curl_init($this->baseUrl . '/api/embed');

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode([
                "input" => $text,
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

        $answer = $data['embeddings'][0] ?? null;

        if (!is_array($answer) || empty($answer)) {
            throw new \RuntimeException(
                'Ollama embedding API returned an invalid vector.'
            );
        }

        foreach ($answer as $value) {
            if (!is_int($value) && !is_float($value)) {
                throw new \RuntimeException(
                    'Ollama embedding vector contains non-numeric values.'
                );
            }

            if (!is_finite((float) $value)) {
                throw new \RuntimeException(
                    'Ollama embedding vector contains non-finite values.'
                );
            }
        }

        return $answer;
    }
}
