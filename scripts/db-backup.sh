#!/usr/bin/env bash
set -euo pipefail

# Backup ElecWeb HUIT MySQL 8.4 database with explicit target selection.
# Usage:
#   ./scripts/db-backup.sh [--target=host|docker-compose|podman] [database_name] [output_file.sql.gz]
# Security & integrity:
# - Uses umask 077 before creating temp/output files.
# - Writes to a temporary file with trap cleanup on failure, validates gzip integrity,
#   refuses to overwrite an existing destination file, and atomically renames.
# - Explicit target selection via --target or DB_BACKUP_TARGET in .env (default: host);
#   never silently ignores DB_HOST/DB_PORT.
# - Never prints credentials.

umask 077

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
ENV_FILE="${PROJECT_DIR}/.env"

if [[ ! -f "${ENV_FILE}" ]]; then
  echo "Error: .env not found in ${PROJECT_DIR}. Copy .env.example and set local passwords first." >&2
  exit 1
fi

read_env() {
  local key="$1"
  local line
  line="$(grep -E "^${key}=" "${ENV_FILE}" | tail -n 1 || true)"
  line="${line#*=}"
  line="${line%\"}"
  line="${line#\"}"
  line="${line%\'}"
  line="${line#\'}"
  printf '%s' "${line}"
}

TARGET=""
POSITIONAL=()

for arg in "$@"; do
  case "${arg}" in
    --target=*)
      TARGET="${arg#*=}"
      ;;
    --help|-h)
      echo "Usage: $0 [--target=host|docker-compose|podman] [database_name] [output_file.sql.gz]"
      exit 0
      ;;
    -*)
      echo "Error: Unknown option '${arg}'." >&2
      exit 1
      ;;
    *)
      POSITIONAL+=("${arg}")
      ;;
  esac
done

TARGET="${TARGET:-$(read_env DB_BACKUP_TARGET)}"
TARGET="${TARGET:-host}"

DB_NAME="${POSITIONAL[0]:-$(read_env DB_DATABASE)}"
DB_NAME="${DB_NAME:-elecweb_huit}"
DB_USER="$(read_env DB_USERNAME)"
DB_USER="${DB_USER:-elecweb_app}"
DB_PASS="$(read_env DB_PASSWORD)"
DB_HOST_VAL="$(read_env DB_HOST)"
DB_HOST_VAL="${DB_HOST_VAL:-127.0.0.1}"
DB_PORT_VAL="$(read_env DB_PORT)"
DB_PORT_VAL="${DB_PORT_VAL:-3307}"
CONTAINER_NAME="$(read_env DB_CONTAINER_NAME)"
CONTAINER_NAME="${CONTAINER_NAME:-elecweb-huit-mysql}"

if [[ -z "${DB_PASS}" ]]; then
  echo "Error: DB_PASSWORD is empty in .env." >&2
  exit 1
fi

if [[ ! "${DB_NAME}" =~ ^[a-zA-Z0-9_]+$ ]]; then
  echo "Error: Invalid database identifier '${DB_NAME}'." >&2
  exit 1
fi

BACKUP_DIR="${PROJECT_DIR}/storage/backups"
mkdir -p "${BACKUP_DIR}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
OUTPUT_FILE="${POSITIONAL[1]:-${BACKUP_DIR}/${DB_NAME}_${TIMESTAMP}.sql.gz}"

if [[ -e "${OUTPUT_FILE}" ]]; then
  echo "Error: Destination file already exists (refusing to overwrite): ${OUTPUT_FILE}" >&2
  exit 1
fi

mkdir -p "$(dirname "${OUTPUT_FILE}")"
TMP_FILE="$(mktemp "${OUTPUT_FILE}.tmp.XXXXXX")"

cleanup() {
  if [[ -n "${TMP_FILE:-}" && -f "${TMP_FILE}" ]]; then
    rm -f "${TMP_FILE}"
  fi
}
trap cleanup EXIT INT TERM

DUMP_FLAGS=(
  --single-transaction
  --quick
  --routines
  --triggers
  --hex-blob
  --set-gtid-purged=OFF
  --default-character-set=utf8mb4
  --no-tablespaces
)

case "${TARGET}" in
  host)
    if ! command -v mysqldump >/dev/null 2>&1; then
      echo "Error: target=host requires local 'mysqldump' binary (connecting to ${DB_HOST_VAL}:${DB_PORT_VAL})." >&2
      exit 1
    fi
    MYSQL_PWD="${DB_PASS}" mysqldump --protocol=TCP -h "${DB_HOST_VAL}" -P "${DB_PORT_VAL}" -u "${DB_USER}" "${DUMP_FLAGS[@]}" "${DB_NAME}" \
      | gzip -9 > "${TMP_FILE}"
    ;;
  docker-compose)
    if ! command -v docker >/dev/null 2>&1; then
      echo "Error: target=docker-compose requires 'docker' CLI." >&2
      exit 1
    fi
    docker compose -f "${PROJECT_DIR}/compose.yaml" exec -T \
      -e MYSQL_PWD="${DB_PASS}" \
      mysql mysqldump -h 127.0.0.1 -u "${DB_USER}" "${DUMP_FLAGS[@]}" "${DB_NAME}" \
      | gzip -9 > "${TMP_FILE}"
    ;;
  podman)
    if ! command -v podman >/dev/null 2>&1; then
      echo "Error: target=podman requires 'podman' CLI." >&2
      exit 1
    fi
    podman exec -i \
      -e MYSQL_PWD="${DB_PASS}" \
      "${CONTAINER_NAME}" mysqldump -h 127.0.0.1 -u "${DB_USER}" "${DUMP_FLAGS[@]}" "${DB_NAME}" \
      | gzip -9 > "${TMP_FILE}"
    ;;
  *)
    echo "Error: Unsupported target '${TARGET}'. Use one of: host, docker-compose, podman." >&2
    exit 1
    ;;
esac

if [[ ! -s "${TMP_FILE}" ]] || ! gzip -t "${TMP_FILE}" >/dev/null 2>&1; then
  echo "Error: Backup file verification failed (empty or invalid gzip)." >&2
  exit 1
fi

if [[ -e "${OUTPUT_FILE}" ]]; then
  echo "Error: Destination file appeared concurrently (refusing to overwrite): ${OUTPUT_FILE}" >&2
  exit 1
fi

mv -n "${TMP_FILE}" "${OUTPUT_FILE}"
TMP_FILE=""
chmod 600 "${OUTPUT_FILE}"
echo "Backup created (target=${TARGET}): ${OUTPUT_FILE}"
