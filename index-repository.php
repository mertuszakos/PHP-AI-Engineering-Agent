<?php

require_once __DIR__ . '/vendor/autoload.php';

use App\LLM\OpenAI\OpenAIEmbeddingClient;
use App\LLM\Validation\EmbeddingVectorValidator;
use App\Indexing\RepositoryIndexer;
use App\Indexing\RepositorySemanticIndexer;
use App\Indexing\SemanticIndexer;
use App\Indexing\PhpSemanticChunker;
use App\Parsing\PhpAstParser;
use App\VectorStore\Qdrant\QdrantVectorStore;
use App\VectorStore\Qdrant\QdrantClient;
use App\VectorStore\Qdrant\QdrantCollectionManager;
use App\VectorStore\PointIdGenerator;
use App\Indexing\EmbeddingTextBuilder;

$apiKey = getenv('OPENAI_API_KEY');

if (!$apiKey) {
    throw new RuntimeException('OPENAI_API_KEY not set.');
}

$collection = 'workspace_openai';

$client = new QdrantClient('http://qdrant:6333');
$collectionManager = new QdrantCollectionManager($client);

$collectionManager->ensureCollection($collection, 1536);

$indexer = new RepositoryIndexer("workspace");
$parser = new PhpAstParser();
$chunker = new PhpSemanticChunker($parser);
$response = new RepositorySemanticIndexer($indexer, $chunker);
$chunk = $response->index();

$embeddingClient = new OpenAIEmbeddingClient(
    new EmbeddingVectorValidator(),
    $apiKey
);

$pointIdGenerator = new PointIdGenerator();

$vectorStore = new QdrantVectorStore(
    $client,
    $collection,
    $pointIdGenerator
);

$embeddingTextBuilder = new EmbeddingTextBuilder();

$semanticIndexer = new SemanticIndexer(
    $embeddingClient,
    $vectorStore,
    $embeddingTextBuilder  
);

$semanticIndexer->index($chunk);

echo sprintf("Chunk count: %d.\n", count($chunk));
