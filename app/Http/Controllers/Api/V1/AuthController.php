<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\PostVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function __construct(private PostVisibility $visibility) {}

    /**
     * A valid bcrypt hash used to equalize response time when the account does not exist.
     */
    private const DUMMY_HASH = '$2y$12$LuBD/7ZzVPoAPZQrsjuB/eyIFiCKuJziQlVihjBcWz0qa9pE0mNku';

    /**
     * Register a new user.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create($request->safe()->only([
            'full_name',
            'username',
            'email',
            'password',
        ]));
        $user->loadCount(['followers', 'following', 'posts' => fn ($query) => $this->visibility->apply($query, $user)]);
        $user->setAttribute('viewer_is_following', false);

        return response()->json([
            'message' => 'Registrasi berhasil.',
            'data' => [
                'user' => new UserResource($user),
            ],
            'meta' => (object) [],
        ], 201);
    }

    /**
     * Authenticate a user and issue an API token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $login = $request->string('login')->toString();
        $password = $request->string('password')->toString();

        $user = User::query()
            ->whereIn('account_type', ['student', 'developer', 'official'])
            ->where(fn ($query) => $query->where('email', $login)->orWhere('username', $login))
            ->first();

        $passwordMatches = Hash::check($password, $user?->password ?? self::DUMMY_HASH);

        if ($user === null || ! $passwordMatches) {
            abort(401, 'Email/username atau password salah.');
        }

        $deviceName = $request->string('device_name')->trim()->toString();

        $user->loadCount(['followers', 'following', 'posts' => fn ($query) => $this->visibility->apply($query, $user)]);
        $user->setAttribute('viewer_is_following', false);
        $expiresAt = now()->addMinutes(max(1, (int) config('sanctum.expiration')));
        $token = $user->createToken($deviceName !== '' ? $deviceName : 'app', ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'data' => [
                'user' => new UserResource($user),
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->utc()->toISOString(),
            ],
            'meta' => (object) [],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->loadCount(['followers', 'following', 'posts' => fn ($query) => $this->visibility->apply($query, $user)]);
        $user->setAttribute('viewer_is_following', false);

        return response()->json(['data' => ['user' => new UserResource($user)], 'meta' => (object) []]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['data' => ['logged_out' => true], 'meta' => (object) []]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $input = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $url = config('services.password_reset.url');
        $scheme = is_string($url) ? parse_url($url, PHP_URL_SCHEME) : null;
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array($scheme, ['https', 'http'], true)
            || parse_url($url, PHP_URL_FRAGMENT) !== null
            || parse_url($url, PHP_URL_USER) !== null
            || parse_url($url, PHP_URL_PASS) !== null
            || (app()->environment('production') && $scheme !== 'https')) {
            abort(503);
        }

        if (Str::lower(trim($input['email'])) !== 'temanut-ai@system.invalid') {
            try {
                Password::sendResetLink(['email' => Str::lower(trim($input['email']))]);
            } catch (\Throwable $exception) {
                Log::error('Password reset email delivery failed.');
            }
        }

        return response()->json(['data' => ['message' => 'Jika akun tersedia, petunjuk reset akan dikirim.'], 'meta' => (object) []]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $input = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:72', 'confirmed', PasswordRule::defaults()],
        ]);
        $input['email'] = Str::lower(trim($input['email']));

        if ($input['email'] !== 'temanut-ai@system.invalid') {
            Password::reset($input, function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $user->tokens()->delete();
            });
        }

        return response()->json(['data' => ['message' => 'Permintaan reset telah diproses.'], 'meta' => (object) []]);
    }
}
