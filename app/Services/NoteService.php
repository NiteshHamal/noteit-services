<?php

namespace App\Services;

use App\Contracts\Repositories\NoteRepositoryInterface;
use App\Models\Note;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Notes ("pages"): listing, creating, editing, moving within the page tree and deleting.
 */
class NoteService
{
    /** Columns a client may set directly. */
    private const FIELDS = ['title', 'icon', 'cover', 'parent_id', 'body', 'is_pinned'];

    public function __construct(private readonly NoteRepositoryInterface $notes) {}

    /**
     * @param  int|'root'|null  $parentId
     * @return LengthAwarePaginator<int, Note>
     */
    public function list(User $user, ?string $search, ?string $tag, int|string|null $parentId, int $perPage): LengthAwarePaginator
    {
        return $this->notes->paginateForUser($user, $search, $tag, $parentId, $perPage);
    }

    public function get(User $user, int $id): Note
    {
        return $this->notes->findForUser($user, $id);
    }

    /** @param  array<string, mixed>  $data  validated input */
    public function create(User $user, array $data): Note
    {
        return DB::transaction(function () use ($user, $data) {
            /** @var Note $note */
            $fields = Arr::only($data, self::FIELDS);
            // a new page goes after its siblings
            $fields['position'] = $this->notes->nextPosition($user, $fields['parent_id'] ?? null);
            $note = $this->notes->create(['user_id' => $user->id] + $fields);
            $this->notes->syncTags($user, $note, $data['tags'] ?? []);

            return $note->load('tags');
        });
    }

    /** @param  array<string, mixed>  $data  validated input (any subset of fields) */
    public function update(User $user, int $id, array $data): Note
    {
        $note = $this->notes->findForUser($user, $id);

        if (! empty($data['parent_id']) && $this->wouldCreateCycle($note, (int) $data['parent_id'])) {
            throw ValidationException::withMessages(['parent_id' => 'A page cannot be moved inside itself or one of its sub-pages.']);
        }

        DB::transaction(function () use ($user, $note, $data) {
            $fields = Arr::only($data, self::FIELDS);
            // moved under another parent: it goes after its new siblings
            if (array_key_exists('parent_id', $fields) && $fields['parent_id'] !== $note->parent_id) {
                $fields['position'] = $this->notes->nextPosition($user, $fields['parent_id']);
            }
            $this->notes->update($note, $fields);

            if (array_key_exists('tags', $data)) {
                $this->notes->syncTags($user, $note, $data['tags']);
            }
        });

        return $note->fresh('tags');
    }

    /**
     * Put pages under a parent (null = top level) in the given order.
     *
     * @param  list<int>  $ids  validated: the user's own pages, no duplicates
     * @return Collection<int, Note>
     */
    public function reorder(User $user, ?int $parentId, array $ids): Collection
    {
        if ($parentId !== null) {
            foreach ($ids as $id) {
                if ($this->wouldCreateCycle($this->notes->findForUser($user, $id), $parentId)) {
                    throw ValidationException::withMessages(['parent_id' => 'A page cannot be moved inside itself or one of its sub-pages.']);
                }
            }
        }

        return DB::transaction(function () use ($user, $parentId, $ids) {
            foreach (array_values($ids) as $position => $id) {
                $this->notes->place($user, $id, $parentId, $position);
            }

            return $this->notes->manyForUser($user, $ids);
        });
    }

    /** Deleting a page deletes its sub-pages (foreign key cascade). */
    public function delete(User $user, int $id): void
    {
        $this->notes->delete($this->notes->findForUser($user, $id));
    }

    /** True when $parentId is the note itself or one of its descendants. */
    private function wouldCreateCycle(Note $note, int $parentId): bool
    {
        $seen = [];

        for ($id = $parentId; $id !== null && ! isset($seen[$id]); $id = $this->notes->parentIdOf($id)) {
            if ($id === $note->id) {
                return true;
            }
            $seen[$id] = true;
        }

        return false;
    }
}
