<?php

/*
|--------------------------------------------------------------------------
| Versions de l'application cliente
|--------------------------------------------------------------------------
|
| L'application envoie son numéro dans l'entête X-Meriz-Version. Un client
| sans cet entête date d'avant la 2.0.
|
| minimum_version : un client qui envoie une version plus ancienne ne peut
| plus écrire. Vide : aucun minimum.
|
| legacy_until : date (AAAA-MM-JJ) après laquelle un client sans entête ne
| peut plus écrire. Vide : il reste accepté. À poser au déploiement de la
| 2.0, au jour du déploiement plus 14 jours. Pendant la transition, il ne
| peut déjà pas écraser un contenu qui porte des données 2.0.
|
| naming_version : première version qui connaît les règles de nommage des
| conventions (format des clés, singulier, écriture des tables...). Un
| client plus ancien ne peut pas écraser un contenu qui en porte : il les
| effacerait en enregistrant.
|
*/

return [

    'minimum_version' => env('MERIZ_MIN_CLIENT_VERSION') ?: null,

    'legacy_until' => env('MERIZ_LEGACY_CLIENTS_UNTIL') ?: null,

    'naming_version' => env('MERIZ_NAMING_CLIENT_VERSION', '2.0.15') ?: null,

    // Version minimale par fonction récente du contenu (RichContent::features).
    'feature_versions' => [
        'naming' => env('MERIZ_NAMING_CLIENT_VERSION', '2.0.15') ?: null,
        'sql' => env('MERIZ_SQL_CLIENT_VERSION', '2.1.0') ?: null,
    ],

];
