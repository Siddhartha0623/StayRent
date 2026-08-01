#!/bin/bash
# ============================================================
# StayRent - Database Backup Script
# ============================================================
# Usage: sudo bash deploy/backup.sh
# Cron:  0 2 * * * root /var/www/stayrent/deploy/backup.sh
# ============================================================

set -euo pipefail

# ── Configuration ────────────────────────────────────────────
DB_NAME="${DB_NAME:-stayrent}"
DB_USER="${DB_USER:-root}"
BACKUP_DIR="/var/backups/stayrent"
RETENTION_DAYS=30
DATE=$(date +%Y%m%d_%H%M%S)
FILENAME="stayrent_${DATE}.sql.gz"

# ── Create backup directory ──────────────────────────────────
mkdir -p "$BACKUP_DIR"

# ── Dump and compress ────────────────────────────────────────
echo "[$(date)] Starting backup: $FILENAME"
mysqldump -u "$DB_USER" "$DB_NAME" \
    --single-transaction \
    --routines \
    --triggers \
    --events \
    --add-drop-table \
    --extended-insert \
    --quick \
    2>/dev/null | gzip > "$BACKUP_DIR/$FILENAME"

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
DELETED=$(find "$BACKUP_DIR" -name "stayrent_*.sql.gz" -mtime +"$RETENTION_DAYS" -delete -print | wc -l)
echo "[$(date)] Cleaned up $DELETED old backups (older than $RETENTION_DAYS days)"

# ── List current backups ─────────────────────────────────────
echo "[$(date)] Current backups:"
ls -lh "$BACKUP_DIR"/stayrent_*.sql.gz 2>/dev/null | tail -5

echo "[$(date)] Backup complete"
