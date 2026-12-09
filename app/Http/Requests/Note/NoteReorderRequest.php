<?php

namespace App\Http\Requests\Note;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NoteReorderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The pages that should sit under `parent_id` (null = top level), in this order.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $own = Rule::exists('notes', 'id')->where('user_id', $this->user()->id);

        return [
            'parent_id' => ['present', 'nullable', 'integer', $own],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'distinct', $own],
        ];
    }
}
