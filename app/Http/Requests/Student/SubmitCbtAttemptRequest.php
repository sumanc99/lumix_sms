<?php

namespace App\Http\Requests\Student;

use Illuminate\Foundation\Http\FormRequest;

class SubmitCbtAttemptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('student') !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'manifest' => ['present', 'array', 'max:500'],
            'manifest.*' => ['integer', 'min:0'],
        ];
    }
}
