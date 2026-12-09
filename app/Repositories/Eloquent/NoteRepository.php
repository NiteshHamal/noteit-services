<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\NoteRepositoryInterface;
use App\Models\Note;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<Note>
 */
class NoteRepository extends BaseRepository implements NoteRepositoryInterface
{
    public function __construct(Note $model)
    {
        parent::__construct($model);
    }

    public function paginateForUser(User $user, ?string $search, ?string $tag, int|string|null $parentId, int $perPage): LengthAwarePaginator
    {
        return $user->notes()
            ->with('tags')
            ->search($search)
            ->withTag($tag)
            ->when($parentId === 'root', fn ($q) => $q->whereNull('parent_id'))
            ->when(is_int($parentId), fn ($q) => $q->where('parent_id', $parentId))
            ->orderByDesc('is_pinned')
            ->orderByDesc('updated_at')
            ->paginate($perPage);
    }

    public function searchForUser(User $user, string $term, int $limit): Collection
    {
        return $this->titleMatchesFirst($user->notes()->search($term), $term)
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get();
    }

    public function findForUser(User $user, int $id): Note
    {
        return $user->notes()->with('tags')->findOrFail($id);
    }

    public function parentIdOf(int $noteId): ?int
    {
        $parentId = $this->query()->whereKey($noteId)->value('parent_id');

        return $parentId === null ? null : (int) $parentId;
    }

    public function nextPosition(User $user, ?int $parentId): int
    {
        $max = $user->notes()->where('parent_id', $parentId)->max('position');

        return $max === null ? 0 : (int) $max + 1;
    }

    public function place(User $user, int $id, ?int $parentId, int $position): void
    {
        // a plain update: reordering is not an edit, so updated_at stays as it was
        $user->notes()->whereKey($id)->toBase()->update(['parent_id' => $parentId, 'position' => $position]);
    }

    public function manyForUser(User $user, array $ids): Collection
    {
        return $user->notes()->with('tags')->whereKey($ids)->orderBy('position')->get();
    }

    public function syncTags(User $user, Note $note, array $names): void
    {
        $tagIds = collect($names)
            ->map(fn (string $name) => mb_strtolower(trim($name)))
            ->filter()
            ->unique()
            ->map(fn (string $name) => Tag::firstOrCreate(['user_id' => $user->id, 'name' => $name])->id)
            ->values()
            ->all();

        $note->tags()->sync($tagIds);
    }
}
