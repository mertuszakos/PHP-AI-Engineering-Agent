<?php
namespace Tests\VectorStore\Qdrant;

use App\VectorStore\Qdrant\{QdrantClient, QdrantVectorStore, PointIdGenerator};
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class QdrantVectorStoreTest extends TestCase
{
    private const RECORD = ['file' => 'Auth.php', 'symbol' => 'Auth::login', 'type' => 'method', 'content' => 'return true;', 'vector' => [1, 0, 0]];

    private function store(QdrantClient $client): QdrantVectorStore
    {
        return new QdrantVectorStore($client, 'test', new PointIdGenerator());
    }

    public function testBatchUpsert(): void
    {
        $records = [self::RECORD, [...self::RECORD, 'symbol' => 'Auth::logout']];
        $points = array_map(static fn(array $r): array => [
            'id' => (new PointIdGenerator())->generate($r),
            'vector' => $r['vector'],
            'payload' => array_diff_key($r, ['vector' => null]),
        ], $records);
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->once())->method('request')->with('PUT', '/collections/test/points?wait=true', ['points' => $points])->willReturn(['result' => ['status' => 'completed']]);
        $this->store($client)->add($records);
    }

    public function testEmptyAdd(): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->never())->method('request');
        $this->store($client)->add([]);
    }

    #[DataProvider('invalidVectors')]
    public function testInvalidVectorPreventsEntireWrite(array $record): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->never())->method('request');
        $this->expectException(\InvalidArgumentException::class);
        $this->store($client)->add([self::RECORD, $record]);
    }

    public static function invalidVectors(): iterable
    {
        yield 'missing' => [array_diff_key(self::RECORD, ['vector' => null])];
        foreach (['null' => null, 'empty' => [], 'scalar' => 1, 'non-list' => [1 => 1], 'string' => ['1'], 'bool' => [true], 'inf' => [INF], 'nan' => [NAN]] as $label => $vector) {
            yield $label => [[...self::RECORD, 'vector' => $vector]];
        }
    }

    public function testIncompleteUpsert(): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->once())->method('request')->willReturn(['result' => ['status' => 'acknowledged']]);
        $this->expectException(\RuntimeException::class);
        $this->store($client)->add([self::RECORD]);
    }

    public function testSearchMapsResults(): void
    {
        $payload = array_diff_key(self::RECORD, ['vector' => null]);
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->once())->method('request')->with('POST', '/collections/test/points/query', ['query' => [1, 0, 0], 'limit' => 2, 'with_payload' => true, 'with_vector' => false])->willReturn(['result' => ['points' => [['payload' => $payload, 'score' => 1], ['payload' => ['symbol' => 'other'], 'score' => 0.5]]]]);
        self::assertSame([[...$payload, 'similarity' => 1.0], ['symbol' => 'other', 'similarity' => 0.5]], $this->store($client)->search([1, 0, 0], 2));
    }

    public function testEmptySearch(): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->once())->method('request')->willReturn(['result' => ['points' => []]]);
        self::assertSame([], $this->store($client)->search([1, 0, 0]));
    }

    public function testInvalidLimit(): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->never())->method('request');
        $this->expectException(\InvalidArgumentException::class);
        $this->store($client)->search([1, 0, 0], 0);
    }

    #[DataProvider('invalidResponses')]
    public function testInvalidSearchResponse(array $response): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->once())->method('request')->willReturn($response);
        $this->expectException(\RuntimeException::class);
        $this->store($client)->search([1, 0, 0]);
    }

    public static function invalidResponses(): iterable
    {
        yield 'missing points' => [[]];
        foreach (['non-list' => [1 => []], 'invalid point' => [null], 'invalid payload' => [['payload' => 'bad', 'score' => 1]], 'missing score' => [['payload' => []]], 'string score' => [['payload' => [], 'score' => '1']], 'infinite score' => [['payload' => [], 'score' => INF]]] as $label => $points) {
            yield $label => [['result' => ['points' => $points]]];
        }
    }
}
