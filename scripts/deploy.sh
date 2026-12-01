#!/bin/bash
set -e
echo "🚀 Déploiement Attasa Book..."
cd /var/www/attasabook

echo "📦 Mise en maintenance..."
php artisan down --retry=60

echo "📥 Pull des mises à jour..."
git pull origin main

echo "🔧 Dépendances PHP..."
composer install --no-dev --optimize-autoloader --no-interaction

echo "🎨 Build des assets..."
npm ci && npm run build

echo "🗄️ Migrations..."
php artisan migrate --force --no-interaction

echo "⚡ Optimisations..."
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan icons:cache 2>/dev/null || true

echo "🔄 Redémarrage des services..."
php artisan queue:restart
sudo systemctl reload php8.3-fpm
sudo systemctl reload nginx

echo "✅ Site en ligne !"
php artisan up
echo "🎉 Déploiement terminé avec succès !"
