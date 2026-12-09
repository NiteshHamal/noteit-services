<?php

namespace App\Console\Commands;

use App\Services\AccountService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * php artisan noteit:user someone@example.com --name="Someone"
 * Creates an account, or resets the password of an existing one. Prompts for the password.
 */
class UserCommand extends Command
{
    protected $signature = 'noteit:user {email : Email address} {--name= : Display name (defaults to the part before @)}';

    protected $description = 'Create a NoteIt account or reset its password';

    public function handle(AccountService $accounts): int
    {
        $email = (string) $this->argument('email');
        $name = (string) ($this->option('name') ?: strstr($email, '@', true) ?: $email);

        if (Validator::make(['email' => $email], ['email' => ['required', 'email']])->fails()) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (at least 8 characters)');

        if (mb_strlen($password) < 8) {
            $this->error('The password must be at least 8 characters.');

            return self::FAILURE;
        }

        $result = $accounts->createOrReset($email, $name, $password);

        $this->info($result['created'] ? "Created {$email}." : "Updated {$email} (password reset).");

        return self::SUCCESS;
    }
}
