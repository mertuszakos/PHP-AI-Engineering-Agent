<?php

namespace Tests\Search;

use App\LLM\Contracts\EmbeddingProviderInterface;
use App\Search\SemanticSearch;
use App\VectorStore\Contracts\VectorStoreInterface;
use PHPUnit\Framework\TestCase;

class SemanticSearchTest extends TestCase
{
    private function createChunk(string $symbol): array
    {
        return [
            'file' => 'TestService.php',
            'symbol' => $symbol,
            'type' => 'method',
            'content' => "public function {$symbol}(): void {}",
        ];
    }

    public function testSearchDelegatesToVectorStore(): void
    {
        $embeddingClient = $this->createMock(
            EmbeddingProviderInterface::class
        );

        $vectorStore = $this->createMock(
            VectorStoreInterface::class
        );

        $query = 'user authentication';
        $queryVector = [1.0, 0.0];

        $expectedResults = [
            [
                ...$this->createChunk('login'),
                'similarity' => 0.95,
            ],
        ];

        $embeddingClient
            ->expects($this->once())
            ->method('embed')
            ->with($query)
            ->willReturn($queryVector);

        $vectorStore
            ->expects($this->once())
            ->method('search')
            ->with($queryVector, 5)
            ->willReturn($expectedResults);

        $semanticSearch = new SemanticSearch(
            $embeddingClient,
            $vectorStore
        );

        $this->assertSame(
            $expectedResults,
            $semanticSearch->search($query, 5)
        );
    }
}