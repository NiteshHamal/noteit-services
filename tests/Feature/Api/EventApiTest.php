<?php

namespace Tests\Feature\Api;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_a_single_event_can_be_created(): void
    {
        $this->postJson('/api/v1/events', [
            'title' => 'Dentist',
            'starts_at' => '2027-01-12T09:00:00Z',
            'ends_at' => '2027-01-12T10:00:00Z',
        ])
            ->assertCreated()
            ->assertJsonPath('data.recurrence', 'none')
            ->assertJsonPath('data.starts_at', '2027-01-12T09:00:00+00:00');
    }

    public function test_a_recurring_event_keeps_its_rule(): void
    {
        $this->postJson('/api/v1/events', [
            'title' => 'Lecture',
            'starts_at' => '2027-01-11T10:00:00Z',
            'ends_at' => '2027-01-11T12:00:00Z',
            'recurrence' => 'weekly',
            'recurrence_interval' => 2,
            'recurrence_until' => '2027-04-01',
        ])
            ->assertCreated()
            ->assertJsonPath('data.recurrence', 'weekly')
            ->assertJsonPath('data.recurrence_interval', 2)
            ->assertJsonPath('data.recurrence_until', '2027-04-01');
    }

    public function test_an_event_keeps_the_colour_picked_for_it(): void
    {
        $id = $this->postJson('/api/v1/events', [
            'title' => 'Gym',
            'color' => 'green',
            'starts_at' => '2027-01-12T18:00:00Z',
            'ends_at' => '2027-01-12T19:00:00Z',
        ])->assertCreated()->assertJsonPath('data.color', 'green')->json('data.id');

        $this->patchJson('/api/v1/events/'.$id, ['color' => null])->assertOk()->assertJsonPath('data.color', null);

        $this->getJson('/api/v1/calendar?from='.urlencode('2027-01-12T00:00:00Z').'&to='.urlencode('2027-01-13T00:00:00Z'))
            ->assertOk()->assertJsonPath('data.events.0.color', null);
        $this->patchJson('/api/v1/events/'.$id, ['color' => 'pink'])->assertOk();
        $this->getJson('/api/v1/calendar?from='.urlencode('2027-01-12T00:00:00Z').'&to='.urlencode('2027-01-13T00:00:00Z'))
            ->assertJsonPath('data.events.0.color', 'pink');
    }

    public function test_all_day_events_span_days_and_never_clash(): void
    {
        $this->postJson('/api/v1/events', [
            'title' => 'Trip',
            'all_day' => true,
            'starts_at' => '2027-01-12T00:00:00Z',
            'ends_at' => '2027-01-15T00:00:00Z',
        ])->assertCreated()->assertJsonPath('data.all_day', true);
        $this->postJson('/api/v1/events', [
            'title' => 'Meeting',
            'starts_at' => '2027-01-13T10:00:00Z',
            'ends_at' => '2027-01-13T11:00:00Z',
        ])->assertCreated()->assertJsonPath('data.all_day', false);

        $window = $this->getJson('/api/v1/calendar?from='.urlencode('2027-01-12T00:00:00Z').'&to='.urlencode('2027-01-16T00:00:00Z'))->assertOk();

        $this->assertSame([true, false], $window->json('data.events.*.all_day'));
        $this->assertSame([], $window->json('data.conflicts'));
    }

    public function test_an_event_has_a_location_and_a_reminder(): void
    {
        $id = $this->postJson('/api/v1/events', [
            'title' => 'Dentist',
            'location' => 'Main Street Clinic',
            'reminder_minutes' => 30,
            'starts_at' => '2027-01-12T09:00:00Z',
            'ends_at' => '2027-01-12T10:00:00Z',
        ])->assertCreated()
            ->assertJsonPath('data.location', 'Main Street Clinic')
            ->assertJsonPath('data.reminder_minutes', 30)
            ->json('data.id');

        $this->getJson('/api/v1/calendar?from='.urlencode('2027-01-12T00:00:00Z').'&to='.urlencode('2027-01-13T00:00:00Z'))
            ->assertJsonPath('data.events.0.location', 'Main Street Clinic')
            ->assertJsonPath('data.events.0.reminder_minutes', 30);

        $this->patchJson('/api/v1/events/'.$id, ['reminder_minutes' => null, 'location' => null])
            ->assertOk()->assertJsonPath('data.reminder_minutes', null)->assertJsonPath('data.location', null);
    }

    public function test_reminders_are_limited_to_the_offered_choices(): void
    {
        $this->postJson('/api/v1/events', [
            'title' => 'Dentist',
            'reminder_minutes' => 7,
            'starts_at' => '2027-01-12T09:00:00Z',
            'ends_at' => '2027-01-12T10:00:00Z',
        ])->assertUnprocessable()->assertJsonValidationErrors('reminder_minutes');
    }

    public function test_only_palette_colours_are_accepted(): void
    {
        $this->postJson('/api/v1/events', [
            'title' => 'Gym',
            'color' => '#ff0000',
            'starts_at' => '2027-01-12T18:00:00Z',
            'ends_at' => '2027-01-12T19:00:00Z',
        ])->assertUnprocessable()->assertJsonValidationErrors('color');
    }

    public function test_end_must_be_after_start(): void
    {
        $this->postJson('/api/v1/events', [
            'title' => 'Backwards',
            'starts_at' => '2027-01-12T10:00:00Z',
            'ends_at' => '2027-01-12T09:00:00Z',
        ])->assertUnprocessable()->assertJsonValidationErrors('ends_at');
    }

    public function test_unknown_recurrence_is_rejected(): void
    {
        $this->postJson('/api/v1/events', [
            'title' => 'X',
            'starts_at' => '2027-01-12T09:00:00Z',
            'ends_at' => '2027-01-12T10:00:00Z',
            'recurrence' => 'yearly',
        ])->assertUnprocessable()->assertJsonValidationErrors('recurrence');
    }

    public function test_partial_update_cannot_make_the_end_precede_the_start(): void
    {
        $event = Event::factory()->create([
            'user_id' => $this->user->id,
            'starts_at' => '2027-01-12 09:00:00',
            'ends_at' => '2027-01-12 10:00:00',
        ]);

        $this->patchJson('/api/v1/events/'.$event->id, ['ends_at' => '2027-01-12T08:00:00Z'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ends_at');
    }

    public function test_switching_back_to_no_recurrence_resets_the_rule(): void
    {
        $event = Event::factory()->create([
            'user_id' => $this->user->id,
            'recurrence' => 'daily',
            'recurrence_interval' => 3,
            'recurrence_until' => '2027-06-01',
        ]);

        $this->patchJson('/api/v1/events/'.$event->id, ['recurrence' => 'none'])
            ->assertOk()
            ->assertJsonPath('data.recurrence_interval', 1)
            ->assertJsonPath('data.recurrence_until', null);
    }

    public function test_an_event_can_be_deleted(): void
    {
        $event = Event::factory()->create(['user_id' => $this->user->id]);

        $this->deleteJson('/api/v1/events/'.$event->id)->assertNoContent();

        $this->assertDatabaseMissing('events', ['id' => $event->id]);
    }

    public function test_other_users_events_are_not_accessible(): void
    {
        $foreign = Event::factory()->create();

        $this->getJson('/api/v1/events/'.$foreign->id)->assertNotFound();
        $this->patchJson('/api/v1/events/'.$foreign->id, ['title' => 'Hacked'])->assertNotFound();
        $this->deleteJson('/api/v1/events/'.$foreign->id)->assertNotFound();
    }
}
