# Consignes pour tout agent qui travaille sur ce dépôt

1. **Lis d'abord `docs/PASSATION.md`** (état, déploiement, pièges, journal de la dernière session).
2. Avant de pousser : `git fetch`, relire `git log origin/master`, lancer PHPUnit, `npm run build` si JS/CSS/Blade a changé.
3. Le propriétaire veut que la production soit toujours à jour : après un push sur `master`, déployer web/queue/scheduler
   sur Coolify (procédure dans `docs/PASSATION.md`) et vérifier.
4. **À la fin de chaque session, ajoute une entrée en haut du journal de `docs/PASSATION.md`** : ce qui est fait et déployé
   (avec le commit), ce qui reste, par où commencer.
5. Ne livre rien à moitié ; ne mets jamais de secret dans le dépôt.
