<?php

namespace App\Contracts\Repositories;

use App\Models\Note;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends RepositoryInterface<Note>
 */
interface NoteRepositoryInterface extends RepositoryInterface
{
    /**
     * Pinned first, then most recently edited.
     *
     * @param  int|'root'|null  $parentId  'root' = top-level pages only
     * @return LengthAwarePaginator<int, Note>
     */
    public function paginateForUser(User $user, ?string $search, ?string $tag, int|string|null $parentId, int $perPage): LengthAwarePaginator;

    /** Throws ModelNotFoundException for another user's note (the API answers 404). */
    /**
     * Best matches for a quick search: title matches first, then the most recently edited.
     *
     * @return Collection<int, Note>
     */
    public function searchForUser(User $user, string $term, int $limit): Collection;

    public function findForUser(User $user, int $id): Note;

    /** The id of the page a note sits inside, or null for a top-level page. */
    public function parentIdOf(int $noteId): ?int;

    /**
     * Replace a note's tags. Names are per user, trimmed, lower-cased and de-duplicated.
     *
     * @param  list<string>  $names
     */
    public function syncTags(User $user, Note $note, array $names): void;

    /** The position after the last sibling under $parentId (null = top level). */
    public function nextPosition(User $user, ?int $parentId): int;

    /** Set one page's parent and position without touching updated_at. */
    public function place(User $user, int $id, ?int $parentId, int $position): void;

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Note>
     */
    public function manyForUser(User $user, array $ids): Collection;
}
