<?php

namespace App\Support;

/**
 * Un contenu de schéma porte-t-il des données que seule la 2.0 connaît ?
 *
 * Deux marques : un fichier en version 3 (héritage, identification
 * relative, CIF), ou une propriété du dictionnaire qui a un statut de
 * relecture. Un client d'avant la 2.0 les effacerait en enregistrant.
 */
class RichContent
{
    public static function has(?string $content): bool
    {
        if ($content === null || $content === '') {
            return false;
        }

        $data = json_decode($content, true);

        if (! is_array($data)) {
            return false;
        }

        if (is_int($data['version'] ?? null) && $data['version'] >= 3) {
            return true;
        }

        $properties = $data['mcd']['properties'] ?? null;

        if (! is_array($properties)) {
            return false;
        }

        foreach ($properties as $property) {
            if (is_array($property) && isset($property['status'])) {
                return true;
            }
        }

        return false;
    }

    /** Conventions connues d'un client d'avant les règles de nommage. */
    private const FIRST_CONVENTIONS = ['sharedAttributeNames', 'customTableNames', 'pluralTables', 'tableNames'];

    /** Conventions apparues avec la 2.1 (fonction « sql »). */
    private const SQL_CONVENTIONS = ['mldNotation'];

    /** Bases connues avant SQLite. */
    private const FIRST_DIALECTS = ['mysql', 'postgresql'];

    /**
     * Les fonctions récentes que porte le contenu, chacune liée à une
     * version minimale de client (config clients.feature_versions). Un
     * client plus ancien les effacerait en enregistrant.
     *
     * - naming : règles de nommage des conventions, et leur historique ;
     * - sql : SQLite, actions des clés étrangères, style du script,
     *   notation du MLD.
     *
     * @return list<string>
     */
    public static function features(?string $content): array
    {
        $data = $content ? json_decode($content, true) : null;

        if (! is_array($data)) {
            return [];
        }

        $features = [];
        $conventions = $data['mcd']['conventions'] ?? null;
        $keys = is_array($conventions) ? array_keys($conventions) : [];
        $mpd = is_array($data['mpd'] ?? null) ? $data['mpd'] : [];

        if (! empty($data['conventionsLog']) || array_diff($keys, self::FIRST_CONVENTIONS, self::SQL_CONVENTIONS) !== []) {
            $features[] = 'naming';
        }

        if (array_intersect($keys, self::SQL_CONVENTIONS) !== []
            || (isset($mpd['dialect']) && ! in_array($mpd['dialect'], self::FIRST_DIALECTS, true))
            || ! empty($mpd['foreignKeyActions'])
            || ! empty($mpd['sqlStyle'])) {
            $features[] = 'sql';
        }

        return $features;
    }

    /** Ancienne forme, gardée pour les appels existants. */
    public static function hasNamingRules(?string $content): bool
    {
        return in_array('naming', self::features($content), true);
    }
}
