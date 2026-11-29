<?php

namespace App\Http\Requests\Exams;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class IndexExamEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('viewAsTeacher', $this->route('assignment'));

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'after' => ['nullable', 'date'],
        ];
    }
}
