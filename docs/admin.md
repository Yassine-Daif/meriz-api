# La zone d'administration

Un backoffice Filament sur `/admin`, réservé à un compte administrateur : des
chiffres sur la plateforme, et de quoi retrouver et corriger les données sans
passer par `php artisan tinker`.

## Une exception assumée à la règle « API seulement »

CLAUDE.md pose que le serveur ne rend jamais de page. Cette règle reste vraie
pour l'API. Le panneau admin est une surface **à part** :

| | API | Zone admin |
|---|---|---|
| Adresse | `/api/*` | `/admin/*` |
| Réponses | JSON seulement | pages rendues |
| Authentification | jeton Bearer | session, cookie |
| Qui | tout compte | `is_admin` seulement |

Les deux mondes sont **étanches**, et c'est testé dans les deux sens :
`config/sanctum.php` déclare `'guard' => []`, donc une session d'administrateur
ne donne **aucun** accès à l'API, et un jeton d'API ne donne **aucun** accès au
panneau. Le panneau n'ajoute aucune route sous `/api` et aucune origine dans
`config/cors.php`.

## Fabriquer un administrateur

En ligne de commande, sur le serveur. C'est la seule porte : il n'y a rien dans
l'application, et **rien dans le panneau** non plus — un administrateur ne doit
pas pouvoir en désigner un autre d'un clic.

```bash
php artisan meriz:admin claire@ac-lyon.fr            # donner le droit
php artisan meriz:admin claire@ac-lyon.fr --revoke   # le retirer
```

Le compte doit déjà exister, et ne pas avoir été supprimé par son titulaire.
`is_admin` est absent de `#[Fillable]` et de toutes les API Resources : il ne
s'écrit ni ne se lit par l'API, dans aucune requête.

## L'apparence et le menu

Le panneau reprend l'identité de Meriz : le violet de l'application en
couleur principale, des gris chauds, la police Outfit servie depuis le
serveur (`public/meriz-admin/`, aucune requête vers un service de polices),
le logo et le favicon. Tous les couples texte et fond passent le contraste
AA, en clair comme en sombre. Pas de build Vite : une feuille CSS simple et
les couleurs du `AdminPanelProvider` suffisent.

Le dossier s'appelle `meriz-admin` et non `admin` : un dossier
`public/admin` masquerait la route `/admin` (le serveur web le servirait
avant Laravel).

Le menu a cinq groupes :

- **Pilotage** : vue d'ensemble, fréquentation, croissance, usage ;
- **Supervision** : santé technique, monitoring (avec un badge rouge quand
  une sonde ou le serveur demande un coup d'œil), maintenances programmées ;
- **Communauté** : comptes, demandes prof, messages de contact, groupes,
  domaines scolaires ;
- **Enseignement** : classes, devoirs, cours, rendus ;
- **Travaux** : documents, commentaires.


Les données du logiciel : comptes, élèves et profs, classes, groupes, devoirs,
rendus en attente de correction, cours, documents, commentaires, et deux
courbes — les nouvelles inscriptions par mois, les rendus par semaine.

Les visites, les sources de trafic et le taux de clics ne sont **pas** ici :
ça relève d'un outil d'analytics branché au déploiement, pas des données
métier.

Tout en haut, la rangée **À traiter** : les messages de contact nouveaux, les
demandes prof en attente, l'état des sondes de la page de statut et celui de
la dernière sauvegarde. Chaque case dit son état en mots et mène à la page
qui permet d'agir.

Juste dessous, un résumé de la **santé technique** : « tout va bien », ou la
liste des points à voir, avec un lien vers la page Santé technique.

Ensuite, le bloc **En ce moment**, relu toutes les 30 secondes :

- les comptes actifs dans les 5 dernières minutes (jeton utilisé), par rôle
  et par plateforme. « Ancienne version » : une application d'avant la 2.0,
  qui n'envoie pas sa plateforme ;
- les co-éditions ouvertes : documents où deux personnes ou plus sont
  connectées, d'après Reverb. Un tiret si Reverb ne répond pas en 2 secondes ;
- les examens en cours ;
- les visiteurs de la dernière heure, site et application, estimés par le
  script de fréquentation (couples adresse et navigateur distincts, robots
  exclus, seul le total est écrit dans `traffic/live.json`). Un tiret si le
  relevé manque ou date de plus de 15 minutes.

## La page Croissance

*Pilotage > Croissance*, réservée aux administrateurs. Des totaux, aucun
compte nommé.

- Inscriptions du jour, de 7 et de 30 jours, avec l'écart sur la période
  précédente de même durée. Répartition par catégorie déclarée, part des
  emails confirmés.
- Inscriptions des 7 derniers jours face aux 7 d'avant, et du mois en cours
  face au même mois de l'an dernier, en cumul.
- Comptes actifs distincts dans la journée, sur 7 et sur 30 jours, pour les
  90 derniers jours.

D'où viennent les actifs : à chaque appel authentifié, `RecordActivity`
note le jour (heure de Paris) et la plateforme dans `user_activity_days`, au
plus une ligne par compte, jour et plateforme. Chaque nuit à 00:15,
`php artisan meriz:daily-stats` range les totaux de la veille dans
`daily_stats`, gardée sans limite, puis efface les jours d'activité de plus
de 35 jours. Pour recalculer : `--day=AAAA-MM-JJ`, ou `--backfill=N` pour
les N jours d'avant. Avant la mise en route de la mesure, les actifs restent
vides, pas à zéro.

## La page Usage

*Pilotage > Usage*, réservée aux administrateurs. Des totaux, aucun compte
nommé.

- **Retour des inscrits** : pour les 12 dernières semaines d'inscription,
  part des comptes revenus 1, 4 et 8 semaines après. Calculé chaque nuit
  dans `cohort_retention`, tant que `user_activity_days` couvre la semaine
  visée. Une valeur mesurée n'est jamais effacée ensuite ; une semaine que
  la mesure n'a pas couverte reste « pas encore mesurable ».
- **Premiers pas** : comptes inscrits sur 30 et 90 jours, âgés d'au moins
  7 jours, qui ont créé un document dans leurs 7 premiers jours.
- **Parcours des profs** : comptes prof, avec une classe, avec un devoir
  publié, avec un rendu reçu.
- **Notions de la 2.0** : documents qui portent un héritage, un identifiant
  relatif, une CIF, un dictionnaire relu. Relevé chaque nuit sur tous les
  documents (`App\Support\ModelFeatures`), seulement pour la veille : un jour
  rebâti plus tard garde son relevé. Plus les examens lancés sur 30 jours.
- **Exercices ouverts** : compteur anonyme. L'application appelle
  `POST /api/stats/exercise-opened` (`exercise`, `mode` start ou solution)
  à l'ouverture d'un exercice de la banque. Liste blanche des 12
  identifiants, 120 appels par heure et par adresse, un total par jour dans
  `exercise_opens`. Si la banque change dans l'application, mettre à jour
  `ExerciseOpenedRequest::EXERCISES`.
- **Versions en circulation** : comptes connectés sur 30 jours, par version
  et plateforme de leur jeton le plus récent.
- **Heures d'affluence** : grille jour × heure des requêtes de l'API sur
  30 jours, lue dans `traffic/hours.json` (voir `docs/frequentation.md`).
- **Établissements** : comptes par domaine d'adresse scolaire et par
  établissement rattaché, nommés à partir de 3 comptes.

## La page Santé technique

*Supervision > Santé technique* (`/admin/sante`) :

- la dernière sauvegarde complète, lue dans `traffic/live.json`. Le script
  de fréquentation, qui tourne en root, recopie la dernière ligne de
  `/var/backups/meriz/journal.txt` : le processus PHP ne lit pas le dossier
  des sauvegardes. Alerte au-delà de 26 heures ou sans fichiers privés ;
- les réponses 5xx de l'API, aujourd'hui et sur 7 jours, d'après GoAccess.
  Les 503 sont comptées mais n'alertent pas : sur ce serveur, seul le mode
  maintenance de Laravel en renvoie, pendant un déploiement ;
- les tâches en attente et en échec (`jobs`, `failed_jobs`) ;
- Reverb joignable ou non ;
- l'âge du dernier relevé de fréquentation.

## La page Monitoring

*Supervision > Monitoring* (`/admin/monitoring`) :

- les sondes d'Uptime Kuma, lues sur l'API publique de la page de statut
  (`/api/status-page/{slug}` et `/api/status-page/heartbeat/{slug}`) :
  état en toutes lettres, disponibilité sur 24 h, sur 30 jours (badge
  public `/api/badge/{id}/uptime/720`), temps de réponse moyen, dernier
  contrôle. Un relevé est gardé 30 secondes ;
- les derniers incidents, déduits des contrôles que Kuma publie. Ce n'est
  pas tout l'historique : celui-ci reste dans Kuma, par tunnel SSH ;
- la charge, la mémoire, le disque et la durée de fonctionnement, lus
  dans `/proc` sans lancer de commande. Alertes : disque à plus de 85 %,
  moins de 10 % de mémoire disponible, charge sur 5 minutes au-dessus du
  nombre de processeurs ;
- les services nginx, php-fpm, MariaDB, Reverb et Kuma, reconnus à leurs
  processus, et le planificateur Laravel, qui laisse un battement en cache
  chaque minute. Sans battement depuis 5 minutes, il est en retard.

Réglages dans le `.env` : `STATUS_PAGE_URL` (adresse publique, pour le
lien) et `STATUS_PAGE_API_URL` (adresse lue par le serveur, en prod
`http://127.0.0.1:3001`). Vides, la page le dit sans erreur. Hors Linux,
les relevés du serveur affichent « indisponible ».

Ses alertes (sonde en panne, Kuma muet, disque, mémoire, charge, service
arrêté, planificateur en retard) s'ajoutent au résumé du tableau de bord.

## Ce qui est modifiable, et ce qui ne l'est pas

Dans la liste des comptes, les noms longs sont raccourcis à l'affichage. Leur
valeur complète reste disponible dans l'infobulle et dans le formulaire. Le
rôle administrateur reste distinct du statut professeur vérifié décrit dans
[enseignement.md](enseignement.md).

La règle : on corrige ce qui identifie et ce qui organise, on ne touche pas aux
contenus produits par les utilisateurs.

| Ressource | Modifiable | Visible, non modifiable | Jamais affiché |
|---|---|---|---|
| Comptes | nom, prénom, rôle élève/prof, statut scolaire, présentation, contact, partages | email, `is_admin`, email vérifié, anonymisation | mot de passe |
| Classes | nom | code d'accès, prof, nombre de membres | — |
| Devoirs | titre, consigne, type, échéance | classe, état, corrigé livré, suivi en direct | base, corrigé, image |
| Cours | titre | classe, état, nombre de médias | blocs, médias |
| Groupes | nom | code, créateur, membres | — |
| Rendus | — | élève, devoir, état, note, retour, **taille** du travail | le travail rendu |
| Commentaires | texte | auteur, travail, position, résolu | — |
| Documents | nom | propriétaire, nature, **taille**, commentaires | le schéma |

**Rien ne se crée depuis le panneau.** Les données naissent dans
l'application, par l'API, avec ses règles. Le panneau observe, corrige et
supprime.

Une exception : *Supervision > Maintenances programmées*. Une annonce de
maintenance (message, début, fin facultative) n'a pas d'autre origine que
l'admin. L'application l'affiche en bandeau dans les 48 heures avant le début.
Voir [deploiement.md](deploiement.md#mise-à-jour-sans-perte-de-travail).

*Communauté > Messages de contact* reçoit les messages du formulaire du site
meriz.fr. Un clic ouvre la fiche : le message, puis les réponses envoyées
(auteur, date, échec éventuel). « Répondre » propose un modèle (vérification
prof faite, domaine ajouté, problème reçu, merci) dans la langue du site du
message, à relire avant l'envoi. La réponse part tout de suite par email,
avec le message d'origine cité et un Reply-To vers `CONTACT_REPLY_TO` : la
réponse de la personne arrive dans cette boîte, pas dans l'admin. Un envoi
raté reste dans le fil avec « Réessayer l'envoi ». La fiche propose aussi
« Marquer traité », « Rouvrir » et, si l'adresse a un compte, « Voir le
compte » et « Valider comme prof ». État d'un message : nouveau, répondu,
traité. Le menu compte les nouveaux. Aucun email n'est envoyé à l'arrivée
d'un message. Les messages de plus de 12 mois sont supprimés chaque nuit
(`model:prune`), avec leurs réponses.

Les messages de la page « Annoncer sur Meriz » (sujet `annonce`) arrivent
dans le même écran, onglet *Demandes d'annonce*. La fiche ajoute les
détails : entreprise, site, SIRET ou TVA, formule voulue (1 mois à 29 €,
3 mois à 79 €, lancement à 19 € par mois), début souhaité, lien du visuel.
Le tableau de bord les compte à part dans « À traiter ».

*Pilotage > Annonces* est une autre exception : on y crée l'annonce
sponsorisée (annonceur, titre, texte, lien, image, début et fin). Une seule
annonce à la fois : deux périodes ne se chevauchent pas. Sans annonce en
cours, les emplacements de meriz.fr et de l'accueil de l'appli présentent
« Annoncer sur Meriz ». L'image reste sur le disque du serveur et passe
par `/api/sponsor/{id}/image`. Les affichages et les clics sont des totaux
par jour (`sponsor_stats`), sans rien garder du visiteur.

*Pilotage > Soutiens Ko-fi* liste les paiements reçus par le webhook
`/api/kofi/webhook` (jeton `KOFI_VERIFICATION_TOKEN`). Un soutien se
rattache seul à un compte par le code de soutien du message (`MZ-XXXXXX`),
sinon par l'email. Sinon, l'onglet *À rattacher* et « Rattacher à un
compte » le font à la main. Un soutien d'au moins 3 € permet au compte de
masquer les publicités pendant 30 jours (`App\Support\AdFree`).
Un soutien reste « Nouveau » (pastille du menu) jusqu'à ce qu'on ouvre
*Détails* ou qu'on le marque vu, seul ou en lot. Un don privé sur Ko-fi
s'affiche « Anonyme » et va dans l'onglet *Dons anonymes* s'il n'a pas
trouvé de compte. « Marquer comme test » range un essai dans l'onglet
*Tests* : il ne compte plus pour le masquage. L'essai du bouton « Send
test » de Ko-fi y va tout seul (identifiant de transaction fixe).

*Communauté > Domaines scolaires* est la seconde exception : on y ajoute un
domaine scolaire sans déploiement (motif, pays, note), et « Tester une
adresse » dit quelle règle la reconnaît. Les webmails sont refusés. Une
fiche de compte ou un message de contact proposent aussi « Ajouter son
domaine ».

*Communauté > Demandes prof* liste les demandes de vérification prof. On
valide, on valide en ajoutant le domaine, ou on refuse avec un motif envoyé
à la personne. Voir [enseignement.md](enseignement.md#demande-de-vérification-adresse-non-reconnue).

**Les contenus de travail ne s'affichent jamais**, même en lecture seule :
un schéma, une copie rendue, une page de cours sont le travail de personnes
réelles, souvent mineures. Le panneau en montre la taille, pas le contenu.
Un test parcourt les huit écrans et vérifie qu'aucun contenu n'y apparaît.

### Les états passent par les actions du serveur

Publier un devoir, livrer un corrigé, ouvrir le suivi en direct, noter un
rendu, classer un commentaire : ce sont des **actions** du panneau, et elles
appellent les mêmes classes que l'API (`ChangeAssignmentState`,
`ChangeLessonState`, `GradeSubmission`, `ResolveComment`). Les dates qui vont
avec sont donc posées de la même façon, et il n'y a pas deux règles pour une
même chose.

### Le panneau ne consulte pas les Policies de l'API

Elles répondent à une autre question — « ce prof peut-il voir cette
classe ? » — et plusieurs attendent la ressource parente en paramètre. La
question du panneau est déjà tranchée à l'entrée : seul un administrateur y
accède, et tout lui est ouvert. C'est écrit, et c'est la seule raison, dans
`App\Filament\Resources\AdminResource`.

## Supprimer un compte depuis le panneau

Le bouton n'appelle **pas** la suppression de Filament : il appelle
`App\Actions\Account\DeleteAccount`, la même action que `DELETE /api/me`. Donc
le même résultat, une seule règle dans tout le serveur :

- l'identité est effacée, les documents personnels et les médias partent ;
- un rendu déjà noté reste chez son prof, avec sa note, sous « Compte
  supprimé » ;
- les commentaires restent dans leurs fils, anonymisés.

Une suppression Eloquent ordinaire emporterait les rendus et les commentaires
en cascade, et ferait disparaître la copie notée d'un prof. C'est précisément
ce qu'on évite.

Les autres suppressions passent par les modèles, donc par les crochets déjà en
place : supprimer une classe efface ses dossiers de médias, supprimer un
groupe emporte ses documents partagés.

## En développement

```bash
php artisan serve
php artisan meriz:admin mon.compte@exemple.fr
# puis http://localhost:8000/admin
```

L'extension PHP `intl` est nécessaire (Filament l'exige) : vérifier avec
`php -m | grep intl`.

## Au déploiement

Voir [deploiement.md](deploiement.md) : les assets de Filament à publier après
chaque mise à jour, le premier administrateur à créer en ligne de commande, et
`/admin` derrière HTTPS.
