#!/usr/bin/env bash
# Point d'entrée unique de l'image Attasa Book.
#
#   CONTAINER_ROLE=web        PHP-FPM + nginx (migrations au démarrage)   [défaut]
#   CONTAINER_ROLE=reverb     serveur WebSocket Reverb
#   CONTAINER_ROLE=queue      worker de la file d'attente
#   CONTAINER_ROLE=scheduler  planificateur (schedule:work)
#
# Variables optionnelles :
#   RUN_MIGRATIONS=true|false  (web, défaut true)  exécute `migrate --force` avant de servir
#   DB_MIGRATION_HOST          hôte de connexion DIRECTE pour les migrations (Neon : sans « -pooler »)
#   RUN_SEEDERS=true|false     (web, défaut true)  rôles + réglages (idempotents) ; l'administrateur
#                              n'est créé que si ADMIN_PASSWORD est défini
#   MEDIA_DISK=public          crée le lien public/storage (stockage local seulement)
#   REVERB_SERVER_PORT         port d'écoute de Reverb (défaut 8080)
#   QUEUE_NAMES                files écoutées par le worker (défaut : REDIS_QUEUE,default,media ; « media » = traitement des vidéos)
set -euo pipefail

ROLE="${CONTAINER_ROLE:-web}"
CMD="${1:-serve}"
cd /var/www/html

# Les commandes artisan tournent sous www-data (propriétaire de storage/ et bootstrap/cache).
artisan() { runuser -u www-data -- php artisan "$@"; }

log() { echo "[attasa:${ROLE}] $*" >&2; }

if [ "$CMD" = "healthcheck" ]; then
    case "$ROLE" in
        web)       curl -fsS --max-time 4 http://127.0.0.1/up >/dev/null ;;
        reverb)    timeout 4 bash -c "exec 3<>/dev/tcp/127.0.0.1/${REVERB_SERVER_PORT:-8080}" ;;
        queue)     pgrep -f "artisan queue:work" >/dev/null ;;
        scheduler) pgrep -f "artisan schedule:work" >/dev/null ;;
        *)         exit 1 ;;
    esac
    exit $?
fi

# Toute autre commande (ex. `attasa-entrypoint php artisan app:preflight`) est exécutée sous www-data :
# les fichiers qu'elle crée (cache, journaux, médias) restent lisibles par le serveur web.
if [ "$CMD" != "serve" ]; then
    exec runuser -u www-data -- "$@"
fi

if [ -z "${APP_KEY:-}" ]; then
    log "APP_KEY est vide : définissez-la (php artisan key:generate --show) dans les variables d'environnement."
    exit 1
fi

# Le dossier storage peut être un volume monté (droits parfois root) : on rétablit les droits.
mkdir -p storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views storage/app/public storage/app/prive bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# Copies « qualité d'origine » des vidéos (volume du serveur) : nombre et place restante, lisibles dans les journaux.
if [ "$ROLE" = "web" ] && [ -d storage/app/originals ]; then
    log "copies d'origine sur le serveur : $(find storage/app/originals -type f | wc -l) fichier(s), $(du -sh storage/app/originals | cut -f1) ; disque libre : $(df -h --output=avail storage/app/originals | tail -1 | tr -d ' ')"
fi

# Un conteneur redémarré (variables corrigées sans reconstruction) garde son disque : la configuration
# mise en cache au démarrage précédent doit disparaître AVANT toute commande (migrations comprises),
# sinon les nouvelles variables d'environnement sont ignorées.
rm -f bootstrap/cache/*.php

prepare_cache() {
    # Cache de configuration/routes/vues/événements, avec les variables d'environnement RÉELLES du conteneur.
    artisan optimize
}

case "$ROLE" in
    web)
        # Déménagement de la base (SOURCE_DB_* → TARGET_DB_*), voir `php artisan db:move`.
        #   DB_MOVE_MODE=rehearsal  répétition : copie et vérifie, un échec n'empêche pas le démarrage
        #   DB_MOVE_MODE=final      copie définitive : en cas d'échec le conteneur NE démarre PAS (jamais de base vide en service)
        if [ -n "${DB_MOVE_MODE:-}" ]; then
            log "déménagement de la base (mode ${DB_MOVE_MODE})"
            if ! artisan db:move --mode="${DB_MOVE_MODE}" --no-interaction; then
                if [ "${DB_MOVE_MODE}" = "final" ]; then log "ÉCHEC de la copie définitive : arrêt."; exit 1; fi
                log "répétition en échec (le site démarre normalement)."
            fi
        fi
        if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
            log "migrations (hôte : ${DB_MIGRATION_HOST:-${DB_HOST:-?}})"
            # Les migrations utilisent une connexion directe si elle est fournie (Neon : le pooler en
            # mode transaction ne convient pas aux verrous de migration).
            DB_HOST="${DB_MIGRATION_HOST:-${DB_HOST:-127.0.0.1}}" artisan migrate --force --no-interaction
            if [ "${RUN_SEEDERS:-true}" = "true" ]; then
                DB_HOST="${DB_MIGRATION_HOST:-${DB_HOST:-127.0.0.1}}" artisan db:seed --class=RolesSeeder --force --no-interaction
                DB_HOST="${DB_MIGRATION_HOST:-${DB_HOST:-127.0.0.1}}" artisan db:seed --class=SettingsSeeder --force --no-interaction
                if [ -n "${ADMIN_PASSWORD:-}" ]; then
                    DB_HOST="${DB_MIGRATION_HOST:-${DB_HOST:-127.0.0.1}}" artisan db:seed --class=AdminUserSeeder --force --no-interaction
                    # Réinitialisation demandée (ADMIN_PASSWORD_RESET=true) : remet le mot de passe admin à ADMIN_PASSWORD.
                    # À retirer de l'environnement une fois la connexion rétablie, sinon chaque démarrage l'écrase.
                    if [ "${ADMIN_PASSWORD_RESET:-false}" = "true" ]; then
                        DB_HOST="${DB_MIGRATION_HOST:-${DB_HOST:-127.0.0.1}}" artisan admin:reset-password --no-interaction || log "réinitialisation du mot de passe admin impossible"
                    fi
                else
                    log "ADMIN_PASSWORD absent : compte administrateur non créé."
                fi
            fi
        fi
        # Lien public/storage : sert les fichiers enregistrés sur le serveur (volume ou disque local).
        [ -e public/storage ] || ln -s ../storage/app/public public/storage
        prepare_cache
        artisan stockage:verifier >&2 || true
        log "fichiers des membres sur le serveur : $(find storage/app/public -type f | wc -l) ; disque libre : $(df -h --output=avail storage/app/public | tail -1 | tr -d ' ')"
        # Contrôle après démarrage : un fichier du serveur doit être servi en entier (200) et par morceaux (206, vidéos).
        ( sleep 12
          runuser -u www-data -- sh -c 'mkdir -p storage/app/public/preflight && printf contenu-temoin > storage/app/public/preflight/temoin.txt'
          url=http://127.0.0.1/storage/preflight/temoin.txt
          log "fichier du serveur vu par le site : HTTP $(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "$url"), par morceaux : HTTP $(curl -s -o /dev/null -w '%{http_code}' --max-time 5 -r 0-3 "$url")"
        ) &
        log "démarrage de PHP-FPM + nginx"
        exec /usr/bin/supervisord -c /etc/supervisor/conf.d/attasa.conf
        ;;
    reverb)
        prepare_cache
        log "démarrage de Reverb sur le port ${REVERB_SERVER_PORT:-8080}"
        exec runuser -u www-data -- php artisan reverb:start --host=0.0.0.0 --port="${REVERB_SERVER_PORT:-8080}" --no-interaction
        ;;
    queue)
        prepare_cache
        artisan stockage:verifier >&2 || true
        # La file par défaut de l'application est REDIS_QUEUE (ex. « attasa_queue ») : le worker DOIT l'écouter,
        # sinon toutes les notifications, e-mails et push mis en file ne partent jamais.
        # Les vidéos ont leur propre processus : « media » est retirée de la liste des tâches rapides.
        QUEUES="${QUEUE_NAMES:-${REDIS_QUEUE:-default},default}"
        QUEUES="$(printf '%s' "$QUEUES" | tr ',' '\n' | awk 'NF && $0 != "media" && !vu[$0]++' | paste -sd, -)"
        export ATTASA_QUEUES_RAPIDES="${QUEUES:-default}" ATTASA_QUEUE_CONNECTION="${QUEUE_CONNECTION:-redis}"
        log "démarrage des deux workers (tâches : ${ATTASA_QUEUES_RAPIDES} ; vidéos : media)"
        exec /usr/bin/supervisord -c /etc/supervisor/conf.d/attasa-queue.conf
        ;;
    scheduler)
        prepare_cache
        artisan stockage:decharger >&2 || true
        log "démarrage du planificateur"
        exec runuser -u www-data -- php artisan schedule:work --no-interaction
        ;;
    *)
        log "CONTAINER_ROLE inconnu : « ${ROLE} » (web, reverb, queue ou scheduler)"
        exit 1
        ;;
esac
