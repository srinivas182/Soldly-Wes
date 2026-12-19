#!/usr/bin/env bash
# Sprint 49.6: releases one image to every cell in waves, with a health gate between waves.
#
#   ./release-waves.sh <image tag>
#
# Reads cells.conf (next to this script, or CELLS_CONF): one line per cell,
#   <cell id> <wave> <node addresses, comma-separated, node 1 first>
# Waves:
#   0  internal cells (demo and test agencies): released, then must pass the gate.
#   1  the first customer cell: released, then watched for WATCH_MINUTES (default 30), checked
#      every CHECK_EVERY minutes (default 5).
#   2+ everyone else, BATCH cells at a time (default 3), each must pass the gate.
# A cell that fails goes back to the release it was on, and the release stops there, so a bad
# release only ever reaches cell 0 or the first customer cell. Database changes are two-step
# (add now, remove in a later release), so a cell on the old release keeps working.
#
# Settings: HQ_NODE (node 1 of the home cell; release statuses are recorded there for Admin → Cells),
# GATE_MINUTES (default 10), SSH_USER (default deploy). DRY_RUN=1 prints what would happen without
# connecting anywhere (FAKE_FAIL=<cell id> makes that cell fail its gate), for tests and rehearsals.
set -euo pipefail
cd "$(dirname "$0")"

TAG="${1:?usage: release-waves.sh <image tag>}"
CONF="${CELLS_CONF:-cells.conf}"
WATCH_MINUTES="${WATCH_MINUTES:-30}"
CHECK_EVERY="${CHECK_EVERY:-5}"
GATE_MINUTES="${GATE_MINUTES:-10}"
BATCH="${BATCH:-3}"
SSH_USER="${SSH_USER:-deploy}"
DRY_RUN="${DRY_RUN:-0}"
DIR=/opt/soldly

[ -f "$CONF" ] || { echo "No ${CONF}: list the cells as '<cell id> <wave> <nodes>'." >&2; exit 2; }

log() { printf '==> %s\n' "$*"; }

# Runs a command on a node (or prints it in a dry run).
on() {
    if [ "$DRY_RUN" = 1 ]; then
        echo "   [dry run] on $1: $2" >&2
        case "$2" in *".deployed"*) echo "${FAKE_PREVIOUS:-}" ;; esac
        return 0
    fi
    ssh -o BatchMode=yes "${SSH_USER}@$1" "cd ${DIR} && $2"
}

artisan() { on "$1" "docker compose -f compose.node.yml exec -T app php artisan $2"; }

report() { # cell status note
    [ -n "${HQ_NODE:-}" ] || [ "$DRY_RUN" = 1 ] || return 0
    artisan "${HQ_NODE:-hq}" "soldly:cells:release-report '$1' '${TAG}' '$2' --note='$3'" >/dev/null || true
    log "cell $1: $2${3:+ ($3)}"
}

declare -A NODES WAVE PREVIOUS
ORDER=()
while read -r cell wave nodes _; do
    [ -z "${cell}" ] || [ "${cell:0:1}" = "#" ] && continue
    NODES[$cell]="${nodes//,/ }"
    WAVE[$cell]="$wave"
    ORDER+=("$cell")
done < "$CONF"
[ "${#ORDER[@]}" -gt 0 ] || { echo "No cells in ${CONF}." >&2; exit 2; }

first_node() { echo "${NODES[$1]%% *}"; }

deploy() { # cell tag
    if [ "$DRY_RUN" = 1 ]; then
        echo "   [dry run] NODES=\"${NODES[$1]}\" ./deploy-cell.sh $2" >&2
        return 0
    fi
    NODES="${NODES[$1]}" SSH_USER="$SSH_USER" ./deploy-cell.sh "$2"
}

gate() { # cell minutes
    if [ "$DRY_RUN" = 1 ]; then
        echo "   [dry run] health gate on $1 over $2 minutes" >&2
        [ "${FAKE_FAIL:-}" != "$1" ]
        return
    fi
    artisan "$(first_node "$1")" "soldly:cells:release-health --minutes=$2"
}

pause() { [ "$DRY_RUN" = 1 ] || sleep "$1"; }

rollback_and_stop() { # cell why
    local cell="$1" why="$2" previous="${PREVIOUS[$1]:-}"
    if [ -n "$previous" ] && [ "$previous" != "$TAG" ]; then
        log "cell ${cell} failed (${why}): going back to ${previous}"
        if deploy "$cell" "$previous"; then
            report "$cell" rolled_back "$why"
        else
            report "$cell" failed "$why; the rollback also failed"
        fi
    else
        report "$cell" failed "$why"
    fi
    log "Release ${TAG} stopped. Cells not reached stay on their current release."
    exit 1
}

release_cell() { # cell
    local cell="$1"
    PREVIOUS[$cell]="$(on "$(first_node "$cell")" "cat .deployed 2>/dev/null || true")"
    report "$cell" deploying ""
    deploy "$cell" "$TAG" || rollback_and_stop "$cell" "a node did not come up healthy"
}

waves=$(for c in "${ORDER[@]}"; do echo "${WAVE[$c]}"; done | sort -n | uniq)
log "Releasing ${TAG} to ${#ORDER[@]} cells in waves: $(echo "$waves" | tr '\n' ' ')"

for wave in $waves; do
    cells=()
    for c in "${ORDER[@]}"; do [ "${WAVE[$c]}" = "$wave" ] && cells+=("$c"); done
    log "Wave ${wave}: ${cells[*]}"

    if [ "$wave" = 1 ]; then
        # The first customer cell: released alone and watched.
        for cell in "${cells[@]}"; do
            release_cell "$cell"
            report "$cell" watching "watched for ${WATCH_MINUTES} minutes"
            for ((waited = CHECK_EVERY; waited <= WATCH_MINUTES; waited += CHECK_EVERY)); do
                pause $((CHECK_EVERY * 60))
                gate "$cell" "$CHECK_EVERY" || rollback_and_stop "$cell" "failed the health gate after ${waited} minutes"
            done
            report "$cell" live ""
        done
        continue
    fi

    size=$([ "$wave" = 0 ] && echo "${#cells[@]}" || echo "$BATCH")
    for ((i = 0; i < ${#cells[@]}; i += size)); do
        batch=("${cells[@]:i:size}")
        for cell in "${batch[@]}"; do release_cell "$cell"; done
        pause $((GATE_MINUTES * 60))
        for cell in "${batch[@]}"; do
            gate "$cell" "$GATE_MINUTES" || rollback_and_stop "$cell" "failed the health gate"
            report "$cell" live ""
        done
    done
done

log "Release ${TAG} is live on every cell."
