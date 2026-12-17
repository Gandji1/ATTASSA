#!/bin/bash
# Installation initiale (serveur classique). Ne remplace jamais un .env existant.
set -e
echo "🛠️ Configuration initiale Attasa Book..."

[ -f .env ] || cp .env.example .env
grep -q '^APP_KEY=.\+' .env || php artisan key:generate

# Le lien public/storage ne sert qu'avec le disque média local.
if ! grep -q '^MEDIA_DISK=s3' .env; then
    php artisan storage:link || true
fi

mkdir -p storage/logs storage/framework/{cache,sessions,views} public/images
php artisan migrate --force
php artisan db:seed --force

echo "✅ Setup terminé !"
echo "👤 Admin : admin@attasabook.com (mot de passe : ADMIN_PASSWORD du .env)"
echo ""
echo "⚠️  Il reste à lancer en permanence (systemd, Supervisor ou Coolify) :"
echo "   php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600"
echo "   php artisan schedule:work"
echo "   php artisan reverb:start --host=0.0.0.0 --port=8080"
