<?php

require_once __DIR__ . '/vendor/autoload.php';

use App\LLM\Ollama\OllamaClient;
use App\LLM\OpenAI\OpenAIEmbeddingClient;
use App\LLM\Ollama\OllamaProvider;
use App\LLM\Ollama\OllamaResponseMapper;
use App\LLM\Validation\EmbeddingVectorValidator;
use App\Search\SemanticSearch;
use App\Tools\Tool;
use App\Agent\Agent;
use App\VectorStore\Qdrant\QdrantVectorStore;
use App\VectorStore\Qdrant\QdrantClient;
use App\VectorStore\Qdrant\QdrantCollectionManager;
use App\VectorStore\Qdrant\PointIdGenerator;

$apiKey = getenv('OPENAI_API_KEY');

if (!$apiKey) {
    throw new RuntimeException('OPENAI_API_KEY nincs beállítva.');
}

$embeddingClient = new OpenAIEmbeddingClient(
    new EmbeddingVectorValidator(),
    $apiKey
);

$qdrantClient = new QdrantClient('http://qdrant:6333');
$collectionManager = new QdrantCollectionManager($qdrantClient);

$collection = 'workspace_openai';

if (!$collectionManager->exists($collection)) {
    throw new \RuntimeException(
        'Repository index does not exist. Run index-repository.php first.'
    );
}

$collectionManager->validateCollection($collection, 1536);

$vectorStore = new QdrantVectorStore(
    $qdrantClient,
    $collection,
    new PointIdGenerator()
);

$semanticSearch = new SemanticSearch(
    $embeddingClient,
    $vectorStore
);

$ollamaClient = new OllamaClient(
    'http://host.docker.internal:11434'
);

$mapper = new OllamaResponseMapper();
$provider = new OllamaProvider($ollamaClient, $mapper);

$tools = new Tool($semanticSearch);
$agent = new Agent($provider, $tools);

$result = $agent->run(
    'Find the method responsible for user authentication. ' .
    'Explain any security problems in its implementation. ' .
    'Use semantic_search to locate the relevant code. ' .
    'Include the file name and line numbers in your answer.'
);

echo $result->answer;
print_r($result->toolCalls);
