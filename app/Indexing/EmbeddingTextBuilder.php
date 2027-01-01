<?php

namespace App\Indexing;

class EmbeddingTextBuilder
{
    public function build(array $chunk): string
    {
        return sprintf(
            "File: %s\nSymbol: %s\nType: %s\n\n%s",
            $chunk['file'],
            $chunk['symbol'],
            $chunk['type'],
            $chunk['content']
        );
    }
}