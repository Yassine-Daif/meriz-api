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
}
