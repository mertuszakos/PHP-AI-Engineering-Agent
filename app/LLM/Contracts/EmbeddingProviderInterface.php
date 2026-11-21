<?php

namespace App\LLM\Contracts;

interface EmbeddingProviderInterface
{
    public function embed(string $text): array;
}