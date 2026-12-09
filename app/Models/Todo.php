<?php

namespace App\Models;

use App\Models\Concerns\SearchesText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Todo extends Model
{
    use HasFactory;
    use SearchesText;

    public const PRIORITIES = ['low', 'medium', 'high'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
            'is_done' => 'boolean',
        ];
    }

    /** Free-text search (scopeSearch) looks at the title and the description. */
    protected function searchColumns(): array
    {
        return ['title', 'description'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('is_done', false);
    }

    public function scopeDone(Builder $query): Builder
    {
        return $query->where('is_done', true);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('is_done', false)
            ->whereNotNull('due_at')
            ->where('due_at', '<', now());
    }
}
