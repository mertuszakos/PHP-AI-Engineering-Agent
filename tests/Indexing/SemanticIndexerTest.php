<?php

namespace Tests\Indexing;

use App\LLM\Contracts\EmbeddingProviderInterface;
use App\Indexing\SemanticIndexer;
use App\VectorStore\Contracts\VectorStoreInterface;
use PHPUnit\Framework\TestCase;

class SemanticIndexerTest extends TestCase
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

        $semanticIndexer = new SemanticIndexer(
            $embeddingClient,
            $vectorStore,
            2
        );

        $semanticIndexer->index($chunks);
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

        $semanticIndexer = new SemanticIndexer(
            $embeddingClient,
            $vectorStore,
            1
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Embedding failed.');

        $semanticIndexer->index([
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

        $semanticIndexer = new SemanticIndexer(
            $embeddingClient,
            $vectorStore
        );

        $semanticIndexer->index([]);
    }

    public function testInvalidBatchSize(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SemanticIndexer(
            $this->createStub(EmbeddingProviderInterface::class),
            $this->createStub(VectorStoreInterface::class),
            0
        );
    }
}