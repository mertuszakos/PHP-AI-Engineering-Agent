<?php
namespace Tests\Integration\Qdrant;

use App\VectorStore\Qdrant\{QdrantClient, QdrantCollectionManager, QdrantVectorStore};
use App\VectorStore\PointIdGenerator;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('integration')]
final class QdrantIntegrationTest extends TestCase
{
    public function testCollectionLifecycleAndUpsert(): void
    {
        $client = new QdrantClient('http://qdrant:6333');
        $manager = new QdrantCollectionManager($client);
        $collection = 'integration_test_' . bin2hex(random_bytes(16));
        self::assertFalse($manager->exists($collection));
        $manager->create($collection, 3);
        try {
            $manager->ensureCollection($collection, 3);
            self::assertTrue($manager->exists($collection));
            $store = new QdrantVectorStore($client, $collection, new PointIdGenerator());
            $a = ['file' => 'Auth.php', 'symbol' => 'Auth::login', 'type' => 'method', 'content' => 'old', 'vector' => [1, 0, 0]];
            $b = [...$a, 'symbol' => 'Auth::logout', 'vector' => [0, 1, 0]];
            $store->add([$a, $b]);
            $this->assertPointCount($client, $collection, 2);
            $hits = $store->search([1, 0, 0], 2);
            self::assertCount(2, $hits);
            self::assertSame('Auth::login', $hits[0]['symbol']);
            self::assertEqualsWithDelta(1.0, $hits[0]['similarity'], 0.00001);
            self::assertArrayNotHasKey('vector', $hits[0]);
            $store->add([[...$a, 'content' => 'new', 'vector' => [0, 0, 1]]]);
            $this->assertPointCount($client, $collection, 2);
            $hits = $store->search([0, 0, 1], 1);
            self::assertCount(1, $hits);
            self::assertSame('Auth::login', $hits[0]['symbol']);
            self::assertSame('new', $hits[0]['content']);
            self::assertEqualsWithDelta(1.0, $hits[0]['similarity'], 0.00001);
            $store->add([[...$a, 'symbol' => 'Auth::reset']]);
            $this->assertPointCount($client, $collection, 3);
            try {
                $store->search([1, 0]);
                self::fail('Expected Qdrant to reject an invalid query dimension.');
            } catch (\RuntimeException $exception) {
                self::assertStringContainsString('Qdrant API HTTP 400:', $exception->getMessage());
            }
        } finally {
            $client->request('DELETE', '/collections/' . rawurlencode($collection));
        }
        self::assertFalse($manager->exists($collection));
    }

    private function assertPointCount(QdrantClient $client, string $collection, int $expected): void
    {
        $response = $client->request('POST', '/collections/' . rawurlencode($collection) . '/points/count', ['exact' => true]);
        self::assertSame($expected, $response['result']['count'] ?? null);
    }
}
