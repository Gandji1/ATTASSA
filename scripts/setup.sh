#!/bin/bash
set -e
echo "🛠️ Configuration initiale Attasa Book..."
cp .env.example .env
php artisan key:generate
php artisan storage:link
mkdir -p storage/logs storage/framework/{cache,sessions,views} public/images
php artisan migrate --seed
echo "✅ Setup terminé !"
echo "👤 Admin : admin@attasabook.com / Admin@2024!"
echo "👤 Demo  : demo@attasabook.com  / Demo@2024!"
