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

    public function test_new_pages_go_after_their_siblings(): void
    {
        $first = $this->postJson('/api/v1/notes', ['title' => 'One'])->json('data');
        $second = $this->postJson('/api/v1/notes', ['title' => 'Two'])->json('data');

        $this->assertGreaterThan($first['position'], $second['position']);
    }

    public function test_pages_can_be_reordered_and_moved_in_one_request(): void
    {
        $parent = $this->page(['title' => 'Parent']);
        $a = $this->page(['title' => 'A']);
        $b = $this->page(['title' => 'B']);
        $child = $this->page(['title' => 'Child', 'parent_id' => $parent->id]);
        $stamp = $a->fresh()->updated_at;

        $this->postJson('/api/v1/notes/reorder', ['parent_id' => $parent->id, 'ids' => [$b->id, $child->id, $a->id]])
            ->assertOk()
            ->assertJsonPath('data.0.id', $b->id)
            ->assertJsonPath('data.0.parent_id', $parent->id)
            ->assertJsonPath('data.2.position', 2);

        $this->assertSame([$b->id, $child->id, $a->id], Note::where('parent_id', $parent->id)->orderBy('position')->pluck('id')->all());
        $this->assertEquals($stamp, $a->fresh()->updated_at, 'reordering is not an edit');

        $this->postJson('/api/v1/notes/reorder', ['parent_id' => null, 'ids' => [$a->id]])->assertOk()->assertJsonPath('data.0.parent_id', null);
    }

    public function test_reorder_refuses_cycles_and_other_users_pages(): void
    {
        $a = $this->page();
        $b = $this->page(['parent_id' => $a->id]);
        $other = Note::create(['user_id' => User::factory()->create()->id, 'title' => 'Not mine']);

        $this->postJson('/api/v1/notes/reorder', ['parent_id' => $b->id, 'ids' => [$a->id]])->assertJsonValidationErrors('parent_id');
        $this->postJson('/api/v1/notes/reorder', ['parent_id' => null, 'ids' => [$other->id]])->assertJsonValidationErrors('ids.0');
        $this->postJson('/api/v1/notes/reorder', ['parent_id' => null, 'ids' => [$a->id, $a->id]])->assertJsonValidationErrors('ids.0');
        $this->assertSame($a->id, $b->fresh()->parent_id);
    }

    public function test_moving_a_page_puts_it_last_under_the_new_parent(): void
    {
        $parent = $this->page();
        $this->page(['parent_id' => $parent->id, 'position' => 5]);
        $page = $this->page();

        $this->patchJson("/api/v1/notes/{$page->id}", ['parent_id' => $parent->id])->assertOk()->assertJsonPath('data.position', 6);
    }
}
