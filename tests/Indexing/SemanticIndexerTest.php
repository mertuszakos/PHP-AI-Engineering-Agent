<?php

namespace Tests\Indexing;

use App\LLM\Contracts\EmbeddingProviderInterface;
use App\Indexing\SemanticIndexer;
use App\VectorStore\Contracts\VectorStoreInterface;
use PHPUnit\Framework\TestCase;
use App\Indexing\EmbeddingTextBuilder;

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
        $embeddingTextBuilder = new EmbeddingTextBuilder();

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
                [
                    ...$chunks[0],
                    'content_hash' => hash('sha256', $expectedBatches[0][0]),
                    'vector' => [1.0, 0.0],
                ],
                [
                    ...$chunks[1],
                    'content_hash' => hash('sha256', $expectedBatches[0][1]),
                    'vector' => [0.0, 1.0],
                ],
                [
                    ...$chunks[2],
                    'content_hash' => hash('sha256', $expectedBatches[1][0]),
                    'vector' => [0.5, 0.5],
                ],
            ]);

        $semanticIndexer = new SemanticIndexer(
            $embeddingClient,
            $vectorStore,
            $embeddingTextBuilder,
            2
        );

        $semanticIndexer->index($chunks);
    }

    public function testIndexIsAtomicWhenEmbeddingFails(): void
    {
        $embeddingTextBuilder = new EmbeddingTextBuilder();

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
            $embeddingTextBuilder,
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
        $embeddingTextBuilder = new EmbeddingTextBuilder();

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
            $vectorStore,
            $embeddingTextBuilder
        );

        $semanticIndexer->index([]);
    }

    public function testInvalidBatchSize(): void
    {
        $embeddingTextBuilder = new EmbeddingTextBuilder();

        $this->expectException(\InvalidArgumentException::class);

        new SemanticIndexer(
            $this->createStub(EmbeddingProviderInterface::class),
            $this->createStub(VectorStoreInterface::class),
            $embeddingTextBuilder,
            0
        );
    }
    private function indexAndGetHashes(array $chunks): array
    {
        $embeddingTextBuilder = new EmbeddingTextBuilder();

        $embeddingClient = $this->createStub(EmbeddingProviderInterface::class);
        $embeddingClient->method('embedBatch')->willReturnCallback(
            static fn (array $texts): array => array_fill(0, count($texts), [1.0, 0.0])
        );

        $hashes = [];
        $vectorStore = $this->createMock(VectorStoreInterface::class);
        $vectorStore->expects($this->once())->method('add')->willReturnCallback(
            static function (array $records) use (&$hashes): void {
                $hashes = array_column($records, 'content_hash');
            }
        );

        (new SemanticIndexer($embeddingClient, $vectorStore, $embeddingTextBuilder))->index($chunks);
        self::assertCount(count($chunks), $hashes);

        return $hashes;
    }

    public function testIdenticalEmbeddingTextProducesIdenticalHash(): void
    {
        $chunk = $this->createChunk('first');
        [$first] = $this->indexAndGetHashes([$chunk]);
        [$second] = $this->indexAndGetHashes([$chunk]);

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $first);
        self::assertSame($first, $second);
    }

    public function testContentChangeProducesDifferentHash(): void
    {
        $chunk = $this->createChunk('first');
        [$original, $modified] = $this->indexAndGetHashes([
            $chunk,
            [...$chunk, 'content' => 'public function first(): void { echo 1; }'],
        ]);

        self::assertNotSame($original, $modified);
    }

    public function testIdentityChangesProduceDifferentHashes(): void
    {
        $chunk = $this->createChunk('first');
        [$original, $fileChanged, $symbolChanged, $typeChanged] = $this->indexAndGetHashes([
            $chunk,
            [...$chunk, 'file' => 'OtherService.php'],
            [...$chunk, 'symbol' => 'second'],
            [...$chunk, 'type' => 'function'],
        ]);

        self::assertNotSame($original, $fileChanged);
        self::assertNotSame($original, $symbolChanged);
        self::assertNotSame($original, $typeChanged);
    }

    public function testLineNumberChangesPreserveHash(): void
    {
        $chunk = $this->createChunk('first');
        [$original, $modified] = $this->indexAndGetHashes([
            [...$chunk, 'start_line' => 5, 'end_line' => 8],
            [...$chunk, 'start_line' => 25, 'end_line' => 28],
        ]);

        self::assertSame($original, $modified);
    }
}
