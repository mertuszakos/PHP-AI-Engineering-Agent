<?php

require_once '/var/www/vendor/autoload.php';

use App\LLM\OpenAI\OpenAIEmbeddingClient;
use App\LLM\Validation\EmbeddingVectorValidator;
use App\Indexing\RepositoryIndexer;
use App\Indexing\RepositorySemanticIndexer;
use App\Indexing\PhpSemanticChunker;
use App\Parsing\PhpAstParser;
use App\Search\VectorMath;
use App\VectorStore\InMemoryVectorStore;
use App\Indexing\SemanticIndexer;
use App\Indexing\EmbeddingTextBuilder;

$apiKey = getenv('OPENAI_API_KEY');

if (!$apiKey) {
    throw new RuntimeException('OPENAI_API_KEY nincs beállítva.');
}

$indexer = new RepositoryIndexer("benchmark-workspace");
$parser = new PhpAstParser();
$chunker = new PhpSemanticChunker($parser);
$response = new RepositorySemanticIndexer($indexer, $chunker);
$chunk = $response->index();

if (empty($chunk)) {
    throw new RuntimeException('No chunks found.');
}

$embeddingClient = new OpenAIEmbeddingClient(
    new EmbeddingVectorValidator(),
    $apiKey
);

echo sprintf("Total chunks: %d\n", count($chunk));

$batchSizes = [1, 8, 16, 32, 64];

$vectorMath = new VectorMath();
$embeddingTextBuilder = new EmbeddingTextBuilder();

foreach ($batchSizes as $batchSize) {
    $vectorStore = new InMemoryVectorStore($vectorMath);

    $semanticIndexer = new SemanticIndexer(
        $embeddingClient,
        $vectorStore,
        $embeddingTextBuilder,
        $batchSize
    );

    echo sprintf("Running benchmark with batch size: %d...\n", $batchSize);

    $start = hrtime(true);

    $semanticIndexer->index($chunk);

    $duration = (hrtime(true) - $start) / 1_000_000_000;
    $requests = (int) ceil(count($chunk) / $batchSize);

    $chunksPerSecond = count($chunk) / $duration;
    $msPerChunk = ($duration / count($chunk)) * 1000;

    echo sprintf("Batch size: %d\n", $batchSize);
    echo sprintf("Requests: %d\n", $requests);
    echo sprintf("Duration: %.2f s\n", $duration);
    echo sprintf("Chunks/sec: %.2f\n", $chunksPerSecond);
    echo sprintf("Ms/chunk: %.2f\n\n", $msPerChunk);
}
