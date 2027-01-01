<?php
namespace Tests\VectorStore\Qdrant;

use App\VectorStore\Qdrant\{QdrantClient, QdrantVectorStore};
use App\VectorStore\PointIdGenerator;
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

    private const ID_A = '2ab6b7b0-1ad3-5426-b82c-e4e6b7031517';
    private const ID_B = '56a19403-471b-5177-b2c8-1c9ba7e184e9';
    private const ID_C = '5c7a369e-4766-56b6-908b-6b74a5f00bf7';
    private const METADATA = [
        'content_hash' => '2df0d321a86f9bf738a45794bf3dbc45be554ed217e02a329e5489a211d21883',
        'start_line' => 10,
        'end_line' => 13,
    ];

    private static function point(string $id): array
    {
        return ['id' => $id, 'payload' => self::METADATA];
    }

    private static function page(array $points, ?string $offset = null): array
    {
        return ['result' => ['points' => $points, 'next_page_offset' => $offset]];
    }

    private function scrollClient(array $pages, array $offsets): QdrantClient
    {
        $client = $this->createMock(QdrantClient::class);
        $index = 0;
        $client->expects($this->exactly(count($pages)))
            ->method('request')
            ->willReturnCallback(function (string $method, string $endpoint, array $body) use ($pages, $offsets, &$index): array {
                self::assertSame('POST', $method);
                self::assertSame('/collections/test/points/scroll', $endpoint);
                $expected = [
                    'limit' => 100,
                    'with_payload' => ['content_hash', 'start_line', 'end_line'],
                    'with_vector' => false,
                ];
                if ($offsets[$index] !== null) {
                    $expected['offset'] = $offsets[$index];
                }
                self::assertSame($expected, $body);
                $page = $pages[$index++];
                if ($page instanceof \Throwable) {
                    throw $page;
                }
                return $page;
            });
        return $client;
    }

    public function testScrollSinglePage(): void
    {
        $point = self::point(self::ID_A);
        $point['payload']['content'] = 'ignored';
        $client = $this->scrollClient([self::page([$point])], [null]);
        self::assertSame([self::ID_A => self::METADATA], $this->store($client)->getIndexedMetadata());
    }

    public function testScrollMultiplePages(): void
    {
        $client = $this->scrollClient([
            self::page([self::point(self::ID_A)], self::ID_B),
            self::page([self::point(self::ID_B)], self::ID_C),
            self::page([self::point(self::ID_C)]),
        ], [null, self::ID_B, self::ID_C]);
        self::assertSame([
            self::ID_A => self::METADATA,
            self::ID_B => self::METADATA,
            self::ID_C => self::METADATA,
        ], $this->store($client)->getIndexedMetadata());
    }

    public function testScrollEmptyCollection(): void
    {
        $client = $this->scrollClient([self::page([])], [null]);
        self::assertSame([], $this->store($client)->getIndexedMetadata());
    }

    public function testScrollLegacyMetadata(): void
    {
        $client = $this->scrollClient([self::page([
            ['id' => self::ID_A, 'payload' => []],
            ['id' => self::ID_B, 'payload' => ['start_line' => 5, 'content_hash' => null]],
        ])], [null]);
        self::assertSame([
            self::ID_A => ['content_hash' => null, 'start_line' => null, 'end_line' => null],
            self::ID_B => ['content_hash' => null, 'start_line' => 5, 'end_line' => null],
        ], $this->store($client)->getIndexedMetadata());
    }

    #[DataProvider('invalidScrollResponses')]
    public function testInvalidScrollResponse(array $response, string $message): void
    {
        $client = $this->scrollClient([$response], [null]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($message);
        $this->store($client)->getIndexedMetadata();
    }

    public static function invalidScrollResponses(): iterable
    {
        yield 'missing result' => [[], 'invalid scroll result'];
        yield 'scalar result' => [['result' => 'bad'], 'invalid scroll result'];
        yield 'missing cursor' => [['result' => ['points' => []]], 'missing next_page_offset'];
        foreach (['integer' => 1, 'array' => [], 'bool' => false, 'empty' => '', 'invalid uuid' => 'bad'] as $label => $cursor) {
            yield 'cursor ' . $label => [['result' => ['points' => [], 'next_page_offset' => $cursor]], 'invalid next_page_offset'];
        }
        yield 'missing points' => [['result' => ['next_page_offset' => null]], 'invalid points list'];
        yield 'scalar points' => [['result' => ['points' => 'bad', 'next_page_offset' => null]], 'invalid points list'];
        yield 'non-list points' => [self::page([1 => self::point(self::ID_A)]), 'invalid points list'];
        yield 'invalid point' => [self::page([null]), 'invalid point.'];
        yield 'missing id' => [self::page([['payload' => []]]), 'invalid point ID'];
        foreach (['integer' => 1, 'empty' => '', 'invalid uuid' => 'bad', 'array' => []] as $label => $id) {
            yield 'id ' . $label => [self::page([['id' => $id, 'payload' => []]]), 'invalid point ID'];
        }
        yield 'missing payload' => [self::page([['id' => self::ID_A]]), 'invalid payload'];
        yield 'scalar payload' => [self::page([['id' => self::ID_A, 'payload' => 'bad']]), 'invalid payload'];
        foreach (['content_hash' => 123, 'start_line' => '5', 'end_line' => 5.5] as $field => $value) {
            yield 'invalid ' . $field => [self::page([['id' => self::ID_A, 'payload' => [$field => $value]]]), 'invalid ' . $field . ' metadata type'];
        }
    }

    public function testScrollRepeatedCursor(): void
    {
        $client = $this->scrollClient([
            self::page([self::point(self::ID_A)], self::ID_B),
            self::page([self::point(self::ID_B)], self::ID_B),
        ], [null, self::ID_B]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('duplicate pagination cursor');
        $this->store($client)->getIndexedMetadata();
    }

    public function testScrollCircularCursor(): void
    {
        $client = $this->scrollClient([
            self::page([self::point(self::ID_A)], self::ID_B),
            self::page([self::point(self::ID_B)], self::ID_C),
            self::page([self::point(self::ID_C)], self::ID_B),
        ], [null, self::ID_B, self::ID_C]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('duplicate pagination cursor');
        $this->store($client)->getIndexedMetadata();
    }

    public function testScrollDuplicatePointAcrossPages(): void
    {
        $client = $this->scrollClient([
            self::page([self::point(self::ID_A)], self::ID_B),
            self::page([self::point(self::ID_A)]),
        ], [null, self::ID_B]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('duplicate point ID');
        $this->store($client)->getIndexedMetadata();
    }

    public function testScrollDuplicatePointWithinPage(): void
    {
        $client = $this->scrollClient([self::page([self::point(self::ID_A), self::point(self::ID_A)])], [null]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('duplicate point ID');
        $this->store($client)->getIndexedMetadata();
    }

    public function testScrollRequestFailureDoesNotReturnPartialMetadata(): void
    {
        $failure = new \RuntimeException('HTTP request failed');
        $client = $this->scrollClient([
            self::page([self::point(self::ID_A)], self::ID_B),
            self::page([self::point(self::ID_B)], self::ID_C),
            $failure,
        ], [null, self::ID_B, self::ID_C]);
        try {
            $this->store($client)->getIndexedMetadata();
            self::fail('Expected the original request exception.');
        } catch (\RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }
    }
}
