<?php

namespace App\Http\Requests\Note;

use App\Models\Note;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NoteUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Same fields as creating a note, but every field is optional (PATCH-friendly).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'body' => ['sometimes', 'nullable', 'string', 'max:50000'],
            'is_pinned' => ['sometimes', 'boolean'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:16'],
            'cover' => ['sometimes', 'nullable', Rule::in(Note::COVERS)],
            // A parent must be one of the user's own notes (other users' ids look like they don't exist).
            'parent_id' => ['sometimes', 'nullable', 'integer', Rule::exists('notes', 'id')->where('user_id', $this->user()->id)],
            'tags' => ['sometimes', 'array', 'max:10'],
            'tags.*' => ['string', 'max:40'],
        ];
    }
}
