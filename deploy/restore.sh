#!/bin/bash
# ============================================================
# StayRent - Database Restore Script
# ============================================================
# Usage: sudo bash deploy/restore.sh /var/backups/stayrent/stayrent_20260723_020000.dump
#
# Credentials: non-interactive runs need either
#   - export PGPASSWORD='...' before running, or
#   - a ~/.pgpass file with:  localhost:5432:stayrent:stayrent_app:<password>
#
# WARNING: This will DROP and recreate all tables in the target database.
# Make sure you have a backup before running this.
# ============================================================

set -euo pipefail

# ── Configuration ────────────────────────────────────────────
DB_NAME="${DB_NAME:-stayrent}"
DB_USER="${DB_USER:-stayrent_app}"
BACKUP_FILE="${1:-}"

# ── Validate input ───────────────────────────────────────────
if [ -z "$BACKUP_FILE" ]; then
    echo "Usage: $0 <backup_file.dump|backup_file.sql.gz>"
    echo ""
    echo "Available backups:"
    ls -lh /var/backups/stayrent/stayrent_*.dump /var/backups/stayrent/stayrent_*.sql.gz 2>/dev/null || echo "  No backups found"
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

if [[ "$BACKUP_FILE" == *.dump ]]; then
    pg_restore --clean --if-exists --no-owner --no-privileges \
        -h localhost -U "$DB_USER" -d "$DB_NAME" "$BACKUP_FILE"
elif [[ "$BACKUP_FILE" == *.sql.gz ]]; then
    gunzip -c "$BACKUP_FILE" | psql -h localhost -U "$DB_USER" -d "$DB_NAME"
else
    echo "ERROR: Unsupported backup format. Expected .dump or .sql.gz"
    exit 1
fi

echo "[$(date)] Restore complete"
echo "[$(date)] Verifying tables..."
psql -h localhost -U "$DB_USER" -d "$DB_NAME" -c "\dt" | head -20
