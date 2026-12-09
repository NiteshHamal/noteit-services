<?php

namespace App\Models;

use App\Models\Concerns\SearchesText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Note extends Model
{
    /** Cover colours a page may use (the client's palette names). */
    public const COVERS = ['gray', 'blue', 'purple', 'green', 'orange', 'pink', 'teal', 'brown', 'red', 'sunset', 'ocean', 'forest'];

    use HasFactory;
    use SearchesText;

    protected $guarded = ['id'];

    /** Mirror the column default so a freshly created note reports false, not null. */
    protected $attributes = [
        'is_pinned' => false,
        'position' => 0,
    ];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The page this note sits inside (null = top-level page). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Note::class, 'parent_id');
    }

    /** Sub-pages. */
    public function children(): HasMany
    {
        return $this->hasMany(Note::class, 'parent_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /** Free-text search (scopeSearch) looks at the title and the Markdown body. */
    protected function searchColumns(): array
    {
        return ['title', 'body'];
    }

    public function scopeWithTag(Builder $query, ?string $tag): Builder
    {
        if ($tag === null || trim($tag) === '') {
            return $query;
        }

        return $query->whereHas('tags', fn (Builder $q) => $q->where('name', mb_strtolower(trim($tag))));
    }
}
