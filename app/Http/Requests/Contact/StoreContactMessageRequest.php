<?php

namespace App\Http\Requests\Contact;

use App\Models\ContactMessage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Formulaire de contact du site, ouvert à tous.
 *
 * Deux pièges à robots, sans service tiers : `website`, un champ caché
 * qu'une personne laisse vide, et `elapsed`, le temps passé sur le
 * formulaire, mesuré par la page elle-même (pas d'horloge à comparer).
 * Le contrôleur les lit ; ils ne font jamais échouer la validation, pour
 * qu'un robot n'apprenne rien de la réponse.
 */
class StoreContactMessageRequest extends FormRequest
{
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
            'name' => ['nullable', 'string', 'max:80'],
            'email' => ['required', 'string', 'max:254', 'email:rfc'],
            'topic' => ['required', 'string', Rule::in(ContactMessage::TOPICS)],
            'message' => ['required', 'string', 'min:20', 'max:4000'],
            'language' => ['required', 'string', Rule::in(['fr', 'en'])],
            'website' => ['nullable', 'string', 'max:200'],
            'elapsed' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** Envoi d'un robot : champ caché rempli, ou formulaire rempli en moins de 3 secondes. */
    public function looksAutomated(): bool
    {
        return filled($this->validated('website'))
            || (int) ($this->validated('elapsed') ?? 0) < 3000;
    }
}
