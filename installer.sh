#!/usr/bin/env bash
# Installation de MyTBK en local, en une commande : ./installer.sh
# Prérequis : Docker (sous Windows : Docker Desktop + WSL 2, et lancer ce
# script depuis le terminal Ubuntu de WSL). Voir LISEZMOI.md.
set -euo pipefail
cd "$(dirname "$0")"

echo "→ Dépendances PHP (dans un conteneur, rien à installer sur ton PC)"
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html \
    laravelsail/php84-composer:latest composer install --ignore-platform-reqs --no-interaction

if [ ! -f .env ]; then
    echo "→ Fichier .env créé à partir de .env.example"
    cp .env.example .env
fi

echo "→ Démarrage des conteneurs (site, MariaDB, Mailpit)"
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate --no-interaction

if ! grep -q '^MYTBK_PIN_CLE=.\+' .env; then
    echo "→ Clé secrète des PIN générée"
    cle=$(./vendor/bin/sail php -r 'echo bin2hex(random_bytes(32));')
    sed -i "s/^MYTBK_PIN_CLE=.*/MYTBK_PIN_CLE=$cle/" .env
fi

echo "→ Attente de MariaDB"
until ./vendor/bin/sail artisan db:show >/dev/null 2>&1; do sleep 2; done

echo "→ Base de données avec de fausses données"
./vendor/bin/sail artisan migrate:fresh --seed --no-interaction

echo "→ Interface (CSS / JS)"
./vendor/bin/sail npm ci
./vendor/bin/sail npm run build

echo
echo "C'est prêt : http://localhost"
echo "  admin@example.test / password      (admin iresam)"
echo "  zident.bb@example.test / password  (chef² du bb)"
echo "Mails envoyés par le site : http://localhost:8025"
