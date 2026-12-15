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
 *
 * Sujet « annonce » (page « Annoncer sur Meriz ») : details.* décrit
 * l'annonceur et la formule voulue, et la charte doit être acceptée.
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
            'details' => ['exclude_unless:topic,annonce', 'required', 'array'],
            'details.company' => ['exclude_unless:topic,annonce', 'required', 'string', 'max:120'],
            'details.website' => ['exclude_unless:topic,annonce', 'required', 'string', 'max:300', 'url:http,https'],
            'details.siret' => ['exclude_unless:topic,annonce', 'nullable', 'string', 'max:30'],
            'details.plan' => ['exclude_unless:topic,annonce', 'required', 'string', Rule::in(array_keys(ContactMessage::PLANS))],
            'details.start' => ['exclude_unless:topic,annonce', 'nullable', 'date_format:Y-m-d'],
            'details.visual' => ['exclude_unless:topic,annonce', 'nullable', 'string', 'max:500', 'url:http,https'],
            'details.charter' => ['exclude_unless:topic,annonce', 'accepted'],
        ];
    }

    /**
     * Détails d'une demande d'annonce, prêts à garder (sans la case de charte).
     *
     * @return array<string, string|null>|null
     */
    public function advertisingDetails(): ?array
    {
        if ($this->validated('topic') !== ContactMessage::ADVERTISING) {
            return null;
        }

        $details = $this->validated('details');

        return [
            'company' => $details['company'],
            'website' => $details['website'],
            'siret' => $details['siret'] ?? null,
            'plan' => $details['plan'],
            'start' => $details['start'] ?? null,
            'visual' => $details['visual'] ?? null,
        ];
    }

    /** Envoi d'un robot : champ caché rempli, ou formulaire rempli en moins de 3 secondes. */
    public function looksAutomated(): bool
    {
        return filled($this->validated('website'))
            || (int) ($this->validated('elapsed') ?? 0) < 3000;
    }
}
