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

    public function testIndexProcessesChunksInBatches(): void
    {
        $embeddingClient = $this->createMock(
            EmbeddingProviderInterface::class
        );

        $vectorStore = $this->createMock(
            VectorStoreInterface::class
        );

        $chunks = [
            $this->createChunk('first'),
            $this->createChunk('second'),
            $this->createChunk('third'),
        ];

        $expectedBatches = [
            [
                "File: TestService.php\nSymbol: first\nType: method\n\n"
                . "public function first(): void {}",

                "File: TestService.php\nSymbol: second\nType: method\n\n"
                . "public function second(): void {}",
            ],
            [
                "File: TestService.php\nSymbol: third\nType: method\n\n"
                . "public function third(): void {}",
            ],
        ];

        $batchVectors = [
            [[1.0, 0.0], [0.0, 1.0]],
            [[0.5, 0.5]],
        ];

        $callIndex = 0;

        $embeddingClient
            ->expects($this->exactly(2))
            ->method('embedBatch')
            ->willReturnCallback(
                function (array $texts) use (
                    &$callIndex,
                    $expectedBatches,
                    $batchVectors
                ): array {
                    $this->assertSame(
                        $expectedBatches[$callIndex],
                        $texts
                    );

                    return $batchVectors[$callIndex++];
                }
            );

        $vectorStore
            ->expects($this->once())
            ->method('add')
            ->with([
                [...$chunks[0], 'vector' => [1.0, 0.0]],
                [...$chunks[1], 'vector' => [0.0, 1.0]],
                [...$chunks[2], 'vector' => [0.5, 0.5]],
            ]);

        $semanticSearch = new SemanticSearch(
            $embeddingClient,
            $vectorStore,
            2
        );

        $semanticSearch->index($chunks);
    }

    public function testIndexIsAtomicWhenEmbeddingFails(): void
    {
        $embeddingClient = $this->createMock(
            EmbeddingProviderInterface::class
        );

        $vectorStore = $this->createMock(
            VectorStoreInterface::class
        );

        $callIndex = 0;

        $embeddingClient
            ->expects($this->exactly(2))
            ->method('embedBatch')
            ->willReturnCallback(
                function (array $texts) use (&$callIndex): array {
                    if ($callIndex++ === 0) {
                        return [[1.0, 0.0]];
                    }

                    throw new \RuntimeException('Embedding failed.');
                }
            );

        $vectorStore
            ->expects($this->never())
            ->method('add');

        $semanticSearch = new SemanticSearch(
            $embeddingClient,
            $vectorStore,
            1
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Embedding failed.');

        $semanticSearch->index([
            $this->createChunk('first'),
            $this->createChunk('second'),
        ]);
    }

    public function testIndexWithEmptyChunks(): void
    {
        $embeddingClient = $this->createMock(
            EmbeddingProviderInterface::class
        );

        $vectorStore = $this->createMock(
            VectorStoreInterface::class
        );

        $embeddingClient
            ->expects($this->never())
            ->method('embedBatch');

        $vectorStore
            ->expects($this->once())
            ->method('add')
            ->with([]);

        $semanticSearch = new SemanticSearch(
            $embeddingClient,
            $vectorStore
        );

        $semanticSearch->index([]);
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

    public function testInvalidBatchSize(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SemanticSearch(
            $this->createStub(EmbeddingProviderInterface::class),
            $this->createStub(VectorStoreInterface::class),
            0
        );
    }
}