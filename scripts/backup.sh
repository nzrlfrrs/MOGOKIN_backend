#!/usr/bin/env bash
# ==============================================================================
# MOGOKIN Database Backup Script (PostgreSQL / pg_dump)
# ==============================================================================
set -eo pipefail

BACKUP_DIR="${BACKUP_DIR:-./backups}"
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
RETENTION_DAYS="${RETENTION_DAYS:-14}"

# Muat variabel environment dari file .env jika tersedia
if [ -f .env ]; then
    export $(grep -v '^#' .env | grep -v '^\s*$' | xargs -d '\n')
fi

DB_CONTAINER="${DB_CONTAINER:-}"
if [ -z "${DB_CONTAINER}" ]; then
    DB_CONTAINER=$(docker ps --format '{{.Names}}' 2>/dev/null | grep -E 'mogokin.*db-1$' | head -n1 || true)
fi
DB_CONTAINER="${DB_CONTAINER:-mogokin_backend-db-1}"
DB_NAME="${DB_DATABASE:-mogokin_db}"
DB_USER="${DB_USERNAME:-mogokin_user}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-5432}"

mkdir -p "${BACKUP_DIR}"

BACKUP_FILE="${BACKUP_DIR}/mogokin_backup_${TIMESTAMP}.sql.gz"

echo "[$(date '+%Y-%m-%d %H:%M:%S')] Memulai proses backup database: ${DB_NAME}..."

# Prioritaskan backup via Docker container jika service database aktif
if docker ps --format '{{.Names}}' 2>/dev/null | grep -qx "${DB_CONTAINER}"; then
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] Melakukan backup via Docker container: ${DB_CONTAINER}..."
    docker exec "${DB_CONTAINER}" pg_dump -U "${DB_USER}" -d "${DB_NAME}" --clean --if-exists | gzip > "${BACKUP_FILE}"
elif command -v pg_dump > /dev/null 2>&1; then
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] Melakukan backup via pg_dump host..."
    PGPASSWORD="${DB_PASSWORD}" pg_dump -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d "${DB_NAME}" --clean --if-exists | gzip > "${BACKUP_FILE}"
else
    echo "[ERROR] pg_dump tidak ditemukan di host dan container ${DB_CONTAINER} tidak berjalan." >&2
    exit 1
fi

FILE_SIZE=$(du -h "${BACKUP_FILE}" | cut -f1)
echo "[$(date '+%Y-%m-%d %H:%M:%S')] Backup berhasil disimpan: ${BACKUP_FILE} (${FILE_SIZE})"

# Rotasi backup: Hapus file backup yang lebih tua dari RETENTION_DAYS
echo "[$(date '+%Y-%m-%d %H:%M:%S')] Membersihkan backup lebih dari ${RETENTION_DAYS} hari..."
find "${BACKUP_DIR}" -name "mogokin_backup_*.sql.gz" -type f -mtime +"${RETENTION_DAYS}" -exec rm -f {} \;

echo "[$(date '+%Y-%m-%d %H:%M:%S')] Backup selesai dan aman!"
