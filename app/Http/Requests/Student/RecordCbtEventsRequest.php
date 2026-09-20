<?php

namespace App\Http\Requests\Student;

use Illuminate\Foundation\Http\FormRequest;

class RecordCbtEventsRequest extends FormRequest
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
            'events' => ['required', 'array', 'min:1', 'max:50'],
            'events.*.id' => ['required', 'string', 'max:36'],
            'events.*.type' => ['required', 'string', 'max:40'],
            'events.*.occurred_at' => ['nullable', 'string', 'max:40'],
        ];
    }
}
