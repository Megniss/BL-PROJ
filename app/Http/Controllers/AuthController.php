<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\LoginLocked;
use App\Support\AdminAlerts;
use App\Support\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;
    private const LOCKOUT_SECONDS = 900; // 15 min

    public function register(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'confirmed', Rules\Password::min(8)->mixedCase()->numbers()->symbols()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json(['user' => $user, 'token' => $token], 201);
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'login:' . Str::lower($request->email) . '|' . $request->ip();

        // pārbauda vai šis IP/epasts nav throttled
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            $minutes = (int) ceil($seconds / 60);
            return response()->json([
                'throttled' => true,
                'seconds' => $seconds,
                'minutes' => $minutes,
            ], 429);
        }

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            RateLimiter::hit($key, self::LOCKOUT_SECONDS);

            // ja tieši šis mēģinājums izsmelj atļautos - sūta e-pastu
            if ($user && RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
                $user->notify(new LoginLocked(self::LOCKOUT_SECONDS / 60));
                AdminAlerts::loginLocked($user);
            }

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        // bloķētie nevar ielogoties
        if ($user->is_blocked) {
            return response()->json(['blocked' => true], 403);
        }

        RateLimiter::clear($key);

        // 2FA - kods uz e-pastu, ja šī ierīce nav atcerēta
        if ($user->two_factor_enabled && !TwoFactor::isTrusted($user, $request->input('device_token'))) {
            try {
                $challenge = TwoFactor::start($user, 'login');
            } catch (\Throwable $e) {
                report($e);
                return response()->json(['message' => 'Could not send the verification code.'], 503);
            }

            return response()->json(['two_factor' => true, 'challenge' => $challenge]);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json(['user' => $user, 'token' => $token]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request)
    {
        return response()->json($request->user());
    }
}
