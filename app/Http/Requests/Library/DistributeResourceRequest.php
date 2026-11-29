<?php

namespace App\Http\Requests\Library;

use App\Enums\TeachingRight;
use App\Models\Classroom;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DistributeResourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isTeacher();
    }

    public function rules(): array
    {
        return [
            'classroom_ids' => ['required', 'array', 'list', 'min:1', 'max:100'],
            // Classes du prof, ou dont il est co-prof avec le droit bibliothèque.
            'classroom_ids.*' => ['required', 'ulid', 'distinct', Rule::in(Classroom::taughtBy($this->user(), TeachingRight::Library)->pluck('id')->all())],
            'update_existing' => ['required', 'boolean'],
            'publish' => ['required', 'boolean'],
            'apply_settings' => ['required', 'boolean'],
            'due_at' => ['nullable', 'date'],
        ];
    }
}
