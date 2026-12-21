<?php
namespace Tests\VectorStore\Qdrant;

use App\VectorStore\Qdrant\QdrantClient;
use App\VectorStore\Qdrant\QdrantCollectionManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class QdrantCollectionManagerTest extends TestCase
{
    private const PATH = '/collections/test';
    private const CONFIG = ['config' => ['params' => ['vectors' => ['size' => 3, 'distance' => 'Cosine']]]];
    private const BODY = ['vectors' => ['size' => 3, 'distance' => 'Cosine']];

    #[DataProvider('booleans')]
    public function testExists(bool $exists): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->once())->method('request')->with('GET', '/collections/test%20name/exists')->willReturn(['result' => ['exists' => $exists]]);
        self::assertSame($exists, (new QdrantCollectionManager($client))->exists('test name'));
    }

    public static function booleans(): array { return [[true], [false]]; }

    public function testCreate(): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->once())->method('request')->with('PUT', self::PATH, self::BODY)->willReturn(['result' => true]);
        (new QdrantCollectionManager($client))->create('test', 3);
    }

    public function testGetInfo(): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->once())->method('request')->with('GET', self::PATH)->willReturn(['result' => self::CONFIG]);
        self::assertSame(self::CONFIG, (new QdrantCollectionManager($client))->getInfo('test'));
    }

    #[DataProvider('badResponses')]
    public function testInvalidResponse(string $method, array $response, array $args): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->once())->method('request')->willReturn($response);
        $this->expectException(\RuntimeException::class);
        (new QdrantCollectionManager($client))->$method(...$args);
    }

    public static function badResponses(): array
    {
        return [
            ['exists', ['result' => ['exists' => 'false']], ['test']],
            ['exists', [], ['test']],
            ['create', ['result' => false], ['test', 3]],
            ['create', ['result' => 1], ['test', 3]],
            ['getInfo', ['result' => 'bad'], ['test']],
            ['getInfo', [], ['test']],
        ];
    }

    #[DataProvider('booleans')]
    public function testEnsureCollection(bool $exists): void
    {
        $client = $this->createMock(QdrantClient::class);
        $calls = 0;
        $client->expects($this->exactly(2))->method('request')->willReturnCallback(
            function (string $method, string $path, ?array $body = null) use (&$calls, $exists): array {
                if (++$calls === 1) {
                    self::assertSame(['GET', self::PATH . '/exists', null], [$method, $path, $body]);
                    return ['result' => ['exists' => $exists]];
                }
                self::assertSame($exists ? ['GET', self::PATH, null] : ['PUT', self::PATH, self::BODY], [$method, $path, $body]);
                return ['result' => $exists ? self::CONFIG : true];
            }
        );
        (new QdrantCollectionManager($client))->ensureCollection('test', 3);
    }

    public function testValidateCollectionIsReadOnly(): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->once())->method('request')->with('GET', self::PATH)->willReturn(['result' => self::CONFIG]);
        (new QdrantCollectionManager($client))->validateCollection('test', 3);
    }

    #[DataProvider('incompatibleConfigs')]
    public function testIncompatibleCollection(int $size, string $distance, string $message): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->once())->method('request')->with('GET', self::PATH)->willReturn(['result' => self::CONFIG]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($message);
        (new QdrantCollectionManager($client))->validateCollection('test', $size, $distance);
    }

    public static function incompatibleConfigs(): array
    {
        return [[4, 'Cosine', 'Qdrant invalid dimensions'], [3, 'Dot', 'Qdrant invalid distance']];
    }

    #[DataProvider('invalidInputs')]
    public function testInvalidInputDoesNotCallApi(string $method, array $args): void
    {
        $client = $this->createMock(QdrantClient::class);
        $client->expects($this->never())->method('request');
        $this->expectException(\InvalidArgumentException::class);
        (new QdrantCollectionManager($client))->$method(...$args);
    }

    public static function invalidInputs(): iterable
    {
        yield ['exists', ['']];
        yield ['getInfo', ['  ']];
        foreach (['create', 'ensureCollection', 'validateCollection'] as $method) {
            yield [$method, [' ', 3]];
            yield [$method, ['test', 0]];
            yield [$method, ['test', 3, 'cosine']];
        }
    }
}
