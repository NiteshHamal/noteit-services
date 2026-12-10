<?php

namespace App\Http\Requests\Event;

use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventStoreRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'color' => ['nullable', Rule::in(Event::COLORS)],
            'location' => ['nullable', 'string', 'max:200'],
            'reminder_minutes' => ['nullable', 'integer', Rule::in(Event::REMINDERS)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'all_day' => ['sometimes', 'boolean'],
            'recurrence' => ['sometimes', Rule::in(Event::RECURRENCES)],
            'recurrence_interval' => ['sometimes', 'integer', 'min:1', 'max:52'],
            'recurrence_until' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ];
    }
}
