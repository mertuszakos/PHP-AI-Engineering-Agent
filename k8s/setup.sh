#!/usr/bin/env bash
# Local development setup for Linux + Docker + kind.
set -Eeuo pipefail

fail() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }
log() { printf '\n==> %s\n' "$*"; }
trap 'printf "ERROR: setup failed at line %s (exit %s). No automatic cleanup of cluster data is performed.\n" "$LINENO" "$?" >&2' ERR

MODE=${1:---deploy}
[[ $# -le 1 ]] || fail "Usage: $0 [--check|--render]"
case "$MODE" in
    --check|--render|--deploy) ;;
    -h|--help) printf 'Usage: %s [--check|--render]\n' "$0"; exit 0 ;;
    *) fail "Unknown option: $MODE" ;;
esac

K8S_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
AGENT_PROJECT_PATH=$(cd -- "$K8S_DIR/.." && pwd -P)
CONFIG="$K8S_DIR/config.env"
GENERATED="$K8S_DIR/generated"
NAMESPACE=ai-engineering
AGENT_IMAGE=php-ai-engineering-agent-php:latest
QDRANT_IMAGE=qdrant/qdrant:v1.20.3

# Parse literal KEY=value lines. Never execute configuration as shell code.
CLUSTER_NAME=ai-engineering
TEST_PROJECT_PATH=../test-project
BENCHMARK_PROJECT_PATH=../benchmark-project
OLLAMA_HOST_IP=
[[ -f "$CONFIG" ]] || fail "Copy k8s/config.env.example to k8s/config.env first."
while IFS= read -r line || [[ -n "$line" ]]; do
    line=${line%$'\r'}
    case "$line" in
        ''|'#'*) continue ;;
        CLUSTER_NAME=*) CLUSTER_NAME=${line#*=} ;;
        TEST_PROJECT_PATH=*) TEST_PROJECT_PATH=${line#*=} ;;
        BENCHMARK_PROJECT_PATH=*) BENCHMARK_PROJECT_PATH=${line#*=} ;;
        OLLAMA_HOST_IP=*) OLLAMA_HOST_IP=${line#*=} ;;
        *) fail "Invalid configuration line in k8s/config.env (expected literal KEY=value)." ;;
    esac
done < "$CONFIG"

[[ "$CLUSTER_NAME" =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?$ && ${#CLUSTER_NAME} -le 40 ]] ||
    fail "Invalid cluster name (lowercase letters, digits and hyphens; max 40 characters)."
CONTEXT="kind-$CLUSTER_NAME"
NODE="$CLUSTER_NAME-control-plane"

for cmd in docker kind kubectl envsubst realpath grep mktemp; do
    command -v "$cmd" >/dev/null || fail "Missing command: $cmd"
done
[[ $(uname -s) == Linux ]] || fail "This setup supports Linux only."

# hostPath mounts must refer to the local machine, not a remote Docker host.
endpoint=${DOCKER_HOST:-}
if [[ -z "$endpoint" || -n "${DOCKER_CONTEXT:-}" ]]; then
    endpoint=$(docker context inspect "$(docker context show)" --format '{{.Endpoints.docker.Host}}')
fi
[[ "$endpoint" == unix://* ]] || fail "A local Docker Unix socket is required."
docker info >/dev/null || fail "Docker daemon is unavailable."
case "$(docker info --format '{{.Architecture}}')" in
    x86_64|amd64) PLATFORM=linux/amd64 ;;
    aarch64|arm64) PLATFORM=linux/arm64 ;;
    *) fail "Unsupported Docker architecture." ;;
esac

resolve_dir() {
    local path=$1
    [[ -n "$path" ]] || fail "Workspace path is empty."
    [[ "$path" == /* ]] || path="$AGENT_PROJECT_PATH/$path"
    [[ -d "$path" ]] || fail "Directory does not exist: $path"
    realpath -e -- "$path"
}
TEST_PROJECT_PATH=$(resolve_dir "$TEST_PROJECT_PATH")
BENCHMARK_PROJECT_PATH=$(resolve_dir "$BENCHMARK_PROJECT_PATH")

# The templates quote paths as YAML strings. Reject characters needing escaping.
for path in "$AGENT_PROJECT_PATH" "$TEST_PROJECT_PATH" "$BENCHMARK_PROJECT_PATH"; do
    [[ "$path" != *'"'* && "$path" != *'\'* && "$path" != *$'\n'* &&
       "$path" != *$'\r'* && "$path" != *$'\t'* ]] ||
        fail "Workspace path contains unsupported YAML/control characters."
done

if [[ -z "$OLLAMA_HOST_IP" ]]; then
    # Match the default Docker bridge where native Ollama listens on Linux.
    gateways=$(docker network inspect bridge --format '{{range .IPAM.Config}}{{println .Gateway}}{{end}}')
    OLLAMA_HOST_IP=$(printf '%s\n' "$gateways" | grep -m1 -E '^[0-9]+(\.[0-9]+){3}$') ||
        fail "No IPv4 bridge gateway found; set OLLAMA_HOST_IP in config.env."
fi
[[ "$OLLAMA_HOST_IP" =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}$ ]] || fail "OLLAMA_HOST_IP must be an IPv4 address."
IFS=. read -r -a octets <<< "$OLLAMA_HOST_IP"
for octet in "${octets[@]}"; do
    [[ "$octet" == 0 || "$octet" != 0* ]] && (( 10#$octet <= 255 )) ||
        fail "Invalid IPv4 address: $OLLAMA_HOST_IP"
done

for file in Dockerfile composer.json composer.lock .env; do
    [[ -f "$AGENT_PROJECT_PATH/$file" ]] || fail "Required project file missing: $file"
done
for file in kind-config.yaml.template agent-deployment.yaml.template namespace.yaml qdrant-service.yaml qdrant-statefulset.yaml; do
    [[ -f "$K8S_DIR/$file" ]] || fail "Required Kubernetes file missing: $file"
done

log "Configuration"
printf 'Cluster: %s\nContext: %s\nPlatform: %s\nAgent: %s\nTest workspace: %s\nBenchmark workspace: %s\nOllama host: %s\n' \
    "$CLUSTER_NAME" "$CONTEXT" "$PLATFORM" "$AGENT_PROJECT_PATH" "$TEST_PROJECT_PATH" "$BENCHMARK_PROJECT_PATH" "$OLLAMA_HOST_IP"

# Check the actual Docker bind mounts, not just a previous generated YAML.
CLUSTER_EXISTS=false
clusters=$(kind get clusters)
if grep -Fxq -- "$CLUSTER_NAME" <<< "$clusters"; then
    CLUSTER_EXISTS=true
    nodes=$(kind get nodes --name "$CLUSTER_NAME")
    [[ "$nodes" == "$NODE" ]] || fail "Existing cluster is not the expected single-node kind cluster."
    [[ $(docker inspect "$NODE" --format '{{.State.Running}}') == true ]] ||
        fail "Existing node is stopped. Start it manually before running setup."
    mounts=$(docker inspect "$NODE" --format '{{range .Mounts}}{{if eq .Type "bind"}}{{printf "%s\t%s\t%t\n" .Source .Destination .RW}}{{end}}{{end}}')

    check_mount() {
        local expected
        expected=$(printf '%s\t%s\t%s' "$1" "$2" "$3")
        grep -Fxq -- "$expected" <<< "$mounts" ||
            fail "Existing mount differs: $2 (expected $1, RW=$3). Cluster will not be recreated."
    }
    check_mount "$AGENT_PROJECT_PATH" /mnt/agent true
    check_mount "$TEST_PROJECT_PATH" /mnt/test-project true
    check_mount "$BENCHMARK_PROJECT_PATH" /mnt/benchmark-project false
    log "Existing cluster and bind mounts match."
else
    log "Cluster does not exist yet; deployment mode will create it."
fi

if [[ "$MODE" == --check ]]; then
    log "Check passed. No files or cluster resources changed."
    exit 0
fi

export AGENT_PROJECT_PATH TEST_PROJECT_PATH BENCHMARK_PROJECT_PATH OLLAMA_HOST_IP
mkdir -p -- "$GENERATED"
# Render in an isolated temporary directory; install only complete output.
TMP=$(mktemp -d)
trap 'rm -rf -- "$TMP"' EXIT
umask 077
envsubst '${AGENT_PROJECT_PATH} ${TEST_PROJECT_PATH} ${BENCHMARK_PROJECT_PATH}' \
    < "$K8S_DIR/kind-config.yaml.template" > "$TMP/kind-config.yaml"
envsubst '${OLLAMA_HOST_IP}' \
    < "$K8S_DIR/agent-deployment.yaml.template" > "$TMP/agent-deployment.yaml"
mv -- "$TMP/kind-config.yaml" "$GENERATED/kind-config.yaml"
mv -- "$TMP/agent-deployment.yaml" "$GENERATED/agent-deployment.yaml"
log "Rendered manifests in k8s/generated/."

if [[ "$MODE" == --render ]]; then
    log "Render complete. No cluster resources changed."
    exit 0
fi

# Use a private kubeconfig and explicit context for every kubectl command.
# Never operate on the user's currently selected cluster by accident.
if [[ "$CLUSTER_EXISTS" == false ]]; then
    log "Creating cluster $CLUSTER_NAME"
    kind create cluster --name "$CLUSTER_NAME" --config "$GENERATED/kind-config.yaml" \
        --kubeconfig "$TMP/kubeconfig" --wait 120s
fi
kind get kubeconfig --name "$CLUSTER_NAME" > "$TMP/kubeconfig"
K=(kubectl --kubeconfig "$TMP/kubeconfig" --context "$CONTEXT")
KN=("${K[@]}" -n "$NAMESPACE")
"${K[@]}" wait --for=condition=Ready "node/$NODE" --timeout=120s

log "Building PHP image"
# The current Dockerfile uses no local COPY/ADD. An empty build context avoids
# sending .env, source code and vendor to the builder.
docker build --platform "$PLATFORM" -t "$AGENT_IMAGE" - < "$AGENT_PROJECT_PATH/Dockerfile"

log "Preparing Qdrant image"
if ! docker image inspect --platform "$PLATFORM" "$QDRANT_IMAGE" >/dev/null 2>&1; then
    docker pull --platform "$PLATFORM" "$QDRANT_IMAGE"
fi

import_image() {
    log "Importing $1 ($PLATFORM)"
    docker image save --platform "$PLATFORM" "$1" |
        docker exec --privileged -i "$NODE" \
            ctr --namespace=k8s.io images import --platform "$PLATFORM" --snapshotter=overlayfs -
}
import_image "$AGENT_IMAGE"
import_image "$QDRANT_IMAGE"

log "Applying namespace, Secret and Qdrant manifests"
"${K[@]}" apply -f "$K8S_DIR/namespace.yaml"
"${KN[@]}" create secret generic agent-env --from-env-file="$AGENT_PROJECT_PATH/.env" \
    --dry-run=client -o yaml | "${KN[@]}" apply -f -
"${KN[@]}" apply -f "$K8S_DIR/qdrant-service.yaml"
"${KN[@]}" apply -f "$K8S_DIR/qdrant-statefulset.yaml"
"${KN[@]}" rollout status statefulset/qdrant --timeout=180s

log "Deploying agent"
existing_agent=$("${KN[@]}" get deployment ai-agent --ignore-not-found -o name)
"${KN[@]}" apply -f "$GENERATED/agent-deployment.yaml"
# A mutable local image tag and Secret-backed environment require Pod
# replacement to guarantee updated image and environment on repeated setup.
if [[ -n "$existing_agent" ]]; then
    "${KN[@]}" rollout restart deployment/ai-agent
fi
"${KN[@]}" rollout status deployment/ai-agent --timeout=180s

log "Installing Composer dependencies into the mounted project"
"${KN[@]}" exec deployment/ai-agent -- composer install --no-interaction --prefer-dist

log "Smoke checks"
"${KN[@]}" exec deployment/ai-agent -- php -v
"${KN[@]}" exec deployment/ai-agent -- curl -fsS --max-time 10 http://qdrant:6333/readyz
printf '\n'
if "${KN[@]}" exec deployment/ai-agent -- curl -fsS --max-time 10 \
    http://host.docker.internal:11434/api/tags >/dev/null; then
    log "Ollama API reachable."
else
    printf 'WARNING: Ollama API not reachable. Check its listen address and OLLAMA_HOST_IP. Cloud providers may still work.\n' >&2
fi
"${KN[@]}" get pods,pvc
log "Setup complete. Existing Qdrant storage was not deleted."
printf 'To register the context for interactive use if needed:\n  kind export kubeconfig --name %s\n' "$CLUSTER_NAME"
printf '  kubectl --context %s -n %s get pods\n' "$CONTEXT" "$NAMESPACE"
