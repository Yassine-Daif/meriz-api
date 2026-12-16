<?php

namespace App\Http\Requests\Assignments;

use App\Enums\AssignmentType;
use App\Models\Assignment;
use App\Rules\MaxBytes;
use App\Support\ConventionsRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreAssignmentRequest extends FormRequest
{
    /**
     * L'autorisation passe avant la validation.
     */
    public function authorize(): bool
    {
        Gate::authorize('create', [Assignment::class, $this->route('classroom')]);

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return self::fieldRules();
    }

    /**
     * Données validées, date limite convertie en UTC pour ne pas perdre le
     * décalage horaire envoyé par le client.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function normalize(array $validated): array
    {
        if (isset($validated['due_at'])) {
            $validated['due_at'] = Carbon::parse($validated['due_at'])->utc();
        }
        if (isset($validated['conventions_settings'])) {
            $validated['conventions_settings']['imposed'] = (bool) $validated['conventions_settings']['imposed'];
        }
        if (isset($validated['interface_settings'])) {
            foreach (['export_image', 'export_model'] as $field) {
                $validated['interface_settings'][$field] = (bool) $validated['interface_settings'][$field];
            }
        }

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    public function assignmentData(): array
    {
        return self::normalize($this->validated());
    }

    /**
     * Règles communes à la création et à la modification.
     *
     * @return array<string, array<mixed>>
     */
    public static function fieldRules(): array
    {
        // Base et corrigé sont des contenus de document : JSON, taille bornée,
        // stockés tels quels.
        $content = ['bail', 'nullable', 'string', new MaxBytes(config('documents.max_content_bytes')), 'json'];

        return [
            'title' => ['required', 'string', 'max:200'],
            'instructions' => ['required', 'string', 'max:'.config('assignments.max_instructions_chars')],
            'type' => ['required', Rule::enum(AssignmentType::class)],
            'due_at' => ['nullable', 'date'],
            'base_content' => $content,
            'solution_content' => $content,
            // Une liste explicite et complète évite les réglages partiels ambigus.
            'interface_settings' => ['nullable', 'array:views,export_image,export_model'],
            'interface_settings.views' => ['required_with:interface_settings', 'array', 'list', 'min:1', 'max:6'],
            'interface_settings.views.*' => ['required', 'string', 'distinct', Rule::in(['dictionnaire', 'mcd', 'mld', 'mpd', 'sql', 'code'])],
            'interface_settings.export_image' => ['required_with:interface_settings', 'boolean'],
            'interface_settings.export_model' => ['required_with:interface_settings', 'boolean'],
            // Conventions du devoir : le réglage et s'il est imposé aux élèves.
            'conventions_settings' => ['nullable', 'array:conventions,imposed'],
            ...ConventionsRules::for('conventions_settings.conventions', true),
            'conventions_settings.conventions' => ['required_with:conventions_settings', 'array:'.implode(',', ConventionsRules::KEYS)],
            'conventions_settings.imposed' => ['required_with:conventions_settings', 'boolean'],
        ];
    }
}
