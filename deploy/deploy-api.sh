#!/usr/bin/env bash
# Déploiement de l'API, à lancer depuis le dossier de l'API sur le serveur.
#
# Le site passe en maintenance pendant toute l'opération. L'application
# l'affiche à ses utilisateurs et garde leurs modifications sur leur
# appareil, puis les envoie au retour. Le trap remet le site en ligne même
# si une étape échoue : une maintenance ne reste jamais posée par oubli.
#
# Option : --no-pull quand le code est déjà en place.
set -euo pipefail

cd "$(dirname "$0")/.."

php artisan down --retry=60
trap 'php artisan up' EXIT

if [[ "${1:-}" != "--no-pull" ]]; then
  git pull --ff-only
fi

composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan event:cache
php artisan filament:assets
php artisan filament:optimize
# opcache.validate_timestamps est à 0 : sans ce rechargement, PHP sert
# l'ancien code.
sudo systemctl reload php8.5-fpm
