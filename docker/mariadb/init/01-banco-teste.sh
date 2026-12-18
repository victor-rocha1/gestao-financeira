#!/bin/bash
# Roda uma vez, quando o volume do banco é criado.
# Cria o banco dos testes e dá ao usuário do sistema acesso só a ele,
# além do gestao_financeira, que a imagem já cria com MARIADB_DATABASE.
set -euo pipefail

mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS gestao_financeira_teste CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON gestao_financeira_teste.* TO '${MARIADB_USER}'@'%';
FLUSH PRIVILEGES;
SQL
