# Checklist de déploiement

À dérouler à la mise en ligne. **Rien de tout cela n'est réglé dans le code** :
ce sont des points de configuration, d'environnement et de serveur. Les
constats de code sont dans [securite.md](securite.md), et les détails d'envoi
d'emails dans [email.md](email.md), de websocket dans [websocket.md](websocket.md).

## Environnement de l'application

- [ ] **`APP_ENV=production` et `APP_DEBUG=false`.** En debug, toute erreur
      autre qu'un 404 renvoie la trace d'exception et les chemins du serveur.
      C'est le point le plus important de cette liste.
- [ ] **`APP_KEY` généré sur le serveur** (`php artisan key:generate`), jamais
      repris du développement. Il chiffre et il signe.
- [ ] **`APP_URL` = l'adresse publique de l'API**, en `https`. Les liens de
      vérification d'email sont signés à partir de cette valeur : si elle est
      fausse, toutes les signatures sont refusées et personne ne peut confirmer
      son adresse.
- [ ] **`FRONTEND_URL` = l'adresse de l'application**, et
      `FRONTEND_EMAIL_VERIFIED_PATH` = la page de retour qu'elle expose.
- [ ] **`SANCTUM_TOKEN_EXPIRATION`** laissé par défaut, ou une valeur positive
      en minutes. Une valeur vide ou nulle retombe sur 30 jours.

## Accès depuis l'application

- [ ] **`CORS_ALLOWED_ORIGINS`** : l'adresse de l'application et les origines
      Tauri (`tauri://localhost`, `http://tauri.localhost`,
      `https://tauri.localhost`), séparées par des virgules. Des origines
      complètes, avec le schéma. Sans ça, l'application ne peut pas appeler
      l'API depuis un navigateur ni depuis la webview.
      Depuis la 2.0, le site vitrine appelle aussi l'API, pour son formulaire
      de contact (`POST /api/contact`) : ajoutez `https://meriz.fr`, sinon le
      formulaire du site échoue.
- [ ] Vérifier que `supports_credentials` reste à `false` : l'authentification
      est par jeton, jamais par cookie.

## Emails

- [ ] **Un vrai service de mail** : `MAIL_MAILER=smtp`, `ses`, `postmark` ou
      `resend`, avec ses identifiants. En `log`, rien ne part.
- [ ] `MAIL_FROM_ADDRESS` et `MAIL_FROM_NAME` renseignés, sur un domaine dont
      on contrôle les enregistrements SPF et DKIM, sinon les liens de
      vérification finiront en indésirables.

## Websocket

- [ ] **`REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_APP_ID` neufs**, jamais
      ceux du développement.
- [ ] **`REVERB_ALLOWED_ORIGINS`** restreint aux **hôtes** de l'application :
      la valeur par défaut est `*`, qui convient en développement seulement.
      Des hôtes seuls, `app.exemple.fr`, et non des URL : Reverb extrait
      l'hôte de l'entête `Origin` avant de comparer, donc une entrée écrite
      `https://app.exemple.fr` ne correspond à rien et **toute** connexion
      est refusée. Ajouter `localhost` et `tauri.localhost` si le logiciel de
      bureau doit avoir le direct : ce sont les hôtes de la webview Tauri.
      C'est l'inverse de `CORS_ALLOWED_ORIGINS`, qui veut le schéma.
- [ ] Le service Reverb sous un gestionnaire de processus, et exposé en `wss`
      derrière le serveur web. Procédure détaillée dans
      [websocket.md](websocket.md).

## Serveur et base

- [ ] **HTTPS obligatoire**, redirection 80 → 443, certificat renouvelé
      automatiquement. Le jeton voyage dans l'entête `Authorization` : en clair,
      il est lisible sur le réseau.
- [ ] **L'IP du client et le schéma, rien à régler en PHP-FPM.** Derrière
      nginx en FastCGI, `fastcgi.conf` passe `REMOTE_ADDR` (l'IP réelle du
      visiteur) et `HTTPS on` : Laravel voit la bonne IP et le bon schéma sans
      `trustProxies`. Ce n'est donc pas un oubli, et l'ajouter serait du
      réglage mort. Ça change le jour où un vrai proxy se met devant, un CDN
      ou un répartiteur de charge : il faudra alors déclarer ses plages dans
      `trustProxies`, sinon les limiteurs par IP compteront le proxy et non le
      visiteur. Le vérifier par l'expérience, deux IP différentes qui ne
      partagent pas le même compteur, et non en le supposant.
- [ ] **Base de production** MySQL ou PostgreSQL, avec un compte dédié aux seuls
      droits nécessaires. Pas de SQLite en production.
- [ ] **`storage/` et `bootstrap/cache/`** accessibles en écriture au seul
      utilisateur du serveur web.
- [ ] **`storage/app/private` hors de la racine web.** Les médias ne doivent
      être servis que par l'API, qui vérifie les droits ; un accès direct par le
      serveur web contournerait toutes les Policies.
- [ ] **`upload_max_filesize` et `post_max_size` à 16 Mo au moins**, cohérents
      avec `LESSONS_MAX_AUDIO_KB`, sinon les dépôts d'audio échouent avant
      d'arriver à Laravel.
- [ ] Un plafond de taille de requête côté serveur web (`client_max_body_size`
      pour nginx), un peu au-dessus de la limite PHP.

## Mise en route

- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] `php artisan migrate --force`
- [ ] `php artisan config:cache route:cache event:cache`
- [ ] **`sudo systemctl reload php8.5-fpm`**, à chaque déploiement. Depuis la
      1.0.0, `opcache.validate_timestamps` est à 0 : sans ce rechargement,
      PHP continue de servir l'ancien code.
- [ ] **`php artisan filament:assets`** et **`php artisan filament:optimize`**,
      après chaque déploiement. Sans ça, la zone admin s'affiche sans style.
- [x] **Planificateur actif** : `schedule:run` chaque minute par cron. C'est lui
      qui purge les jetons expirés. En place : `/etc/cron.d/meriz-planificateur`.
- [ ] `php artisan about` relu une fois en ligne : debug coupé, caches en place,
      bon pilote de base.

## Mise à jour sans perte de travail

Chaque mise à jour passe par `deploy/deploy-api.sh`, lancé depuis le dossier
de l'API sur le serveur. Le script pose `php artisan down`, récupère le code,
installe, migre, refait les caches, recharge php-fpm, puis lève la
maintenance. Si une étape échoue, la maintenance est levée quand même.

Pendant la coupure, l'application affiche « Meriz est en maintenance » et
garde les modifications sur l'appareil. Elles partent toutes seules au retour
du serveur. `GET /api/status` reste ouvert pendant la coupure : c'est par lui
que l'application sait qu'il s'agit d'une maintenance.

- [ ] **Annoncer la maintenance** quelques heures avant, dans l'admin,
      *Pilotage > Maintenances programmées*. L'application affiche un bandeau
      avec un compte à rebours dans les 48 heures qui précèdent.
- [ ] **Déployer l'API avant le web.** Une API à jour accepte l'ancienne
      application, l'inverse n'est pas vrai.
- [ ] **`MERIZ_LEGACY_CLIENTS_UNTIL`**, au déploiement de la 2.0 : le jour même
      plus 14 jours (AAAA-MM-JJ), puis `php artisan config:cache`. Une
      application d'avant la 2.0 n'envoie pas sa version. Jusqu'à cette date,
      elle peut encore enregistrer, sauf sur un document qui porte des données
      2.0 (héritage, CIF, statuts de relecture). Après, elle reçoit un 426 et
      doit recharger.
- [ ] **`MERIZ_MIN_CLIENT_VERSION`**, vide par défaut. À régler seulement
      quand une version de l'application doit cesser d'écrire.

## Zone d'administration

- [ ] **L'extension PHP `intl`** activée sur le serveur : Filament l'exige, et
      sans elle l'application ne démarre pas.
- [ ] **Le premier administrateur créé en ligne de commande** :
      `php artisan meriz:admin adresse@exemple.fr`. Il n'y a aucun autre moyen,
      ni dans l'application, ni dans le panneau. Voir [admin.md](admin.md).
- [ ] **`/admin` servi en HTTPS seulement**, comme le reste : la session de
      l'administrateur voyage dans un cookie.
- [ ] `SESSION_SECURE_COOKIE=true` en production, et `SESSION_DRIVER=database`
      avec la table `sessions` migrée.
- [ ] Facultatif, mais recommandé : restreindre `/admin` par IP au niveau du
      serveur web, en plus du contrôle applicatif.
- [ ] **Statistiques quotidiennes** : lancées par le planificateur chaque nuit.
      À la première mise en ligne, remplir l'historique des inscriptions :
      `php artisan meriz:daily-stats --backfill=365`. Après l'ajout de colonnes
      à `daily_stats`, un `--backfill=60` remplit les examens et exercices.
- [ ] **Script de fréquentation** : après une modification de
      `deploy/traffic-report.py`, le recopier sur le serveur :
      `sudo install -m 755 deploy/traffic-report.py /usr/local/sbin/meriz-traffic-report`.

## Le serveur web

- [x] Les trois blocs nginx sont copiés dans le dépôt, sous
      [nginx/](nginx/), pour survivre à la perte du serveur. Y figurent le
      repli SPA de l'application et l'emplacement du défi Let's Encrypt,
      deux choses faciles à perdre et coûteuses à retrouver.
- [x] `app.meriz.fr` sert un `robots.txt` qui interdit l'indexation :
      l'application est un outil, pas du contenu.

## Après la mise en ligne

- [x] **Sauvegardes** de la base et de `storage/app/private`, et une
      restauration réellement testée. Ce sont des travaux d'élèves.
      En place depuis la 1.0.0 : `/usr/local/bin/meriz-sauvegarde`, chaque
      nuit, 14 jours gardés. Restauration éprouvée le 17 octobre 2026.
      Voir [sauvegardes.md](sauvegardes.md). **Reste à faire** : une copie
      hors du serveur.
- [ ] **`composer audit`** dans la chaîne de déploiement, pour être prévenu
      d'une alerte sur une dépendance.
- [ ] Surveillance des 429 et des 500 : un pic de 429 sur la connexion ou sur
      les codes de classe veut dire qu'on essaie de les deviner.
- [ ] Les comptes de démonstration (`meriz:demo-data`) ne doivent **jamais**
      exister en production : la commande refuse déjà de s'exécuter hors
      développement sans `--force`.
