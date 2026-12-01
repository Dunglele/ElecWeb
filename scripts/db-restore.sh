#!/usr/bin/env bash
set -euo pipefail

# Restore an ElecWeb HUIT MySQL 8.4 backup (.sql or .sql.gz) with explicit target selection.
# Usage:
#   ./scripts/db-restore.sh [--target=host|docker-compose|podman] <backup_file> [target_database] --confirm-restore
# Safety:
# - Requires explicit --confirm-restore flag.
# - Explicit target selection via --target or DB_BACKUP_TARGET in .env (default: host);
#   never silently ignores DB_HOST/DB_PORT.
# - Never prints credentials.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
ENV_FILE="${PROJECT_DIR}/.env"

if [[ ! -f "${ENV_FILE}" ]]; then
  echo "Error: .env not found in ${PROJECT_DIR}." >&2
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
CONFIRMED=false
POSITIONAL=()

for arg in "$@"; do
  case "${arg}" in
    --target=*)
      TARGET="${arg#*=}"
      ;;
    --confirm-restore)
      CONFIRMED=true
      ;;
    --help|-h)
      echo "Usage: $0 [--target=host|docker-compose|podman] <backup_file.sql|.sql.gz> [target_database] --confirm-restore"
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

if [[ ${#POSITIONAL[@]} -lt 1 ]]; then
  echo "Usage: $0 [--target=host|docker-compose|podman] <backup_file.sql|.sql.gz> [target_database] --confirm-restore" >&2
  exit 1
fi

if [[ "${CONFIRMED}" != "true" ]]; then
  echo "Refusing to restore without --confirm-restore flag." >&2
  exit 1
fi

BACKUP_FILE="${POSITIONAL[0]}"
TARGET_DB="${POSITIONAL[1]:-$(read_env DB_DATABASE)}"
TARGET_DB="${TARGET_DB:-elecweb_huit}"

if [[ ! -f "${BACKUP_FILE}" ]]; then
  echo "Error: Backup file not found: ${BACKUP_FILE}" >&2
  exit 1
fi

TARGET="${TARGET:-$(read_env DB_BACKUP_TARGET)}"
TARGET="${TARGET:-host}"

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

if [[ ! "${TARGET_DB}" =~ ^[a-zA-Z0-9_]+$ ]]; then
  echo "Error: Invalid target database identifier '${TARGET_DB}'." >&2
  exit 1
fi

# Integrity gate BEFORE any SQL mutation: verify gzip stream & CRC completely
# so a corrupted archive never partially mutates the target database.
if [[ "${BACKUP_FILE}" == *.gz ]]; then
  if ! gzip -t "${BACKUP_FILE}" >/dev/null 2>&1; then
    echo "Error: Corrupted or invalid gzip archive (aborting before DB mutation): ${BACKUP_FILE}" >&2
    exit 1
  fi
fi

stream_backup() {
  if [[ "${BACKUP_FILE}" == *.gz ]]; then
    gzip -dc "${BACKUP_FILE}"
  else
    cat "${BACKUP_FILE}"
  fi
}

case "${TARGET}" in
  host)
    if ! command -v mysql >/dev/null 2>&1; then
      echo "Error: target=host requires local 'mysql' client (connecting to ${DB_HOST_VAL}:${DB_PORT_VAL})." >&2
      exit 1
    fi
    stream_backup | MYSQL_PWD="${DB_PASS}" mysql --protocol=TCP --default-character-set=utf8mb4 -h "${DB_HOST_VAL}" -P "${DB_PORT_VAL}" -u "${DB_USER}" "${TARGET_DB}"
    ;;
  docker-compose)
    if ! command -v docker >/dev/null 2>&1; then
      echo "Error: target=docker-compose requires 'docker' CLI." >&2
      exit 1
    fi
    stream_backup | docker compose -f "${PROJECT_DIR}/compose.yaml" exec -T \
      -e MYSQL_PWD="${DB_PASS}" \
      mysql mysql --default-character-set=utf8mb4 -h 127.0.0.1 -u "${DB_USER}" "${TARGET_DB}"
    ;;
  podman)
    if ! command -v podman >/dev/null 2>&1; then
      echo "Error: target=podman requires 'podman' CLI." >&2
      exit 1
    fi
    stream_backup | podman exec -i \
      -e MYSQL_PWD="${DB_PASS}" \
      "${CONTAINER_NAME}" mysql --default-character-set=utf8mb4 -h 127.0.0.1 -u "${DB_USER}" "${TARGET_DB}"
    ;;
  *)
    echo "Error: Unsupported target '${TARGET}'. Use one of: host, docker-compose, podman." >&2
    exit 1
    ;;
esac

echo "Restore completed (target=${TARGET}) into database '${TARGET_DB}' from '${BACKUP_FILE}'."
