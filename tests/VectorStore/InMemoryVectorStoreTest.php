<?php

namespace Tests\VectorStore;

use App\Search\VectorMath;
use App\VectorStore\InMemoryVectorStore;
use PHPUnit\Framework\TestCase;

class InMemoryVectorStoreTest extends TestCase
{
    private InMemoryVectorStore $vectorStore;

    protected function setUp(): void
    {
        $this->vectorStore = new InMemoryVectorStore(
            new VectorMath()
        );
    }

    public function testSearchReturnsResultsOrderedBySimilarity(): void
    {
        $this->vectorStore->add([
            [
                'symbol' => 'opposite',
                'vector' => [-1.0, 0.0],
            ],
            [
                'symbol' => 'identical',
                'vector' => [1.0, 0.0],
            ],
            [
                'symbol' => 'orthogonal',
                'vector' => [0.0, 1.0],
            ],
        ]);

        $results = $this->vectorStore->search([1.0, 0.0]);

        $this->assertSame(
            ['identical', 'orthogonal', 'opposite'],
            array_column($results, 'symbol')
        );

        $this->assertEqualsWithDelta(
            1.0,
            $results[0]['similarity'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            0.0,
            $results[1]['similarity'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            -1.0,
            $results[2]['similarity'],
            0.000001
        );
    }

    public function testSearchRespectsLimit(): void
    {
        $this->vectorStore->add([
            [
                'symbol' => 'opposite',
                'vector' => [-1.0, 0.0],
            ],
            [
                'symbol' => 'identical',
                'vector' => [1.0, 0.0],
            ],
            [
                'symbol' => 'orthogonal',
                'vector' => [0.0, 1.0],
            ],
        ]);

        $results = $this->vectorStore->search(
            [1.0, 0.0],
            2
        );

        $this->assertCount(2, $results);

        $this->assertSame(
            ['identical', 'orthogonal'],
            array_column($results, 'symbol')
        );
    }

    public function testSearchPreservesMetadataWithoutVector(): void
    {
        $metadata = [
            'file' => 'AuthService.php',
            'symbol' => 'login',
            'type' => 'method',
            'content' => 'return true;',
            'startLine' => 5,
            'endLine' => 8,
        ];

        $this->vectorStore->add([
            [
                ...$metadata,
                'vector' => [1.0, 0.0],
            ],
        ]);

        $results = $this->vectorStore->search([1.0, 0.0]);

        $this->assertCount(1, $results);
        $this->assertArrayNotHasKey('vector', $results[0]);

        $this->assertEquals(
            [...$metadata, 'similarity' => 1.0],
            $results[0]
        );
    }

    public function testAddAppendsRecords(): void
    {
        $this->vectorStore->add([
            [
                'symbol' => 'first',
                'vector' => [1.0, 0.0],
            ],
        ]);

        $this->vectorStore->add([
            [
                'symbol' => 'second',
                'vector' => [0.0, 1.0],
            ],
        ]);

        $results = $this->vectorStore->search([1.0, 0.0]);

        $this->assertCount(2, $results);

        $this->assertSame(
            ['first', 'second'],
            array_column($results, 'symbol')
        );
    }

    public function testSearchWithEmptyIndex(): void
    {
        $this->assertSame(
            [],
            $this->vectorStore->search([1.0, 0.0])
        );
    }

    public function testInvalidSearchLimit(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->vectorStore->search([1.0, 0.0], 0);
    }
}