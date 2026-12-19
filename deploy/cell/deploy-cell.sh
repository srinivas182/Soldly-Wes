#!/usr/bin/env bash
# Sprint 49.1: deploys a new version to every node of a cell, one node at a time.
#   NODES="10.11.0.5 10.11.0.6" ./deploy-cell.sh <image tag>
# Migrations run once, first, from node 1 (they are written to work with the old code too).
# Each node is replaced in turn and must answer /health before the next; the load balancer keeps
# sending visitors to the healthy nodes meanwhile. A node that fails goes back to the old version
# and the deploy stops, leaving the rest on the old version.
set -euo pipefail
TAG="${1:?usage: deploy-cell.sh <image tag>}"
read -r -a NODE_LIST <<< "${NODES:?set NODES to the private addresses of the app nodes, node 1 first}"
SSH_USER="${SSH_USER:-deploy}"
DIR=/opt/soldly

on() { ssh -o BatchMode=yes "${SSH_USER}@$1" "cd ${DIR} && $2"; }

echo "==> Pulling ${TAG} on every node"
for node in "${NODE_LIST[@]}"; do
    on "$node" "IMAGE_TAG='${TAG}' docker compose -f compose.node.yml pull app"
done

echo "==> Running migrations from ${NODE_LIST[0]}"
on "${NODE_LIST[0]}" "IMAGE_TAG='${TAG}' docker compose -f compose.node.yml run --rm --no-deps app php artisan migrate --force --database=owner"
# Sprint 49.3: the edge routing map from the cell directory, copied to every node before it restarts.
on "${NODE_LIST[0]}" "IMAGE_TAG='${TAG}' docker compose -f compose.node.yml run --rm --no-deps -T app php artisan soldly:cells:edge-map > cells.caddy.new && mv cells.caddy.new cells.caddy && cat cells.caddy" > /tmp/cells.caddy
for node in "${NODE_LIST[@]:1}"; do
    on "$node" "cat > cells.caddy" < /tmp/cells.caddy
done

for i in "${!NODE_LIST[@]}"; do
    node="${NODE_LIST[$i]}"
    profile=""
    [ "$i" = 0 ] && profile="--profile scheduler"   # the scheduler runs on node 1 only
    previous="$(on "$node" "cat .deployed 2>/dev/null || true")"
    echo "==> ${node}: starting ${TAG}"
    on "$node" "IMAGE_TAG='${TAG}' docker compose -f compose.node.yml ${profile} up -d --remove-orphans"
    healthy=no
    for _ in $(seq 1 30); do
        if on "$node" "docker compose -f compose.node.yml exec -T app curl -fsS --max-time 5 http://127.0.0.1:8000/health" >/dev/null 2>&1; then
            healthy=yes
            break
        fi
        sleep 4
    done
    if [ "$healthy" != yes ]; then
        echo "==> ${node} is not healthy: back to ${previous:-the old version}, deploy stopped"
        [ -n "$previous" ] && on "$node" "IMAGE_TAG='${previous}' docker compose -f compose.node.yml ${profile} up -d --remove-orphans"
        exit 1
    fi
    on "$node" "echo '${TAG}' > .deployed"
done
echo "==> Cell deployed: ${TAG}"
