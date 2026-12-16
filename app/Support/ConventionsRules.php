<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * Règles de validation d'un réglage de conventions (« mon réglage » d'un
 * compte, conventions d'un devoir). Même liste que l'application
 * (src/model/mcd.ts, ModelConventions), sans les noms propres à un
 * modèle : ni tableNames ni keyNames.
 */
class ConventionsRules
{
    public const KEYS = [
        'sharedAttributeNames', 'customTableNames', 'pluralTables', 'revision',
        'foreignKeyFormat', 'singularKeys', 'tableCase', 'tablePrefix',
        'junctionNames', 'columnCase', 'mldNotation',
    ];

    /**
     * @return array<string, array<mixed>>
     */
    public static function for(string $prefix, bool $required = false): array
    {
        return [
            $prefix => ['sometimes', $required ? 'required' : 'nullable', 'array:'.implode(',', self::KEYS)],
            "{$prefix}.sharedAttributeNames" => ['sometimes', 'accepted'],
            "{$prefix}.customTableNames" => ['sometimes', 'accepted'],
            "{$prefix}.singularKeys" => ['sometimes', 'accepted'],
            "{$prefix}.revision" => ['sometimes', 'integer', Rule::in([2])],
            "{$prefix}.pluralTables" => ['sometimes', 'string', Rule::in(['fr', 'en'])],
            "{$prefix}.foreignKeyFormat" => ['sometimes', 'string', Rule::in(['entity_key', 'key_entity', 'camel', 'pascal'])],
            "{$prefix}.tableCase" => ['sometimes', 'string', Rule::in(['snake', 'upper', 'pascal'])],
            "{$prefix}.tablePrefix" => ['sometimes', 'string', 'max:20', 'regex:/^[A-Za-z0-9_]*$/'],
            "{$prefix}.junctionNames" => ['sometimes', 'string', Rule::in(['tables', 'entities-sorted'])],
            "{$prefix}.columnCase" => ['sometimes', 'string', Rule::in(['snake', 'camel'])],
            "{$prefix}.mldNotation" => ['sometimes', 'string', Rule::in(['pk-fk'])],
        ];
    }
}
