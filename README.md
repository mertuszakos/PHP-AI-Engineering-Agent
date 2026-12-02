# PHP AI Engineering Agent

A lightweight, experimental AI agent framework built in PHP, focused on software engineering, semantic code analysis, and automated code review.

The project explores how AI agents can understand source code, retrieve relevant information, execute tools, and perform software engineering tasks using both cloud-based and locally hosted language models.

Its primary goal is to explore and implement the core concepts of AI Engineering through a modular, provider-independent architecture.

## Features

- Iterative AI agent execution loop
- LLM tool calling
- OpenAI and Ollama integration
- Fully local execution without external AI APIs
- PHP Abstract Syntax Tree (AST) parsing
- Symbol-aware semantic code chunking
- Embedding-based repository indexing
- Batch embedding generation
- Cosine similarity-based semantic search
- Workspace-restricted file access
- Tool execution error handling
- Token usage tracking
- PHPUnit automated testing

## Architecture

The project separates agent orchestration, language model communication, tool execution, and semantic code retrieval.

```text
User Task
    |
    v
AI Agent
    |
    +-- LLM Provider
    |   +-- OpenAI
    |   +-- Ollama
    |
    +-- Tool Execution
        +-- List Files
        +-- Read File
        +-- Search Code
        +-- Git Diff
        +-- Semantic Search
              |
              +-- Repository Indexing
              +-- PHP AST Parsing
              +-- Semantic Chunking
              +-- Batch Embeddings
              +-- Vector Similarity
```

Both language model and embedding providers are implemented behind shared interfaces, allowing models to be replaced without modifying the core agent logic.

## Technology Stack

| Technology | Purpose |
|---|---|
| PHP 8.3+ | Core implementation |
| Docker & Docker Compose | Development environment |
| Composer | Dependency management |
| Ollama | Local model execution |
| OpenAI API | Cloud-based model integration |
| nikic/PHP-Parser | AST-based source code analysis |
| PHPUnit | Automated testing |

## Getting Started

### Prerequisites

- Git
- Docker
- Docker Compose
- Ollama for local execution
- Sufficient system memory for the selected AI models

A dedicated GPU is recommended for local inference but is not mandatory.

### 1. Clone the repository

```bash
git clone https://github.com/mertuszakos/PHP-AI-Engineering-Agent.git

cd PHP-AI-Engineering-Agent
```

### 2. Install local AI models

The current local configuration uses the following models:

| Model | Purpose |
|---|---|
| qwen3.5:9b | Reasoning and tool calling |
| qwen3-embedding:0.6b | Semantic embeddings |

Download the models using Ollama:

```bash
ollama pull qwen3.5:9b
ollama pull qwen3-embedding:0.6b
```

Make sure Ollama is running and accessible from the Docker container.

The default application configuration uses:

```text
http://host.docker.internal:11434
```

Depending on your operating system and Docker networking configuration, you may need to adjust the Ollama listening address.

### 3. Prepare a workspace

The agent analyzes source code mounted into its Docker workspace.

By default, the Docker Compose configuration expects a repository named `test-project` alongside this project.

```text
Projects/
├── PHP-AI-Engineering-Agent/
└── test-project/
```

Create the directory or place an existing PHP repository there.

Alternatively, modify the workspace volume in the Docker Compose configuration.

### 4. Configure the environment

Create a `.env` file in the project root if one does not already exist.

For fully local execution, no OpenAI API key is required.

OpenAI integration is also available through the corresponding provider implementations. Provider selection is currently configured in the application entry point.

### 5. Build the environment

```bash
docker compose build
```

Install the Composer dependencies:

```bash
docker compose run --rm php composer install
```

### 6. Run the agent

```bash
docker compose run --rm php php index.php
```

The example task can be modified directly in `index.php`.

Example task:

```text
Find the method responsible for user authentication.

Explain any security problems in its implementation.

Use semantic_search to locate the relevant code.

Include the file name and line numbers in your answer.
```

## Available Tools

| Tool | Description |
|---|---|
| `list_files` | Discover files in the workspace |
| `read_file` | Read source code files |
| `search_code` | Search for code patterns |
| `git_diff` | Inspect Git changes |
| `semantic_search` | Retrieve semantically relevant code chunks |

The agent dynamically selects and executes tools based on the language model's response.

## Semantic Code Retrieval

Instead of relying exclusively on keyword-based search, the project implements a semantic retrieval pipeline.

```text
PHP Repository
    |
    v
File Discovery
    |
    v
AST Parsing
    |
    v
Semantic Code Chunking
    |
    v
Batch Embedding Generation
    |
    v
In-Memory Vector Index
    |
    v
Cosine Similarity Search
    |
    v
Relevant Code Context
```

Source code is parsed into meaningful semantic chunks enriched with metadata.

The embedding provider converts these chunks into numerical vectors, enabling the agent to retrieve relevant code based on meaning rather than exact keyword matches.

Batch embedding generation reduces the number of API requests required during repository indexing.

## Running Tests

```bash
docker compose run --rm php ./vendor/bin/phpunit --testdox --colors=always tests
```

The test suite covers provider behavior, response mapping, embedding validation, and vector similarity calculations.

## Development Roadmap

### Foundation

- [x] AI agent execution loop
- [x] Tool calling and execution
- [x] OpenAI integration
- [x] Provider-independent architecture
- [x] Local LLM integration with Ollama

### Retrieval-Augmented Generation (RAG)

- [x] Repository indexing
- [x] PHP AST parsing
- [x] Semantic code chunking
- [x] Embedding-based retrieval
- [x] Local embedding models
- [x] Batch embedding generation
- [ ] Persistent vector storage
- [ ] Incremental repository indexing

### Advanced Agent Engineering

- [ ] Context management
- [ ] Conversation history compaction
- [ ] Structured model outputs
- [ ] Configurable tool permissions

### Automated Software Engineering

- [ ] Dedicated Code Review Agent
- [ ] Evidence-based security analysis
- [ ] Risk-based testing
- [ ] Controlled code modifications
- [ ] Multi-agent orchestration
- [ ] CI/CD integration

## Project Philosophy

The project prioritizes understanding the underlying mechanisms of AI systems rather than relying exclusively on existing high-level agent frameworks.

Key engineering principles include:

- Modular architecture
- Provider independence
- Local-first AI capabilities
- Explicit tool execution
- Testable components
- Controlled agent behavior
- Human-in-the-loop software engineering

The long-term objective is to build a controlled and extensible AI engineering platform capable of supporting real-world software development workflows.

## Project Status

This project is under active development and serves as a hands-on AI Engineering research and learning project.

It is currently an experimental implementation and is not intended for unattended production use.
