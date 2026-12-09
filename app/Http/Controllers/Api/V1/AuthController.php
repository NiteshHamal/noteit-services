<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    /**
     * POST /api/v1/auth/register -> 201.
     * From the React app (a "stateful" origin with a session) it signs in with the session cookie and returns {user};
     * from any other client it returns {user, token}.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->accounts->register($request->validated());

        return $this->signedIn($request, $user, 201);
    }

    /** POST /api/v1/auth/login -> 200 {user} (session) or {user, token} | 401 */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->accounts->verify($request->validated('email'), $request->validated('password'));

        if (! $user) {
            return response()->json(['message' => 'The provided credentials are incorrect.'], 401);
        }

        return $this->signedIn($request, $user, 200, $request->boolean('remember'));
    }

    /** GET /api/v1/auth/me */
    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    /** POST /api/v1/auth/logout -> 204. Ends the session, or revokes the bearer token that made the call. */
    public function logout(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    private function signedIn(Request $request, User $user, int $status, bool $remember = false): JsonResponse
    {
        if ($request->hasSession()) {
            Auth::guard('web')->login($user, $remember);
            $request->session()->regenerate();

            return response()->json(['user' => $this->userPayload($user)], $status);
        }

        return response()->json([
            'user' => $this->userPayload($user),
            'token' => $this->accounts->issueToken($user),
        ], $status);
    }

    /** @return array{id: int, name: string, email: string} */
    private function userPayload(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email];
    }
}
