<?php
namespace Tests\VectorStore\Qdrant;

use App\VectorStore\Qdrant\PointIdGenerator;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\Rfc4122\FieldsInterface;

final class PointIdGeneratorTest extends TestCase
{
    private const RECORD = ['file' => 'Auth.php', 'symbol' => 'Auth::login', 'type' => 'method'];

    public function testDeterministicVersionFiveUuid(): void
    {
        $id = (new PointIdGenerator())->generate(self::RECORD);
        self::assertSame($id, (new PointIdGenerator())->generate(array_reverse(self::RECORD, true)));
        $fields = Uuid::fromString($id)->getFields();

        self::assertInstanceOf(FieldsInterface::class, $fields);
        self::assertSame(5, $fields->getVersion());
    }

    #[DataProvider('identityChanges')]
    public function testIdentityChanges(string $field, string $value): void
    {
        $generator = new PointIdGenerator();
        self::assertNotSame($generator->generate(self::RECORD), $generator->generate([...self::RECORD, $field => $value]));
    }

    public static function identityChanges(): array
    {
        return [['file', 'Other.php'], ['symbol', 'Auth::logout'], ['type', 'function']];
    }

    public function testMetadataDoesNotChangeIdentity(): void
    {
        $generator = new PointIdGenerator();
        self::assertSame(
            $generator->generate([...self::RECORD, 'content' => 'old', 'vector' => [1, 0], 'startLine' => 5]),
            $generator->generate([...self::RECORD, 'content' => 'new', 'vector' => [0, 1], 'startLine' => 9])
        );
    }

    #[DataProvider('invalidRecords')]
    public function testInvalidIdentity(array $record, string $field): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid identity field: ' . $field);
        (new PointIdGenerator())->generate($record);
    }

    public static function invalidRecords(): iterable
    {
        foreach (array_keys(self::RECORD) as $field) {
            yield "$field missing" => [array_diff_key(self::RECORD, [$field => null]), $field];
            foreach (['empty' => '', 'blank' => '  ', 'integer' => 42, 'null' => null] as $label => $value) {
                yield "$field $label" => [[...self::RECORD, $field => $value], $field];
            }
        }
    }
}
