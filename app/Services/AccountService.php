<?php

namespace App\Services;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * User accounts: registration, credential checks and API tokens.
 */
class AccountService
{
    public function __construct(private readonly UserRepositoryInterface $users) {}

    /** @param  array{name: string, email: string, password: string}  $data */
    public function register(array $data): User
    {
        /** @var User */
        return $this->users->create($data); // the model casts "password" => "hashed"
    }

    /** The user for these credentials, or null when they are wrong. */
    public function verify(string $email, #[\SensitiveParameter] string $password): ?User
    {
        $user = $this->users->findByEmail($email);

        return $user && Hash::check($password, $user->password) ? $user : null;
    }

    public function issueToken(User $user, string $name = 'api'): string
    {
        return $user->createToken($name)->plainTextToken;
    }

    /**
     * Create an account, or reset the password (and name) of an existing one. Used by `noteit:user`.
     *
     * @return array{user: User, created: bool}
     */
    public function createOrReset(string $email, string $name, #[\SensitiveParameter] string $password): array
    {
        $user = $this->users->findByEmail($email);

        if ($user) {
            $this->users->update($user, ['name' => $name, 'password' => $password]);

            return ['user' => $user, 'created' => false];
        }

        return ['user' => $this->register(['name' => $name, 'email' => $email, 'password' => $password]), 'created' => true];
    }
}
