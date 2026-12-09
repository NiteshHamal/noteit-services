<?php

namespace App\Services;

use App\Contracts\Repositories\TodoRepositoryInterface;
use App\Models\Todo;
use App\Models\User;
use App\Support\Time;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * To-dos: listing by status, creating, ticking off and deleting.
 */
class TodoService
{
    public const STATUSES = ['all', 'open', 'done', 'overdue'];

    public function __construct(private readonly TodoRepositoryInterface $todos) {}

    /** @return LengthAwarePaginator<int, Todo> */
    public function list(User $user, string $status, int $perPage): LengthAwarePaginator
    {
        return $this->todos->paginateForUser($user, in_array($status, self::STATUSES, true) ? $status : 'all', $perPage);
    }

    public function get(User $user, int $id): Todo
    {
        return $this->todos->findForUser($user, $id);
    }

    /** @param  array<string, mixed>  $data  validated input */
    public function create(User $user, array $data): Todo
    {
        $isDone = (bool) ($data['is_done'] ?? false);

        /** @var Todo */
        return $this->todos->create([
            'user_id' => $user->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'due_at' => Time::toUtc($data['due_at'] ?? null),
            'priority' => $data['priority'] ?? 'medium',
            'is_done' => $isDone,
            'completed_at' => $isDone ? now() : null,
        ]);
    }

    /** @param  array<string, mixed>  $data  validated input (any subset of fields) */
    public function update(User $user, int $id, array $data): Todo
    {
        $todo = $this->todos->findForUser($user, $id);

        if (array_key_exists('due_at', $data)) {
            $data['due_at'] = Time::toUtc($data['due_at']);
        }

        // Only stamp completed_at when the done-state actually changes.
        if (array_key_exists('is_done', $data) && (bool) $data['is_done'] !== $todo->is_done) {
            $data['completed_at'] = $data['is_done'] ? now() : null;
        }

        $this->todos->update($todo, $data);

        return $todo->fresh();
    }

    public function delete(User $user, int $id): void
    {
        $this->todos->delete($this->todos->findForUser($user, $id));
    }
}
