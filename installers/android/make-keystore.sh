#!/usr/bin/env bash
# Crée UNE FOIS la clé de signature de l'application Android et affiche :
#  - l'empreinte SHA-256 à mettre dans ANDROID_SHA256_FINGERPRINTS (sinon Android affiche une barre d'adresse) ;
#  - les 4 « secrets » GitHub à enregistrer pour que le workflow signe l'APK.
# Conservez le fichier .jks en lieu sûr (coffre-fort de mots de passe) : le perdre empêche toute mise à jour de l'application.
set -euo pipefail
OUT="${1:-attasa-release.jks}"
ALIAS="${ANDROID_KEY_ALIAS:-attasa}"
[ -e "$OUT" ] && { echo "Le fichier $OUT existe déjà : abandon pour ne rien écraser." >&2; exit 1; }
PASS="$(head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 24)"
keytool -genkeypair -v -keystore "$OUT" -alias "$ALIAS" -keyalg RSA -keysize 4096 -validity 10000 \
  -storepass "$PASS" -keypass "$PASS" -dname "CN=Attasa Book, O=Attasa Book, C=BJ" >/dev/null 2>&1
echo
echo "Clé créée : $OUT"
echo
echo "1) Variable du site (Coolify) : ANDROID_SHA256_FINGERPRINTS="
keytool -list -v -keystore "$OUT" -alias "$ALIAS" -storepass "$PASS" 2>/dev/null | grep "SHA256:" | sed 's/.*SHA256: //'
echo
echo "2) Secrets GitHub (Settings → Secrets and variables → Actions) :"
echo "   ANDROID_KEYSTORE_BASE64   = $(base64 -w0 "$OUT" | head -c 40)…  (contenu complet : base64 -w0 $OUT)"
echo "   ANDROID_KEYSTORE_PASSWORD = $PASS"
echo "   ANDROID_KEY_ALIAS         = $ALIAS"
echo "   ANDROID_KEY_PASSWORD      = $PASS"
echo
echo "Notez le mot de passe maintenant : il n'est pas enregistré ailleurs."
