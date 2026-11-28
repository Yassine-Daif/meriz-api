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
*/

return [

    'minimum_version' => env('MERIZ_MIN_CLIENT_VERSION') ?: null,

    'legacy_until' => env('MERIZ_LEGACY_CLIENTS_UNTIL') ?: null,

];
