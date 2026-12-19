#!/usr/bin/env bash
# Mise à jour d'un serveur classique (hors Docker/Coolify : voir README, « Déploiement sur Coolify »).
#   DEPLOY_DIR=/var/www/attasabook DEPLOY_BRANCH=main bash scripts/deploy.sh
#   BUILD_ASSETS=1 : recompile le CSS/JS (inutile en général : public/build est versionné)
set -euo pipefail

DEPLOY_DIR="${DEPLOY_DIR:-$(cd "$(dirname "$0")/.." && pwd)}"
DEPLOY_BRANCH="${DEPLOY_BRANCH:-main}"
cd "$DEPLOY_DIR"

echo "🚀 Déploiement Attasa Book ($DEPLOY_BRANCH) dans $DEPLOY_DIR"

# Si une étape échoue, le site ne reste pas en maintenance.
trap 'echo "❌ Échec du déploiement : remise en ligne du site (version précédente du code)."; php artisan up || true' ERR

php artisan down --retry=60

git fetch origin "$DEPLOY_BRANCH"
git checkout "$DEPLOY_BRANCH"
git merge --ff-only "origin/$DEPLOY_BRANCH"

composer install --no-dev --optimize-autoloader --no-interaction

if [ "${BUILD_ASSETS:-0}" = "1" ]; then
    npm ci && npm run build
fi

php artisan migrate --force --no-interaction
php artisan optimize

# Les processus longs rechargent le nouveau code.
php artisan queue:restart
php artisan reverb:restart || true
command -v systemctl >/dev/null && sudo systemctl reload php8.3-fpm nginx || true

php artisan up
trap - ERR
echo "🎉 Déploiement terminé."
