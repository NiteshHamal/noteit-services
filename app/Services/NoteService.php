<?php

namespace App\Services;

use App\Contracts\Repositories\NoteRepositoryInterface;
use App\Models\Note;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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
            $note = $this->notes->create(['user_id' => $user->id] + Arr::only($data, self::FIELDS));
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
            $this->notes->update($note, Arr::only($data, self::FIELDS));

            if (array_key_exists('tags', $data)) {
                $this->notes->syncTags($user, $note, $data['tags']);
            }
        });

        return $note->fresh('tags');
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
