<?php

namespace App\Http\Requests\Event;

use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Same fields as creating an event, but every field is optional (PATCH-friendly).
     * The "ends after it starts" rule across stored + submitted values is checked in the controller.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'color' => ['sometimes', 'nullable', Rule::in(Event::COLORS)],
            'location' => ['sometimes', 'nullable', 'string', 'max:200'],
            'reminder_minutes' => ['sometimes', 'nullable', 'integer', Rule::in(Event::REMINDERS)],
            'starts_at' => ['sometimes', 'required', 'date'],
            'ends_at' => ['sometimes', 'required', 'date'],
            'all_day' => ['sometimes', 'boolean'],
            'recurrence' => ['sometimes', Rule::in(Event::RECURRENCES)],
            'recurrence_interval' => ['sometimes', 'integer', 'min:1', 'max:52'],
            'recurrence_until' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
