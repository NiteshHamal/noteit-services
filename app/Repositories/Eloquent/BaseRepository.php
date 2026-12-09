<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\RepositoryInterface;
use App\Models\Concerns\SearchesText;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared Eloquent implementation of the generic repository operations.
 *
 * @template TModel of Model
 *
 * @implements RepositoryInterface<TModel>
 */
abstract class BaseRepository implements RepositoryInterface
{
    /** @param  TModel  $model */
    public function __construct(protected readonly Model $model) {}

    /** @return Builder<TModel> */
    protected function query(): Builder
    {
        return $this->model->newQuery();
    }

    public function find(int $id): ?Model
    {
        return $this->query()->find($id);
    }

    public function findOrFail(int $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    public function create(array $attributes): Model
    {
        return $this->query()->create($attributes);
    }

    public function update(Model $model, array $attributes): Model
    {
        $model->fill($attributes)->save();

        return $model;
    }

    public function delete(Model $model): void
    {
        $model->delete();
    }

    /** Order a search so rows whose title contains the term come first. */
    protected function titleMatchesFirst(BuilderContract $query, string $term): BuilderContract
    {
        return $query->orderByRaw("case when title like ? escape '!' then 0 else 1 end", [SearchesText::likePattern($term)]);
    }

    public function count(): int
    {
        return $this->query()->count();
    }
}
