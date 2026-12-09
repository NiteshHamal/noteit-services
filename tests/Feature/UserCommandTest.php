<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_account(): void
    {
        $this->artisan('noteit:user', ['email' => 'sam@example.com', '--name' => 'Sam'])
            ->expectsQuestion('Password (at least 8 characters)', 'correct-horse')
            ->expectsOutput('Created sam@example.com.')
            ->assertSuccessful();

        $user = User::where('email', 'sam@example.com')->firstOrFail();
        $this->assertSame('Sam', $user->name);
        $this->assertTrue(Hash::check('correct-horse', $user->password));
    }

    public function test_it_resets_an_existing_password(): void
    {
        User::factory()->create(['email' => 'sam@example.com']);

        $this->artisan('noteit:user', ['email' => 'sam@example.com'])
            ->expectsQuestion('Password (at least 8 characters)', 'new-password-1')
            ->expectsOutput('Updated sam@example.com (password reset).')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('new-password-1', User::where('email', 'sam@example.com')->value('password')));
        $this->assertSame(1, User::count());
    }

    public function test_it_rejects_short_passwords_and_bad_emails(): void
    {
        $this->artisan('noteit:user', ['email' => 'not-an-email'])->assertFailed();

        $this->artisan('noteit:user', ['email' => 'sam@example.com'])
            ->expectsQuestion('Password (at least 8 characters)', 'short')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }
}
