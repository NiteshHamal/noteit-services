<?php

namespace Tests\Feature\Api;

use App\Models\Note;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Notion-style pages: sub-pages (parent_id) and emoji icons. */
class NotePageTreeApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    private function page(array $attributes = []): Note
    {
        return Note::create($attributes + ['user_id' => $this->user->id, 'title' => 'Page']);
    }

    public function test_a_sub_page_with_an_icon_can_be_created(): void
    {
        $parent = $this->page();

        $this->postJson('/api/v1/notes', ['title' => 'Child', 'icon' => '📘', 'parent_id' => $parent->id])
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $parent->id)
            ->assertJsonPath('data.icon', '📘')
            ->assertJsonPath('data.is_pinned', false);
    }

    public function test_parent_must_belong_to_the_same_user(): void
    {
        $other = Note::create(['user_id' => User::factory()->create()->id, 'title' => 'Not mine']);

        $this->postJson('/api/v1/notes', ['title' => 'Child', 'parent_id' => $other->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('parent_id');
    }

    public function test_a_page_cannot_be_moved_inside_itself_or_a_descendant(): void
    {
        $a = $this->page();
        $b = $this->page(['parent_id' => $a->id]);
        $c = $this->page(['parent_id' => $b->id]);

        $this->patchJson("/api/v1/notes/{$a->id}", ['parent_id' => $a->id])->assertJsonValidationErrors('parent_id');
        $this->patchJson("/api/v1/notes/{$a->id}", ['parent_id' => $c->id])->assertJsonValidationErrors('parent_id');

        // Moving a sub-page back to the top level is fine.
        $this->patchJson("/api/v1/notes/{$c->id}", ['parent_id' => null])->assertOk()->assertJsonPath('data.parent_id', null);
    }

    public function test_deleting_a_page_deletes_its_sub_pages(): void
    {
        $a = $this->page();
        $b = $this->page(['parent_id' => $a->id]);
        $c = $this->page(['parent_id' => $b->id]);

        $this->deleteJson("/api/v1/notes/{$a->id}")->assertNoContent();

        $this->assertModelMissing($b);
        $this->assertModelMissing($c);
    }

    public function test_list_can_be_filtered_by_parent(): void
    {
        $root = $this->page(['title' => 'Root']);
        $this->page(['title' => 'Child', 'parent_id' => $root->id]);

        $this->getJson('/api/v1/notes?parent_id=root')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Root');
        $this->getJson("/api/v1/notes?parent_id={$root->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Child');
    }

    public function test_a_page_cover_can_be_set_and_removed(): void
    {
        $page = $this->page();

        $this->patchJson("/api/v1/notes/{$page->id}", ['cover' => 'ocean'])->assertOk()->assertJsonPath('data.cover', 'ocean');
        $this->patchJson("/api/v1/notes/{$page->id}", ['cover' => null])->assertOk()->assertJsonPath('data.cover', null);
        $this->patchJson("/api/v1/notes/{$page->id}", ['cover' => 'url(javascript:x)'])->assertJsonValidationErrors('cover');
    }
}
