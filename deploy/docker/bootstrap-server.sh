#!/usr/bin/env bash
# One-time setup of a DigitalOcean droplet for Soldly's Docker deploy (Sprint 18.7).
# Run as root on the droplet:
#
#   curl -fsSL https://raw.githubusercontent.com/srinivas182/Soldly-Wes/main/deploy/docker/bootstrap-server.sh \
#     | bash -s -- soldsolo.com.au you@example.com
#
# It stops and disables CloudPanel and the web, database and cache services it installed (they
# are not uninstalled, so this can be undone), installs Docker, creates a "deploy" user for
# GitHub Actions with its own SSH key, opens ports 80 and 443, adds swap, and writes
# /opt/soldly/.env with fresh secrets. Safe to run again: it never overwrites an existing .env.
set -euo pipefail

# (No apostrophes inside these ${...:?} messages: bash reads one as an opening quote.)
USAGE="usage: bootstrap-server.sh <domain> <email for certificate notices>"
DOMAIN="${1:?$USAGE}"
ACME_EMAIL="${2:?$USAGE}"
REPO_RAW="https://raw.githubusercontent.com/srinivas182/Soldly-Wes/main/deploy/docker"
APP_DIR=/opt/soldly

[ "$(id -u)" -eq 0 ] || { echo "Run this as root."; exit 1; }
log() { printf '\n==> %s\n' "$*"; }

log "Stopping CloudPanel and its services"
SERVICES=$(systemctl list-unit-files --type=service --no-legend 2>/dev/null | awk '{print $1}' \
    | grep -E '^(clp[^.]*|nginx|apache2|mysql|mariadb|php[0-9.]+-fpm|varnish|proftpd|pure-ftpd|redis-server|memcached|elasticsearch)\.service$' || true)
for s in $SERVICES; do
    systemctl disable --now "$s" >/dev/null 2>&1 && echo "  stopped and disabled $s" || true
done
# Anything still holding the web ports?
if ss -ltnp 2>/dev/null | grep -E ':(80|443)\s' ; then
    echo "Something above is still using port 80 or 443. Stop it, then run this script again."
    exit 1
fi

log "Installing Docker"
if ! command -v docker >/dev/null 2>&1; then
    curl -fsSL https://get.docker.com | sh
fi
systemctl enable --now docker
docker compose version

log "Adding 2 GB of swap"
if ! swapon --show | grep -q /swapfile; then
    fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
    grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

log "Opening ports 80 and 443"
if command -v ufw >/dev/null 2>&1 && ufw status | grep -q 'Status: active'; then
    ufw allow OpenSSH >/dev/null
    ufw allow 80/tcp >/dev/null
    ufw allow 443/tcp >/dev/null
    ufw allow 443/udp >/dev/null
    # CloudPanel's admin ports
    ufw delete allow 8443/tcp >/dev/null 2>&1 || true
    ufw delete allow 8433:8443/tcp >/dev/null 2>&1 || true
    ufw status
else
    echo "  ufw is not active; check the DigitalOcean cloud firewall allows 22, 80 and 443."
fi

log "Creating the deploy user for GitHub Actions"
id deploy >/dev/null 2>&1 || useradd --create-home --shell /bin/bash deploy
usermod -aG docker deploy
install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
if [ ! -f /home/deploy/.ssh/github_actions ]; then
    sudo -u deploy ssh-keygen -q -t ed25519 -N '' -C "github-actions@${DOMAIN}" -f /home/deploy/.ssh/github_actions
    cat /home/deploy/.ssh/github_actions.pub >> /home/deploy/.ssh/authorized_keys
fi
chown deploy:deploy /home/deploy/.ssh/authorized_keys && chmod 600 /home/deploy/.ssh/authorized_keys

log "Preparing ${APP_DIR}"
install -d -o deploy -g deploy "$APP_DIR" "$APP_DIR/backups"
# A .env left half-written by an earlier failed run (placeholders still in it) is rebuilt.
if [ -f "$APP_DIR/.env" ] && grep -q '^[^#]*__[A-Z_]*__' "$APP_DIR/.env"; then
    rm -f "$APP_DIR/.env"
fi
if [ ! -f "$APP_DIR/.env" ]; then
    SERVER_IP=$(curl -fsS https://api.ipify.org || hostname -I | awk '{print $1}')
    curl -fsSL "$REPO_RAW/env.production.example" -o "$APP_DIR/.env"
    sed -i \
        -e "s|__DOMAIN__|${DOMAIN}|g" \
        -e "s|__ACME_EMAIL__|${ACME_EMAIL}|g" \
        -e "s|__SERVER_IP__|${SERVER_IP}|g" \
        -e "s|__APP_KEY__|base64:$(openssl rand -base64 32)|" \
        -e "s|__TLS_ASK_KEY__|$(openssl rand -hex 32)|" \
        -e "s|__DB_PASSWORD__|$(openssl rand -hex 24)|" \
        -e "s|__REDIS_PASSWORD__|$(openssl rand -hex 24)|" \
        "$APP_DIR/.env"
    if grep -q '^[^#]*__[A-Z_]*__' "$APP_DIR/.env"; then
        echo "Some settings in $APP_DIR/.env were not filled in:"; grep -n '^[^#]*__[A-Z_]*__' "$APP_DIR/.env"; exit 1
    fi
    echo "  wrote ${APP_DIR}/.env (demo mode on; edit it to change settings)"
else
    echo "  ${APP_DIR}/.env already exists; left as it is"
fi
chown deploy:deploy "$APP_DIR/.env" && chmod 600 "$APP_DIR/.env"

cat <<DONE

============================================================================================
Server ready. Next steps:

1. DNS for ${DOMAIN}: add A records pointing at $(curl -fsS https://api.ipify.org 2>/dev/null || echo 'this droplet'):
     @   www   homes   developers   edge   *   (the * covers every agency storefront)

2. GitHub, repo Settings > Secrets and variables > Actions > New repository secret:
     DEPLOY_HOST     $(curl -fsS https://api.ipify.org 2>/dev/null || echo '<droplet IP>')
     DEPLOY_USER     deploy
     DEPLOY_SSH_KEY  the whole private key below, including the BEGIN and END lines

$(cat /home/deploy/.ssh/github_actions)

3. In GitHub, Actions > Deploy > Run workflow (or merge anything to main).
   The first deploy also builds the demo world; see docs/deploy/docker.md.
============================================================================================
DONE
