<?php

namespace App\Http\Requests\Comments;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class MoveCommentRequest extends FormRequest
{
    /**
     * L'autorisation passe avant la validation.
     */
    public function authorize(): bool
    {
        Gate::authorize('move', $this->route('comment'));

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $bound = config('comments.position_bound');
        $coordinate = ['required', 'numeric', "between:-{$bound},{$bound}"];

        return [
            'position_x' => $coordinate,
            'position_y' => $coordinate,
        ];
    }
}
