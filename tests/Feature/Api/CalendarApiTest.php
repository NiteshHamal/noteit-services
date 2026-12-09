<?php

namespace Tests\Feature\Api;

use App\Models\Event;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CalendarApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    private function calendar(string $from, string $to)
    {
        return $this->getJson('/api/v1/calendar?from='.urlencode($from).'&to='.urlencode($to));
    }

    public function test_recurring_events_are_expanded_into_occurrences(): void
    {
        // Every Monday 10:00-12:00, started in January 2027 (2027-01-04 is a Monday)
        Event::factory()->create([
            'user_id' => $this->user->id,
            'title' => 'Lecture',
            'starts_at' => '2027-01-04 10:00:00',
            'ends_at' => '2027-01-04 12:00:00',
            'recurrence' => 'weekly',
        ]);

        $response = $this->calendar('2027-02-01T00:00:00Z', '2027-03-01T00:00:00Z')->assertOk();

        $starts = $response->json('data.events.*.start');

        $this->assertSame([
            '2027-02-01T10:00:00+00:00',
            '2027-02-08T10:00:00+00:00',
            '2027-02-15T10:00:00+00:00',
            '2027-02-22T10:00:00+00:00',
        ], $starts);
        $this->assertTrue($response->json('data.events.0.is_recurring'));
    }

    public function test_overlapping_events_are_reported_as_conflicts(): void
    {
        Event::factory()->create(['user_id' => $this->user->id, 'title' => 'Lecture', 'starts_at' => '2027-02-01 10:00:00', 'ends_at' => '2027-02-01 12:00:00']);
        Event::factory()->create(['user_id' => $this->user->id, 'title' => 'Meeting', 'starts_at' => '2027-02-01 11:00:00', 'ends_at' => '2027-02-01 12:30:00']);
        Event::factory()->create(['user_id' => $this->user->id, 'title' => 'Lunch', 'starts_at' => '2027-02-01 12:30:00', 'ends_at' => '2027-02-01 13:30:00']);

        $response = $this->calendar('2027-02-01T00:00:00Z', '2027-02-02T00:00:00Z')->assertOk();

        $response->assertJsonCount(3, 'data.events')
            ->assertJsonCount(1, 'data.conflicts')
            ->assertJsonPath('data.conflicts.0.first.title', 'Lecture')
            ->assertJsonPath('data.conflicts.0.second.title', 'Meeting');
    }

    public function test_todos_due_in_the_window_are_included(): void
    {
        Todo::factory()->create(['user_id' => $this->user->id, 'title' => 'In window', 'due_at' => '2027-02-10 09:00:00']);
        Todo::factory()->create(['user_id' => $this->user->id, 'title' => 'Outside', 'due_at' => '2027-04-10 09:00:00']);
        Todo::factory()->create(['user_id' => $this->user->id, 'title' => 'No date']);

        $this->assertSame(
            ['In window'],
            $this->calendar('2027-02-01T00:00:00Z', '2027-03-01T00:00:00Z')->assertOk()->json('data.todos.*.title'),
        );
    }

    public function test_events_of_other_users_are_excluded(): void
    {
        Event::factory()->create(['starts_at' => '2027-02-01 10:00:00', 'ends_at' => '2027-02-01 11:00:00']);

        $this->calendar('2027-02-01T00:00:00Z', '2027-03-01T00:00:00Z')
            ->assertOk()
            ->assertJsonCount(0, 'data.events');
    }

    public function test_range_is_validated(): void
    {
        $this->getJson('/api/v1/calendar')->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);

        $this->calendar('2027-03-01T00:00:00Z', '2027-02-01T00:00:00Z')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $this->calendar('2027-01-01T00:00:00Z', '2029-01-01T00:00:00Z')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }
}
