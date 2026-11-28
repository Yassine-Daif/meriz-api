<?php

namespace App\Http\Requests\Stats;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ouverture d'un exercice de la banque, sans compte. Seuls les
 * identifiants connus passent : la table ne garde rien d'autre.
 */
class ExerciseOpenedRequest extends FormRequest
{
    /** Banque d'exercices de l'application (src/lib/exerciseBank.ts) : identifiant => titre. */
    public const EXERCISES = [
        '01-club-de-sport' => 'Club de sport',
        '02-bibliotheque' => 'Bibliothèque',
        '03-bulletin-de-notes' => 'Bulletin de notes',
        '04-boutique-en-ligne' => 'Boutique en ligne',
        '05-college' => 'Collège',
        '06-location-de-voitures' => 'Location de voitures',
        '07-entreprise' => 'Entreprise',
        '08-agence-de-voyages' => 'Agence de voyages',
        '09-hotel' => 'Hôtel',
        '10-emploi-du-temps' => 'Emploi du temps',
        '11-hopital' => 'Hôpital',
        '12-universite' => 'Université',
    ];

    public const MODES = ['start', 'solution'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'exercise' => ['required', 'string', Rule::in(array_keys(self::EXERCISES))],
            'mode' => ['required', 'string', Rule::in(self::MODES)],
        ];
    }
}
