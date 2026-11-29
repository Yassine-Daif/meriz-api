<?php

namespace App\Http\Requests\Classrooms;

use App\Enums\TeachingRight;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateCoTeacherRightsRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('manage', $this->route('classroom'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [];
        foreach (TeachingRight::cases() as $right) {
            $rules[$right->value] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * Les droits envoyés, en colonnes de la table.
     *
     * @return array<string, bool>
     */
    public function rights(): array
    {
        $columns = [];
        foreach (TeachingRight::cases() as $right) {
            if ($this->has($right->value)) {
                $columns[$right->column()] = $this->boolean($right->value);
            }
        }

        return $columns;
    }
}
