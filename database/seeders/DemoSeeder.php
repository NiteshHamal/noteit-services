<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\Note;
use App\Models\Tag;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo account for local testing and screenshots:  demo@noteit.test / password
 * Includes a recurring event and a deliberate clash so the calendar conflict list has something to show.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'demo@noteit.test'],
            ['name' => 'Demo User', 'password' => 'password'],
        );

        // Safe to run on every container start: the demo content is only added once.
        if (! $user->wasRecentlyCreated) {
            $this->command?->info('Demo user already exists, skipping demo content.');

            return;
        }

        // ---- Notes -------------------------------------------------------
        $welcome = Note::create([
            'user_id' => $user->id,
            'title' => 'Welcome to NoteIt',
            'icon' => '👋',
            'body' => implode("\n", [
                'NoteIt keeps your **notes**, **to-dos** and **calendar** in one place.',
                '',
                '## Getting started',
                '',
                '- Type `/` on an empty line to add headings, lists, to-dos, quotes, code or dividers',
                '- Markdown shortcuts work too: `#`, `-`, `1.`, `[]` or `>` followed by a space, three backticks for code, `---` for a divider',
                '- Select text to make it **bold**, *italic*, ~~struck~~ or a [link](https://learn.microsoft.com/azure/app-service/)',
                '- Drag the ⋮⋮ handle to move a block',
                '',
                '## Try it',
                '',
                '- [x] Open this page',
                '- [ ] Create a sub-page from the ⋯ menu',
                '- [ ] Pin a page to the sidebar with ☆',
                '',
                '> Everything saves automatically while you type.',
            ]),
            'is_pinned' => true,
        ]);
        $this->tag($user, $welcome, ['welcome']);

        $cloud = Note::create([
            'user_id' => $user->id,
            'title' => 'Cloud Computing - deployment checklist',
            'icon' => '☁️',
            'body' => "1. Create the App Service\n2. Create the MySQL database\n3. Set app settings (APP_KEY, DB_*)\n4. Deploy and run migrations\n5. Check `/api/v1/health`",
        ]);
        $this->tag($user, $cloud, ['uni', 'cloud']);

        Note::create([
            'user_id' => $user->id,
            'parent_id' => $cloud->id,
            'title' => 'App settings',
            'icon' => '🔒',
            'body' => implode("\n", [
                'Set these in **Configuration → Application settings**:',
                '',
                '```',
                'APP_KEY=base64:...',
                'APP_URL=https://noteit-yourname.azurewebsites.net',
                'DB_CONNECTION=mysql',
                '```',
                '',
                '---',
                '',
                '- [ ] Turn on HTTPS only',
            ]),
        ]);

        // ---- To-dos ------------------------------------------------------
        Todo::create(['user_id' => $user->id, 'title' => 'Finish report introduction', 'priority' => 'high', 'due_at' => now()->addDays(2)->setTime(17, 0)]);
        Todo::create(['user_id' => $user->id, 'title' => 'Take deployment screenshots', 'priority' => 'medium', 'due_at' => now()->addDays(4)->setTime(12, 0)]);
        Todo::create(['user_id' => $user->id, 'title' => 'Buy printer ink', 'priority' => 'low']);
        Todo::create(['user_id' => $user->id, 'title' => 'Submit module registration', 'priority' => 'medium', 'is_done' => true, 'completed_at' => now()->subDay()]);

        // ---- Events ------------------------------------------------------
        $monday = now()->startOfWeek()->setTime(10, 0);

        // Weekly lecture (recurring) ...
        Event::create([
            'user_id' => $user->id,
            'title' => 'Cloud Computing lecture',
            'starts_at' => $monday->copy(),
            'ends_at' => $monday->copy()->addHours(2),
            'recurrence' => 'weekly',
            'recurrence_interval' => 1,
            'recurrence_until' => $monday->copy()->addWeeks(11)->toDateString(),
        ]);

        // ... and a meeting that overlaps it on the first Monday -> shows up as a conflict.
        Event::create([
            'user_id' => $user->id,
            'title' => 'Group project meeting',
            'starts_at' => $monday->copy()->addHour(),
            'ends_at' => $monday->copy()->addHours(2)->addMinutes(30),
        ]);

        // Daily stand-up for two weeks.
        Event::create([
            'user_id' => $user->id,
            'title' => 'Daily stand-up',
            'starts_at' => now()->setTime(9, 0),
            'ends_at' => now()->setTime(9, 15),
            'recurrence' => 'daily',
            'recurrence_interval' => 1,
            'recurrence_until' => now()->addDays(13)->toDateString(),
        ]);
    }

    /**
     * @param  list<string>  $names
     */
    private function tag(User $user, Note $note, array $names): void
    {
        $ids = collect($names)
            ->map(fn (string $name) => Tag::firstOrCreate(['user_id' => $user->id, 'name' => $name])->id)
            ->all();

        $note->tags()->sync($ids);
    }
}
