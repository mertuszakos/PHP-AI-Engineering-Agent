<?php

require_once __DIR__ . '/vendor/autoload.php';

use App\LLM\OpenAI\OpenAIClient;
use App\LLM\Ollama\OllamaClient;
use App\LLM\OpenAI\OpenAIEmbeddingClient;
use App\LLM\Ollama\OllamaEmbeddingClient;
use App\LLM\OpenAI\OpenAIProvider;
use App\LLM\Ollama\OllamaProvider;
use App\LLM\OpenAI\OpenAIResponseMapper;
use App\LLM\Ollama\OllamaResponseMapper;
use App\LLM\Validation\EmbeddingVectorValidator;
use App\Search\VectorMath;
use App\Search\SemanticSearch;
use App\Tools\Tool;
use App\Agent\Agent;
use App\Indexing\RepositoryIndexer;
use App\Indexing\RepositorySemanticIndexer;
use App\Indexing\SemanticIndexer;
use App\Indexing\PhpSemanticChunker;
use App\Parsing\PhpAstParser;
use App\VectorStore\InMemoryVectorStore;

$apiKey = getenv('OPENAI_API_KEY');

if (!$apiKey) {
    throw new RuntimeException('OPENAI_API_KEY nincs beállítva.');
}

$indexer = new RepositoryIndexer("workspace");
$parser = new PhpAstParser();
$chunker = new PhpSemanticChunker($parser);
$response = new RepositorySemanticIndexer($indexer, $chunker);
$chunk = $response->index();

$embeddingClient = new OpenAIEmbeddingClient(
    new EmbeddingVectorValidator(),
    $apiKey
);

$vectorMath = new VectorMath();

$vectorStore = new InMemoryVectorStore($vectorMath);

$semanticIndexer = new SemanticIndexer(
    $embeddingClient,
    $vectorStore
);

$semanticIndexer->index($chunk);

$semanticSearch = new SemanticSearch(
    $embeddingClient,
    $vectorStore
);

$client = new OllamaClient('http://host.docker.internal:11434');

$mapper = new OllamaResponseMapper();
$provider = new OllamaProvider($client, $mapper);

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
