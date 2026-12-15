#!/usr/bin/env bash
# Déploiement VOX TECH GLOBAL — LWS mutualisé
#
# Prérequis :
#   - SSH activé sur l'hébergement LWS (offre > Perso) :
#       LWS Panel → Hébergement → SSH, noter l'utilisateur et le port.
#   - Composer disponible sur le serveur (sinon utiliser --no-dev en local
#     et envoyer vendor/, ou composer via l'interface LWS).
#
# Usage :
#   DEPLOY_HOST=ssh.user@serveur.lws.fr DEPLOY_PORT=22 \
#   DEPLOY_PATH=/home/user/public_html/voxtechglobal.com \
#   ./deploy/deploy.sh
#
# Sans SSH : envoyer le contenu du dépôt par FTP/SFTP vers DEPLOY_PATH,
# puis exécuter à la main les commandes "artisan" listées à la fin.

set -euo pipefail

DEPLOY_HOST="${DEPLOY_HOST:?Définir DEPLOY_HOST (ex: user@serveur.lws.fr)}"
DEPLOY_PORT="${DEPLOY_PORT:-22}"
DEPLOY_PATH="${DEPLOY_PATH:?Définir DEPLOY_PATH (dossier du site sur LWS)}"
APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"

echo "==> Synchronisation des fichiers vers $DEPLOY_HOST:$DEPLOY_PATH"
rsync -az --delete \
  --exclude='.git' --exclude='.env' --exclude='.env.save' --exclude='/.htaccess' --exclude='/public/.htaccess' --exclude='/storage/app' --exclude='.env.backup' --exclude='.env.production' \
  --exclude='vendor' --exclude='node_modules' \
  --exclude='public/storage' --exclude='storage/logs/*' \
  --exclude='storage/framework/cache/*' --exclude='storage/framework/sessions/*' \
  --exclude='storage/framework/views/*' --exclude='storage/pail' \
  --exclude='.phpunit.result.cache' --exclude='.phpunit.cache' --exclude='.DS_Store' \
  --exclude='deploy/exports' \
  -e "ssh -p $DEPLOY_PORT" \
  "$APP_DIR/" "$DEPLOY_HOST:$DEPLOY_PATH/"

echo "==> Commandes à exécuter sur le serveur (SSH ou cron LWS)"
cat <<EOF
  cd $DEPLOY_PATH
  composer install --no-dev --optimize-autoloader
  cp .env.production.example .env   # puis remplir les valeurs LWS
  php artisan key:generate --force
  php artisan migrate --force
  php artisan storage:link
  php artisan config:cache && php artisan route:cache && php artisan view:cache
  php artisan queue:restart   # si un worker tourne
EOF

echo "==> Cron LWS (Panel → Tâches planifiées), toutes les minutes :"
echo "  * * * * * cd $DEPLOY_PATH && php artisan schedule:run >> /dev/null 2>&1"

echo "==> Important : le document root du domaine doit pointer sur $DEPLOY_PATH/public"
echo "    (LWS Panel → domaine → dossier racine, ou .htaccess à la racine"
echo "     redirigeant vers public/). Ne jamais exposer le dossier parent."
