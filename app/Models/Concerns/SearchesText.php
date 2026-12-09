<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Case-insensitive "contains" search over a model's text columns. % and _ in the term are matched literally
 * (escaped with "!", which SQLite and MySQL both accept as an ESCAPE character). The model lists its columns
 * in searchColumns().
 */
trait SearchesText
{
    /** "%term%" with LIKE wildcards in the term escaped, for "… like ? escape '!'". */
    public static function likePattern(string $term): string
    {
        return '%'.strtr(trim($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }

    /** @return list<string> */
    abstract protected function searchColumns(): array;

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if ($term === null || trim($term) === '') {
            return $query;
        }

        $like = static::likePattern($term);
        $columns = $this->searchColumns();

        return $query->where(function (Builder $q) use ($like, $columns) {
            foreach ($columns as $column) {
                $q->orWhereRaw($q->getQuery()->getGrammar()->wrap($column)." like ? escape '!'", [$like]);
            }
        });
    }
}
