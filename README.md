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
- In-memory and persistent Qdrant vector storage
- Docker Compose and optional local Kubernetes development environments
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
              +-- Vector Store (in-memory or Qdrant)
              +-- Vector Similarity
```

Both language model and embedding providers are implemented behind shared interfaces, allowing models to be replaced without modifying the core agent logic.

## Technology Stack

| Technology | Purpose |
|---|---|
| PHP 8.6 | Core implementation |
| Docker & Docker Compose | Standard local development environment |
| Kubernetes (kind) | Alternative local container orchestration |
| Qdrant | Persistent vector storage and retrieval |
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
- Ollama for local execution (optional if using cloud providers)
- Sufficient system memory for the selected AI models

A dedicated GPU is recommended for local inference but is not mandatory.

### 1. Clone the repository

```bash
git clone https://github.com/mertuszakos/PHP-AI-Engineering-Agent.git

cd PHP-AI-Engineering-Agent
```

### 2. Install local AI models (optional)

Skip this step if using cloud providers exclusively. The local model configuration uses the following models:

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

By default, both local environments expect a source workspace named `test-project` and a read-only benchmark workspace named `benchmark-project` alongside this project.

```text
Projects/
├── PHP-AI-Engineering-Agent/
├── test-project/
└── benchmark-project/
```

Create both directories or place existing PHP repositories there:

```bash
mkdir -p ../test-project ../benchmark-project
```

Alternatively, modify the workspace volumes in Docker Compose or the Kubernetes configuration.

### 4. Configure the environment

Create a `.env` file in the project root if one does not already exist:

```bash
test -f .env || cp .env.example .env
```

Set `OPENAI_API_KEY` if you intend to use OpenAI. Keep the file out of Git.

For fully local execution, no OpenAI API key is required.

OpenAI integration is also available through the corresponding provider implementations. Provider selection is currently configured in the application entry points. Check both `index.php` and `index-repository.php` before running them; select matching embedding providers and collections for indexing and retrieval. To run fully locally, select Ollama rather than OpenAI.

### 5. Build and start the Docker Compose environment

If you prefer Kubernetes, skip steps 5 and 6 and follow the Kubernetes section below.

```bash
docker compose up -d --build
```

Install the Composer dependencies:

```bash
docker compose exec php composer install
```

### 6. Index the workspace and run the agent

```bash
docker compose exec php php index-repository.php
docker compose exec php php index.php
```

The example task can be modified directly in `index.php`.

Example task:

```text
Find the method responsible for user authentication.

Explain any security problems in its implementation.

Use semantic_search to locate the relevant code.

Include the file name and line numbers in your answer.
```

## Kubernetes Local Development (Optional)

Docker Compose remains the simplest way to get started. Kubernetes is an alternative local development environment using [kind](https://kind.sigs.k8s.io/), with the same PHP Dockerfile and application code.

```text
Linux host
├── Ollama (optional local inference, outside the cluster)
└── Docker Engine / kind
    └── Namespace: ai-engineering
        ├── Deployment: ai-agent (PHP CLI)
        │   ├── Mounted agent source and workspaces
        │   └── host.docker.internal:11434 → Ollama
        ├── Service: qdrant (ClusterIP, 6333/6334)
        └── StatefulSet: qdrant
            ├── Headless Service: qdrant-headless
            └── PersistentVolumeClaim (5 GiB, standard)
```

The agent uses `http://qdrant:6333` in both environments. Ollama runs on the host in either case. The agent has no inbound HTTP service; commands are executed in its PHP container.

### Prerequisites and configuration

In addition to the shared setup steps above (repository, workspaces, `.env` and optional local models), install:

- A local Linux Docker Engine with platform-specific image export support (`docker image save --platform`).
- [kind](https://kind.sigs.k8s.io/docs/user/quick-start/) and [kubectl](https://kubernetes.io/docs/tasks/tools/).
- Bash, `envsubst` (provided by `gettext-base` on Ubuntu), and standard Linux utilities.

Validated on Ubuntu, Linux/AMD64, with kind v0.33.0 (Kubernetes v1.37.0), kubectl v1.38.0 and Docker Engine 29.10.2. Other operating systems and ARM64 have not been validated. This is a single-node development cluster, not a production or OpenShift deployment.

From the project root:

```bash
test -f k8s/config.env || cp k8s/config.env.example k8s/config.env
chmod +x k8s/setup.sh
```

The default settings are:

| Variable | Default | Description |
|---|---|---|
| `CLUSTER_NAME` | `ai-engineering` | kind cluster name (namespace stays `ai-engineering`) |
| `TEST_PROJECT_PATH` | `../test-project` | Writable source workspace |
| `BENCHMARK_PROJECT_PATH` | `../benchmark-project` | Read-only benchmark workspace |
| `OLLAMA_HOST_IP` | Empty | Detect the Docker bridge IPv4 gateway, or override it |

Paths may be absolute or relative to the project root. Both workspace directories must exist. The agent source directory is detected automatically. The configuration accepts literal `KEY=value` lines.

For local inference, ensure Ollama listens on an address reachable from the Pod (by default, the Docker bridge IPv4 address). Keep the Ollama API restricted to trusted local networks; do not expose it publicly. If necessary, configure `OLLAMA_HOST_IP` explicitly. The generated Deployment maps `host.docker.internal` to that address using `hostAliases`.

The application credentials stay in the root `.env` file and are imported into a Kubernetes Secret. The local `k8s/config.env` and `k8s/generated/` are ignored by Git. Never commit credentials or Secret dumps; base64-encoded Kubernetes Secret data is not encryption.

### Option A — Automated setup

```bash
./k8s/setup.sh --check
./k8s/setup.sh
```

| Command | Purpose |
|---|---|
| `./k8s/setup.sh --check` | Validate tools, paths, network configuration and existing cluster mounts without changing cluster resources |
| `./k8s/setup.sh --render` | Generate manifests in `k8s/generated/` without deploying |
| `./k8s/setup.sh` | Create or update the cluster, build and import images, apply resources, install dependencies and run smoke checks |

The full setup can be rerun. It checks existing bind mounts before deployment, preserves the Qdrant PVC and restarts an existing agent Deployment to load the updated image and environment. It does not automatically delete or recreate a cluster if its mounts differ. Ollama connectivity is checked and reported as a warning if unavailable; it is not required for cloud-only operation.

The script uses a temporary kubeconfig to avoid changing your current kubectl context. Register the cluster in your normal kubeconfig for interactive use if needed:

```bash
kind export kubeconfig --name ai-engineering
```

This registers the context and may select it as current. Use the configured cluster name if you changed it. The commands below explicitly use the default cluster context.

### Option B — Manual setup

This alternative documents the individual deployment steps. Run it from the project root for a **new** cluster. If a cluster already exists, do not recreate or delete it to apply changes.

First, render the machine-specific manifests (this does not deploy anything):

```bash
./k8s/setup.sh --render
```

Create the cluster using the rendered kind configuration:

```bash
kind create cluster --name ai-engineering \
    --config k8s/generated/kind-config.yaml --wait 120s

kubectl --context kind-ai-engineering get nodes
```

Build and import the PHP image and Qdrant image. The following commands are for the validated Linux/AMD64 environment. The current Dockerfile does not depend on local build-context files, so it can be built directly from stdin without sending the project or `.env` to the builder.

```bash
docker build --platform linux/amd64 \
    -t php-ai-engineering-agent-php:latest - < Dockerfile
docker pull --platform linux/amd64 qdrant/qdrant:v1.20.3

for image in php-ai-engineering-agent-php:latest qdrant/qdrant:v1.20.3; do
    docker image save --platform linux/amd64 "$image" |
        docker exec --privileged -i ai-engineering-control-plane \
            ctr --namespace=k8s.io images import \
            --platform linux/amd64 --snapshotter=overlayfs -
done
```

The kind node uses its own containerd image store. Explicit platform selection avoids the multi-platform import error encountered when an image index references an architecture that is not present locally.

Apply the namespace, application Secret and Qdrant resources:

```bash
kubectl --context kind-ai-engineering apply -f k8s/namespace.yaml

kubectl --context kind-ai-engineering -n ai-engineering \
    create secret generic agent-env --from-env-file=.env

kubectl --context kind-ai-engineering apply -f k8s/qdrant-service.yaml
kubectl --context kind-ai-engineering apply -f k8s/qdrant-statefulset.yaml
kubectl --context kind-ai-engineering -n ai-engineering \
    rollout status statefulset/qdrant --timeout=180s
```

Deploy the agent and install its Composer dependencies:

```bash
kubectl --context kind-ai-engineering apply -f k8s/generated/agent-deployment.yaml
kubectl --context kind-ai-engineering -n ai-engineering \
    rollout status deployment/ai-agent --timeout=180s
kubectl --context kind-ai-engineering -n ai-engineering \
    exec deployment/ai-agent -- composer install --no-interaction --prefer-dist
```

For later image or environment updates, use the automated setup or explicitly re-import the image, update the Secret if needed, and restart the agent Deployment.

### Daily usage

The following commands work after either setup option:

```bash
# Inspect workloads and persistent storage.
kubectl --context kind-ai-engineering -n ai-engineering get pods,pvc

# Open an interactive agent shell.
kubectl --context kind-ai-engineering -n ai-engineering \
    exec -it deployment/ai-agent -- bash

# Index the workspace and run the agent.
kubectl --context kind-ai-engineering -n ai-engineering \
    exec deployment/ai-agent -- php index-repository.php
kubectl --context kind-ai-engineering -n ai-engineering \
    exec -it deployment/ai-agent -- php index.php

# Check Qdrant and, if using local models, Ollama.
kubectl --context kind-ai-engineering -n ai-engineering \
    exec deployment/ai-agent -- curl -fsS http://qdrant:6333/collections
kubectl --context kind-ai-engineering -n ai-engineering \
    exec deployment/ai-agent -- curl -fsS http://host.docker.internal:11434/api/tags

# View Qdrant logs.
kubectl --context kind-ai-engineering -n ai-engineering logs qdrant-0
```

Source changes are visible through the mounted project directory without rebuilding the image. When the Dockerfile changes, rerun setup to build and import the image and restart the agent. If you change `.env`, rerun setup to update the Secret and the agent's environment.

For access to the Qdrant dashboard from the host, use a local port-forward:

```bash
kubectl --context kind-ai-engineering -n ai-engineering \
    port-forward svc/qdrant 16333:6333
```

Open [http://127.0.0.1:16333/dashboard](http://127.0.0.1:16333/dashboard) while the command is running. Port 16333 avoids a conflict with the Docker Compose Qdrant port (6333).

### Storage and cluster lifecycle

- The Qdrant StatefulSet uses a 5 GiB PVC provisioned by kind's default local-path StorageClass. It preserves data across Pod replacements; the requested size is not necessarily a filesystem quota.
- Docker Compose and Kubernetes use separate data volumes. Existing collections are not automatically migrated between them.
- Rerunning the setup preserves the existing PVC. Do not delete the PVC, namespace or cluster if you want to retain the indexed data. The default local storage has a `Delete` reclaim policy.
- **Deleting the kind cluster destroys this local Kubernetes environment and its locally provisioned Qdrant data. Back up important collections first.** The command to remove the default cluster intentionally is `kind delete cluster --name ai-engineering`.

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
Vector Store (in-memory or Qdrant)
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

Qdrant provides persistent collections and vector search, alongside the in-memory implementation. The indexer batches embeddings and uses deterministic point identities for Qdrant upserts. Collections must match the embedding model’s vector dimensions and distance configuration; keep embeddings from different models or providers in separate collections. Incremental repository indexing remains planned.

## Running Tests

```bash
docker compose exec php ./vendor/bin/phpunit --testdox --colors=always tests
```

For Kubernetes:

```bash
kubectl --context kind-ai-engineering -n ai-engineering \
    exec deployment/ai-agent -- ./vendor/bin/phpunit --testdox --colors=always tests
```

The test suite covers provider behavior, response mapping, embedding validation, semantic indexing and search, vector similarity, deterministic point IDs, Qdrant collection management, upserts and Qdrant integration. The full suite passed in a freshly provisioned local Kubernetes cluster (121 tests, 309 assertions). Existing-cluster updates, repeat setup, and persistence across Qdrant Pod replacement were also validated on Linux/AMD64. The fresh-cluster test reused the host Docker image cache, but installed Composer dependencies into a separate project copy with no pre-existing vendor directory.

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
- [x] Persistent vector storage (Qdrant)
- [ ] Incremental repository indexing

### Development Infrastructure

- [x] Docker Compose development environment
- [x] Local Kubernetes (kind) development environment
- [x] Repeatable Kubernetes setup and configuration templates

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
