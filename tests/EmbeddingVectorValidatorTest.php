<?php

namespace Tests\LLM\Validation;

use App\LLM\Validation\EmbeddingVectorValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EmbeddingVectorValidatorTest extends TestCase
{
    private EmbeddingVectorValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new EmbeddingVectorValidator();
    }

    public function testValidSingleVector(): void
    {
        $this->validator->validateBatch([
            [0.1, 0.2, 0.3]
        ], 1);

        $this->addToAssertionCount(1);
    }

    public function testValidMultipleVectors(): void
    {
        $this->validator->validateBatch([
            [0.1, 0.2, 0.3],
            [0.4, 0.5, 0.6],
            [0.7, 0.8, 0.9]
        ], 3);

        $this->addToAssertionCount(1);
    }

    #[DataProvider('invalidBatchProvider')]
    public function testInvalidBatch(
        mixed $vectors,
        int $expectedCount
    ): void {
        $this->expectException(\RuntimeException::class);

        $this->validator->validateBatch(
            $vectors,
            $expectedCount
        );
    }

    public static function invalidBatchProvider(): array
    {
        return [
            'null response' => [
                null, 1
            ],
            'string response' => [
                'invalid', 1
            ],
            'empty batch' => [
                [], 1
            ],
            'incorrect vector count' => [
                [[0.1, 0.2]], 2
            ],
            'inconsistent dimensions' => [
                [[0.1, 0.2], [0.3]], 2
            ],
            'empty vector' => [
                [[]], 1
            ],
            'null vector' => [
                [null], 1
            ],
            'string vector' => [
                ['invalid'], 1
            ],
            'non-numeric value' => [
                [[0.1, 'invalid']], 1
            ],
            'numeric string' => [
                [[0.1, '0.2']], 1
            ],
            'infinite value' => [
                [[0.1, INF]], 1
            ],
            'negative infinite value' => [
                [[0.1, -INF]], 1
            ],
            'NaN value' => [
                [[0.1, NAN]], 1
            ],
            'non-list batch' => [
                [1 => [0.1, 0.2]], 1
            ],
            'non-list vector' => [
                [['x' => 0.1, 'y' => 0.2]], 1
            ],
        ];
    }
}