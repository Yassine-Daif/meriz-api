<?php

namespace App\Http\Requests\Exams;

use App\Models\ExamEvent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Ce que le navigateur de l'élève signale : une liste fermée de types,
 * rien d'autre. Le serveur ne croit pas ce signalement, il le range comme
 * tel (source client).
 */
class StoreExamEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('reportExamEvent', $this->route('assignment'));

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(ExamEvent::CLIENT_TYPES)],
        ];
    }
}
