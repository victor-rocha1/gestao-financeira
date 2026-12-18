#!/bin/bash
# Roda só na primeira vez que o volume é criado: o banco de teste, com acesso do mesmo usuário.
set -euo pipefail
mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS gestao_financeira_teste CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON gestao_financeira_teste.* TO '${MARIADB_USER}'@'%';
FLUSH PRIVILEGES;
SQL
