<?php

namespace App\Http\Resources;

use App\Models\Note;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/** @mixin Note */
class NoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'icon' => $this->icon,
            'cover' => $this->cover,
            'parent_id' => $this->parent_id,
            'position' => $this->position,
            'body' => $this->body,
            // Markdown rendered on the server; raw HTML in the note is stripped and unsafe links are blocked.
            'body_html' => Str::markdown($this->body ?? '', [
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
            ]),
            'is_pinned' => $this->is_pinned,
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->pluck('name')->sort()->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
