<?php

namespace App\LLM\Validation;

class EmbeddingVectorValidator
{
    public function validateBatch(
        mixed $vectors,
        int $expectedCount
    ): void {
        if (!is_array($vectors) || !array_is_list($vectors) || empty($vectors)) {
            throw new \RuntimeException(
                'Embedding API returned an invalid vector.'
            );
        }

        if ($expectedCount !== count($vectors)) {
            throw new \RuntimeException(
                'Embedding API returned an invalid number of vectors relative to the inputs.'
            );
        }

        foreach ($vectors as $vector) {
            if (!is_array($vector) || !array_is_list($vector) || empty($vector)) {
                throw new \RuntimeException(
                    'Embedding API returned an invalid vector in array.'
                );
            }

            foreach ($vector as $value) {
                if (!is_int($value) && !is_float($value)) {
                    throw new \RuntimeException(
                        'Embedding vector contains non-numeric vector values.'
                    );
                }

                if (!is_finite((float) $value)) {
                    throw new \RuntimeException(
                        'Embedding vector contains non-finite vector values.'
                    );
                }
            }
        }

        $lengths = array_map(count(...), $vectors);
        if (count(array_unique($lengths)) !== 1) {
            throw new \RuntimeException(
                'Embedding API returned inconsistent dimensions.'
            );
        }
    }
}
