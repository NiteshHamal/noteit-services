<?php

namespace Tests\Feature\Api;

use App\Models\Event;
use App\Models\Note;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SearchApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_it_finds_pages_todos_and_events_by_title_or_text(): void
    {
        Note::factory()->for($this->user)->create(['title' => 'Azure deployment', 'body' => 'steps']);
        Note::factory()->for($this->user)->create(['title' => 'Groceries', 'body' => 'remember the azure paint']);
        Note::factory()->for($this->user)->create(['title' => 'Unrelated', 'body' => 'nothing here']);
        Todo::factory()->for($this->user)->create(['title' => 'Deploy to Azure']);
        Event::factory()->for($this->user)->create(['title' => 'Lecture', 'description' => 'Azure App Service demo']);

        $response = $this->getJson('/api/v1/search?q=azure')->assertOk();

        // title match first, then the body match
        $this->assertSame(['Azure deployment', 'Groceries'], array_column($response->json('data.notes'), 'title'));
        $this->assertSame(['Deploy to Azure'], array_column($response->json('data.todos'), 'title'));
        $this->assertSame(['Lecture'], array_column($response->json('data.events'), 'title'));
    }

    public function test_it_only_searches_the_signed_in_users_data(): void
    {
        Note::factory()->for(User::factory())->create(['title' => 'Secret plan']);

        $this->getJson('/api/v1/search?q=secret')
            ->assertOk()
            ->assertJsonCount(0, 'data.notes');
    }

    public function test_the_limit_applies_per_kind(): void
    {
        Todo::factory()->for($this->user)->count(4)->create(['title' => 'Read chapter']);

        $this->getJson('/api/v1/search?q=chapter&limit=2')->assertOk()->assertJsonCount(2, 'data.todos');
        $this->getJson('/api/v1/search?q=chapter')->assertOk()->assertJsonCount(4, 'data.todos');
    }

    public function test_like_wildcards_in_the_query_are_literal(): void
    {
        Note::factory()->for($this->user)->create(['title' => '100% done']);
        Note::factory()->for($this->user)->create(['title' => '100 items']);

        $this->assertSame(['100% done'], array_column($this->getJson('/api/v1/search?q='.urlencode('100%'))->json('data.notes'), 'title'));
    }

    public function test_the_query_is_required_and_bounded(): void
    {
        $this->getJson('/api/v1/search')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson('/api/v1/search?q='.str_repeat('a', 101))->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson('/api/v1/search?q=a&limit=50')->assertUnprocessable()->assertJsonValidationErrors('limit');
    }

    public function test_guests_cannot_search(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/search?q=x')->assertUnauthorized();
    }
}
