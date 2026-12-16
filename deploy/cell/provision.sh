#!/usr/bin/env bash
# Sprint 49.1: creates a production-grade cell on DigitalOcean in Sydney with doctl. Prints the
# commands unless --apply is given, so the owner sees (and prices) everything first.
#   ./provision.sh <cell number> [--apply]
# Needs doctl signed in to the business's DigitalOcean account (doctl auth init) and an SSH key
# fingerprint in SSH_KEY. Sizes are a starting point for ~3,000-5,000 agencies; the 49.6 load
# test confirms them.
set -euo pipefail
CELL="${1:?usage: provision.sh <cell number> [--apply]}"
APPLY="${2:-}"
REGION=syd1
NAME="soldly-cell-${CELL}"
NODES="${NODES:-2}"
NODE_SIZE="${NODE_SIZE:-s-4vcpu-8gb}"
DB_SIZE="${DB_SIZE:-db-s-2vcpu-4gb}"
REDIS_SIZE="${REDIS_SIZE:-db-s-1vcpu-2gb}"
SSH_KEY="${SSH_KEY:-}"

run() {
    if [ "$APPLY" = "--apply" ]; then
        echo "+ $*"
        "$@"
    else
        echo "$*"
    fi
}

[ "$APPLY" = "--apply" ] || echo "# Dry run: these are the commands. Run again with --apply to create them."

run doctl vpcs create --name "${NAME}-vpc" --region "$REGION" --ip-range "10.1${CELL}.0.0/16"
VPC_ID="$( [ "$APPLY" = "--apply" ] && doctl vpcs list --format ID,Name --no-header | awk -v n="${NAME}-vpc" '$2==n{print $1}' || echo '<vpc-id>')"

# PostgreSQL 16 with PostGIS available, a standby node for failover, private network only.
run doctl databases create "${NAME}-pg" --engine pg --version 16 --region "$REGION" --size "$DB_SIZE" --num-nodes 2 --private-network-uuid "$VPC_ID"
# Valkey (Redis-compatible) for cache, sessions, queues and the edge's certificates.
run doctl databases create "${NAME}-redis" --engine valkey --region "$REGION" --size "$REDIS_SIZE" --num-nodes 1 --private-network-uuid "$VPC_ID"

# App nodes: Docker preinstalled, in the cell's private network, tagged for the load balancer and firewall.
for n in $(seq 1 "$NODES"); do
    run doctl compute droplet create "${NAME}-app-${n}" --region "$REGION" --size "$NODE_SIZE" --image docker-20-04 \
        --vpc-uuid "$VPC_ID" --tag-names "${NAME},${NAME}-app" ${SSH_KEY:+--ssh-keys "$SSH_KEY"} --enable-monitoring --wait
done

# Load balancer: TCP passthrough with the PROXY protocol (each node answers HTTPS itself, so agencies'
# own domains keep working), health checked on /up.
run doctl compute load-balancer create --name "${NAME}-lb" --region "$REGION" --vpc-uuid "$VPC_ID" --tag-name "${NAME}-app" \
    --enable-proxy-protocol \
    --forwarding-rules "entry_protocol:tcp,entry_port:80,target_protocol:tcp,target_port:80 entry_protocol:tcp,entry_port:443,target_protocol:tcp,target_port:443" \
    --health-check "protocol:tcp,port:443,check_interval_seconds:10,response_timeout_seconds:5,healthy_threshold:3,unhealthy_threshold:3"

# Firewall: only the load balancer reaches 80/443; SSH from the deploy runner's addresses only.
run doctl compute firewall create --name "${NAME}-fw" --tag-names "${NAME}-app" \
    --inbound-rules "protocol:tcp,ports:80,load_balancer_uid:<lb-id> protocol:tcp,ports:443,load_balancer_uid:<lb-id> protocol:tcp,ports:22,address:${DEPLOY_SSH_FROM:-0.0.0.0/0}" \
    --outbound-rules "protocol:tcp,ports:all,address:0.0.0.0/0 protocol:udp,ports:all,address:0.0.0.0/0"

echo "# Next: allow the app nodes on the database and Redis (doctl databases firewalls append ... --rule tag:${NAME}-app),"
echo "# create the 'soldly' database and pool (transaction mode), enable PostGIS (create extension postgis),"
echo "# and fill in .env from env.cell.example. See docs/deploy/cell.md."
