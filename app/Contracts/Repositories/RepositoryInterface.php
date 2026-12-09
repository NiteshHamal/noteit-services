<?php

namespace App\Contracts\Repositories;

use Illuminate\Database\Eloquent\Model;

/**
 * Persistence operations every repository supports.
 * Services depend on these interfaces, never on Eloquent queries directly,
 * so storage can change (or be faked in tests) without touching business logic.
 *
 * @template TModel of Model
 */
interface RepositoryInterface
{
    /** @return TModel|null */
    public function find(int $id): ?Model;

    /** @return TModel */
    public function findOrFail(int $id): Model;

    /**
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    public function create(array $attributes): Model;

    /**
     * @param  TModel  $model
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    public function update(Model $model, array $attributes): Model;

    /** @param  TModel  $model */
    public function delete(Model $model): void;

    public function count(): int;
}
