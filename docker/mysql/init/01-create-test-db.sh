#!/usr/bin/env bash
set -euo pipefail

# Provision an isolated testing database for ElecWeb HUIT so automated tests
# against MySQL 8.4 never touch the primary application database.
TEST_DB="${MYSQL_TEST_DATABASE:-elecweb_huit_testing}"
APP_USER="${MYSQL_USER:-elecweb_app}"

if [[ ! "${TEST_DB}" =~ ^[a-zA-Z0-9_]+$ ]]; then
  echo "Invalid MYSQL_TEST_DATABASE identifier: ${TEST_DB}" >&2
  exit 1
fi

if [[ ! "${APP_USER}" =~ ^[a-zA-Z0-9_]+$ ]]; then
  echo "Invalid MYSQL_USER identifier: ${APP_USER}" >&2
  exit 1
fi

MYSQL_PWD="${MYSQL_ROOT_PASSWORD}" mysql -u root <<SQL
CREATE DATABASE IF NOT EXISTS \`${TEST_DB}\`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${TEST_DB}\`.* TO '${APP_USER}'@'%';
FLUSH PRIVILEGES;
SQL
