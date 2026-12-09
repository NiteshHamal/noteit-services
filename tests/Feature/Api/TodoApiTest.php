<?php

namespace Tests\Feature\Api;

use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TodoApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_a_todo_can_be_created_with_defaults(): void
    {
        $this->postJson('/api/v1/todos', ['title' => 'Write report'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Write report')
            ->assertJsonPath('data.priority', 'medium')
            ->assertJsonPath('data.is_done', false)
            ->assertJsonPath('data.due_at', null);
    }

    public function test_due_dates_with_an_offset_are_stored_in_utc(): void
    {
        $this->postJson('/api/v1/todos', ['title' => 'Deadline', 'due_at' => '2026-12-10T12:00:00+02:00'])
            ->assertCreated()
            ->assertJsonPath('data.due_at', '2026-12-10T10:00:00+00:00');
    }

    public function test_priority_must_be_valid(): void
    {
        $this->postJson('/api/v1/todos', ['title' => 'X', 'priority' => 'urgent'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('priority');
    }

    public function test_ticking_a_todo_sets_and_clears_completed_at(): void
    {
        $todo = Todo::factory()->create(['user_id' => $this->user->id]);

        $this->patchJson('/api/v1/todos/'.$todo->id, ['is_done' => true])
            ->assertOk()
            ->assertJsonPath('data.is_done', true);
        $this->assertNotNull($todo->fresh()->completed_at);

        $this->patchJson('/api/v1/todos/'.$todo->id, ['is_done' => false])->assertOk();
        $this->assertNull($todo->fresh()->completed_at);
    }

    public function test_status_filters(): void
    {
        Todo::factory()->create(['user_id' => $this->user->id, 'title' => 'Open']);
        Todo::factory()->done()->create(['user_id' => $this->user->id, 'title' => 'Done']);
        Todo::factory()->create(['user_id' => $this->user->id, 'title' => 'Late', 'due_at' => now()->subDay()]);

        $this->assertEqualsCanonicalizing(['Open', 'Late'], $this->getJson('/api/v1/todos?status=open')->json('data.*.title'));
        $this->assertSame(['Done'], $this->getJson('/api/v1/todos?status=done')->json('data.*.title'));
        $this->assertSame(['Late'], $this->getJson('/api/v1/todos?status=overdue')->json('data.*.title'));
        $this->assertCount(3, $this->getJson('/api/v1/todos')->json('data'));
    }

    public function test_open_items_come_before_done_items(): void
    {
        Todo::factory()->done()->create(['user_id' => $this->user->id, 'title' => 'Done']);
        Todo::factory()->create(['user_id' => $this->user->id, 'title' => 'Open']);

        $this->assertSame(['Open', 'Done'], $this->getJson('/api/v1/todos')->json('data.*.title'));
    }

    public function test_other_users_todos_are_not_accessible(): void
    {
        $foreign = Todo::factory()->create();

        $this->patchJson('/api/v1/todos/'.$foreign->id, ['is_done' => true])->assertNotFound();
        $this->deleteJson('/api/v1/todos/'.$foreign->id)->assertNotFound();
    }

    public function test_a_todo_can_be_deleted(): void
    {
        $todo = Todo::factory()->create(['user_id' => $this->user->id]);

        $this->deleteJson('/api/v1/todos/'.$todo->id)->assertNoContent();

        $this->assertDatabaseMissing('todos', ['id' => $todo->id]);
    }
}
