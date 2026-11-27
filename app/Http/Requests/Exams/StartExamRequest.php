<?php

namespace App\Http\Requests\Exams;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Lancer l'examen, ou changer les outils rendus pendant qu'il tourne.
 * Un outil absent reste fermé.
 */
class StartExamRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('manage', $this->route('assignment'));

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'settings' => ['sometimes', 'array:learn,copy,export_image,export_model'],
            'settings.learn' => ['sometimes', 'boolean'],
            'settings.copy' => ['sometimes', 'boolean'],
            'settings.export_image' => ['sometimes', 'boolean'],
            'settings.export_model' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{learn: bool, copy: bool, export_image: bool, export_model: bool}
     */
    public function settings(): array
    {
        $settings = (array) $this->validated('settings', []);

        return [
            'learn' => (bool) ($settings['learn'] ?? false),
            'copy' => (bool) ($settings['copy'] ?? false),
            'export_image' => (bool) ($settings['export_image'] ?? false),
            'export_model' => (bool) ($settings['export_model'] ?? false),
        ];
    }
}
