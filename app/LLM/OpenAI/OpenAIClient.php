<?php

namespace App\LLM\OpenAI;

use App\LLM\Contracts\LLMProviderInterface;

class OpenAIClient implements LLMProviderInterface
{
    public function __construct(private readonly string $apiKey) {}

    public function createResponse(array $payload): array
    {
        $ch = curl_init('https://api.openai.com/v1/responses');

        if ($ch === false) {
            throw new \RuntimeException(
                'Failed to initialize cURL for URL: https://api.openai.com/v1/responses'
            );
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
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

        return $data;
    }
}