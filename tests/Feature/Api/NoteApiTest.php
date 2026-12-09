<?php

namespace Tests\Feature\Api;

use App\Models\Note;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NoteApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_a_note_can_be_created_with_normalised_tags(): void
    {
        $response = $this->postJson('/api/v1/notes', [
            'title' => 'Lecture notes',
            'body' => '# Heading',
            'tags' => ['Uni', ' uni ', 'Cloud'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Lecture notes')
            ->assertJsonPath('data.tags', ['cloud', 'uni']);

        $this->assertDatabaseHas('notes', ['title' => 'Lecture notes', 'user_id' => $this->user->id]);
        $this->assertDatabaseCount('tags', 2);
    }

    public function test_title_is_required(): void
    {
        $this->postJson('/api/v1/notes', ['body' => 'no title'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
    }

    public function test_markdown_is_rendered_and_raw_html_is_stripped(): void
    {
        $response = $this->postJson('/api/v1/notes', [
            'title' => 'Markdown',
            'body' => '**bold** <script>alert(1)</script>',
        ])->assertCreated();

        $html = $response->json('data.body_html');

        $this->assertStringContainsString('<strong>bold</strong>', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_listing_only_returns_the_users_own_notes_pinned_first(): void
    {
        Note::factory()->create(['user_id' => $this->user->id, 'title' => 'Normal']);
        Note::factory()->create(['user_id' => $this->user->id, 'title' => 'Pinned', 'is_pinned' => true]);
        Note::factory()->create(['title' => 'Someone else']);

        $titles = $this->getJson('/api/v1/notes')->assertOk()->json('data.*.title');

        $this->assertSame(['Pinned', 'Normal'], $titles);
    }

    public function test_notes_can_be_searched_and_filtered_by_tag(): void
    {
        $this->postJson('/api/v1/notes', ['title' => 'Azure deployment', 'body' => 'App Service', 'tags' => ['cloud']]);
        $this->postJson('/api/v1/notes', ['title' => 'Shopping', 'body' => 'milk and eggs', 'tags' => ['home']]);

        $this->assertSame(['Azure deployment'], $this->getJson('/api/v1/notes?search=app+service')->json('data.*.title'));
        $this->assertSame(['Shopping'], $this->getJson('/api/v1/notes?tag=home')->json('data.*.title'));
    }

    public function test_a_note_can_be_updated_partially(): void
    {
        $note = Note::factory()->create(['user_id' => $this->user->id, 'title' => 'Old', 'body' => 'Keep me']);

        $this->patchJson('/api/v1/notes/'.$note->id, ['title' => 'New', 'tags' => ['x']])
            ->assertOk()
            ->assertJsonPath('data.title', 'New')
            ->assertJsonPath('data.body', 'Keep me')
            ->assertJsonPath('data.tags', ['x']);
    }

    public function test_a_note_can_be_deleted(): void
    {
        $note = Note::factory()->create(['user_id' => $this->user->id]);

        $this->deleteJson('/api/v1/notes/'.$note->id)->assertNoContent();

        $this->assertDatabaseMissing('notes', ['id' => $note->id]);
    }

    public function test_other_users_notes_are_not_accessible(): void
    {
        $foreign = Note::factory()->create();

        $this->getJson('/api/v1/notes/'.$foreign->id)->assertNotFound();
        $this->patchJson('/api/v1/notes/'.$foreign->id, ['title' => 'Hacked'])->assertNotFound();
        $this->deleteJson('/api/v1/notes/'.$foreign->id)->assertNotFound();

        $this->assertDatabaseHas('notes', ['id' => $foreign->id, 'title' => $foreign->title]);
    }
}
