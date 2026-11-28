<?php

namespace App\Support;

/**
 * Les notions de la 2.0 présentes dans un contenu de schéma.
 *
 * Lecture seule, pour les statistiques : le serveur n'interprète pas les
 * documents ailleurs. Clés du format de l'application (src/model/mcd.ts).
 */
final class ModelFeatures
{
    /**
     * @return array{inheritance: bool, relative: bool, cif: bool, reviewed: bool}
     */
    public static function of(?string $content): array
    {
        $none = ['inheritance' => false, 'relative' => false, 'cif' => false, 'reviewed' => false];
        $data = $content === null || $content === '' ? null : json_decode($content, true);
        $mcd = is_array($data) ? ($data['mcd'] ?? null) : null;

        if (! is_array($mcd)) {
            return $none;
        }

        $associations = is_array($mcd['associations'] ?? null) ? $mcd['associations'] : [];
        $properties = is_array($mcd['properties'] ?? null) ? $mcd['properties'] : [];

        return [
            'inheritance' => is_array($mcd['specializations'] ?? null) && $mcd['specializations'] !== [],
            'relative' => self::any($associations, fn (array $association) => self::any(
                is_array($association['legs'] ?? null) ? $association['legs'] : [],
                fn (array $leg) => ($leg['relative'] ?? null) === true,
            )),
            'cif' => self::any($associations, fn (array $association) => is_array($association['cifs'] ?? null) && $association['cifs'] !== []),
            'reviewed' => self::any($properties, fn (array $property) => isset($property['status'])),
        ];
    }

    /** @param  array<mixed>  $items */
    private static function any(array $items, callable $test): bool
    {
        foreach ($items as $item) {
            if (is_array($item) && $test($item)) {
                return true;
            }
        }

        return false;
    }
}
