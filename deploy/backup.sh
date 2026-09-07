#!/bin/bash
# ============================================================
# StayRent - Database Backup Script
# ============================================================
# Usage: sudo bash deploy/backup.sh
# Cron:  0 2 * * * root /var/www/stayrent/deploy/backup.sh
#
# Credentials: non-interactive (cron) runs need either
#   - export PGPASSWORD='...' before running, or
#   - a ~/.pgpass file with:  localhost:5432:stayrent:stayrent_app:<password>
# ============================================================

set -euo pipefail

# ── Configuration ────────────────────────────────────────────
DB_NAME="${DB_NAME:-stayrent}"
DB_USER="${DB_USER:-stayrent_app}"
BACKUP_DIR="/var/backups/stayrent"
RETENTION_DAYS=30
DATE=$(date +%Y%m%d_%H%M%S)
FILENAME="stayrent_${DATE}.dump"

# ── Create backup directory ──────────────────────────────────
mkdir -p "$BACKUP_DIR"

# ── Dump (PostgreSQL custom format, natively compressed) ─────
echo "[$(date)] Starting backup: $FILENAME"
pg_dump -h localhost -p 5432 -U "$DB_USER" "$DB_NAME" \
    --format=custom \
    --no-owner \
    --no-privileges \
    --file="$BACKUP_DIR/$FILENAME"

# ── Verify backup ────────────────────────────────────────────
FILESIZE=$(stat -f%z "$BACKUP_DIR/$FILENAME" 2>/dev/null || stat -c%s "$BACKUP_DIR/$FILENAME" 2>/dev/null || echo "0")
if [ "$FILESIZE" -gt 100 ]; then
    echo "[$(date)] Backup successful: $FILENAME ($FILESIZE bytes)"
else
    echo "[$(date)] ERROR: Backup file is too small ($FILESIZE bytes) — possible failure"
    rm -f "$BACKUP_DIR/$FILENAME"
    exit 1
fi

# ── Cleanup old backups ─────────────────────────────────────
DELETED=$(find "$BACKUP_DIR" -name "stayrent_*.dump" -mtime +"$RETENTION_DAYS" -delete -print | wc -l)
echo "[$(date)] Cleaned up $DELETED old backups (older than $RETENTION_DAYS days)"

# ── List current backups ─────────────────────────────────────
echo "[$(date)] Current backups:"
ls -lh "$BACKUP_DIR"/stayrent_*.dump 2>/dev/null | tail -5

echo "[$(date)] Backup complete"
