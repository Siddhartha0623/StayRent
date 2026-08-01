#!/bin/bash
# ============================================================
# StayRent - Database Restore Script
# ============================================================
# Usage: sudo bash deploy/restore.sh /var/backups/stayrent/stayrent_20260723_020000.sql.gz
#
# WARNING: This will DROP and recreate all tables in the target database.
# Make sure you have a backup before running this.
# ============================================================

set -euo pipefail

# ── Configuration ────────────────────────────────────────────
DB_NAME="${DB_NAME:-stayrent}"
DB_USER="${DB_USER:-root}"
BACKUP_FILE="${1:-}"

# ── Validate input ───────────────────────────────────────────
if [ -z "$BACKUP_FILE" ]; then
    echo "Usage: $0 <backup_file.sql.gz>"
    echo ""
    echo "Available backups:"
    ls -lh /var/backups/stayrent/stayrent_*.sql.gz 2>/dev/null || echo "  No backups found"
    exit 1
fi

if [ ! -f "$BACKUP_FILE" ]; then
    echo "ERROR: File not found: $BACKUP_FILE"
    exit 1
fi

# ── Confirm ──────────────────────────────────────────────────
echo "╔══════════════════════════════════════════════════════════╗"
echo "║  WARNING: This will OVERWRITE the '$DB_NAME' database  ║"
echo "╚══════════════════════════════════════════════════════════╝"
echo ""
echo "Backup file: $BACKUP_FILE"
echo "Target DB:   $DB_NAME"
echo ""
read -p "Type 'RESTORE' to confirm: " CONFIRM
if [ "$CONFIRM" != "RESTORE" ]; then
    echo "Aborted."
    exit 1
fi

# ── Restore ──────────────────────────────────────────────────
echo "[$(date)] Restoring from: $BACKUP_FILE"

if [[ "$BACKUP_FILE" == *.gz ]]; then
    gunzip -c "$BACKUP_FILE" | mysql -u "$DB_USER" "$DB_NAME"
else
    mysql -u "$DB_USER" "$DB_NAME" < "$BACKUP_FILE"
fi

echo "[$(date)] Restore complete"
echo "[$(date)] Verifying tables..."
mysql -u "$DB_USER" "$DB_NAME" -e "SHOW TABLES;" | head -20
