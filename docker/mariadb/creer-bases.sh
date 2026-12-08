#!/usr/bin/env bash
# Crée, au premier démarrage du conteneur MariaDB de Sail, les bases dont
# MyTBK a besoin en plus de la base principale :
#   - mytbk_mp       : base séparée du compte 2 (MP)
#   - mytbk_test     : base principale des tests automatiques
#   - mytbk_mp_test  : base MP des tests automatiques
set -e

mariadb --user=root --password="$MYSQL_ROOT_PASSWORD" <<-EOSQL
    CREATE DATABASE IF NOT EXISTS mytbk_mp;
    CREATE DATABASE IF NOT EXISTS mytbk_test;
    CREATE DATABASE IF NOT EXISTS mytbk_mp_test;
    GRANT ALL PRIVILEGES ON \`mytbk%\`.* TO '$MYSQL_USER'@'%';
    FLUSH PRIVILEGES;
EOSQL
