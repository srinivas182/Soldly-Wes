#!/usr/bin/env bash
# Installs the droplet's scheduled jobs for the deploy user (Sprint 22.3). Safe to run again;
# deploy.sh runs it on every deploy. Times are UTC: 16:30 UTC is 2:30 or 3:30 am in Sydney.
set -euo pipefail
DIR="$(cd "$(dirname "$0")" && pwd)"
MARK='# soldsolo-backups'
{
    crontab -l 2>/dev/null | grep -v "$MARK" || true
    echo "30 16 * * * $DIR/backup.sh >> $DIR/backups/backup.log 2>&1 $MARK"
    echo "15 18 1 * * $DIR/restore.sh --test >> $DIR/backups/restore-test.log 2>&1 $MARK"
} | crontab -
echo "Nightly backup and monthly restore test scheduled."
