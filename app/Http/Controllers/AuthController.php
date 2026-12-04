<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Mail\PasswordChangedMail;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(protected OtpService $otpService) {}

    public function requestOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->first();

        // Check if user is inactive or suspended
        $shouldSend = $user && $user->status === 'active';

        $result = $this->otpService->generateAndSend(
            email: $email,
            purpose: 'login',
            ip: $request->ip(),
            shouldMail: $shouldSend
        );

        if (!$result['allowed']) {
            if ($result['reason'] === 'mail_failed') {
                return response()->json([
                    'message' => 'We could not send your sign-in code email right now. Please try again in a moment.',
                    'retry_after' => $result['retry_after'],
                ], 503);
            }

            $msg = $result['reason'] === 'cooldown'
                ? "Please wait {$result['retry_after']} seconds before requesting another code."
                : "Too many code requests. Please try again in {$result['retry_after']} seconds.";

            return response()->json([
                'message' => $msg,
                'retry_after' => $result['retry_after'],
            ], 429);
        }

        return response()->json([
            'message' => 'If this email is registered, a 6-digit sign-in code has been sent.',
            'expires_in' => $result['expires_in'],
            'cooldown_seconds' => $result['cooldown_seconds'],
        ]);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'string', 'size:6'],
        ]);

        $email = strtolower(trim($request->email));
        $verified = $this->otpService->verify($email, $request->code, 'login');

        if (!$verified) {
            return response()->json([
                'message' => 'Invalid or expired code. Please try again.',
            ], 422);
        }

        $user = User::where('email', $email)->first();

        if (!$user || $user->status !== 'active') {
            return response()->json([
                'message' => 'Unable to sign in. Your account may be suspended or inactive.',
            ], 422);
        }

        $user->update(['last_login_at' => now()]);
        $token = $user->createToken('auth-token')->plainTextToken;

        audit('login_otp', $user);

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ]);
    }

    public function loginWithPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower(trim($request->email));
        $emailHash = hash('sha256', $email);
        $emailKey = "pw-email:{$emailHash}";
        $ipKey = "pw-ip:" . $request->ip();

        $maxEmail = (int) config('jays.password.email_max_failures', 5);
        $maxIp = (int) config('jays.password.ip_max_failures', 20);
        $decayMinutes = (int) config('jays.password.decay_minutes', 15);

        if (RateLimiter::tooManyAttempts($emailKey, $maxEmail) || RateLimiter::tooManyAttempts($ipKey, $maxIp)) {
            $seconds = max(RateLimiter::availableIn($emailKey), RateLimiter::availableIn($ipKey));
            return response()->json([
                'message' => "Too many failed attempts. Please try again in {$seconds} seconds.",
                'retry_after' => $seconds,
            ], 429);
        }

        $user = User::where('email', $email)->first();

        $valid = false;
        if ($user && $user->status === 'active' && $user->password) {
            $valid = Hash::check($request->password, $user->password);
        } else {
            // Constant time dummy hash check
            Hash::check($request->password, '$2y$12$e8UvK0p9L1Q7mK123456789012345678901234567890123456789');
        }

        if (!$valid) {
            RateLimiter::hit($emailKey, $decayMinutes * 60);
            RateLimiter::hit($ipKey, $decayMinutes * 60);

            // Note: 422 returned as required so frontend 401 interceptor doesn't log user out
            return response()->json([
                'message' => 'Email or password is incorrect.',
            ], 422);
        }

        RateLimiter::clear($emailKey);

        $user->update(['last_login_at' => now()]);
        $token = $user->createToken('auth-token')->plainTextToken;

        audit('login_password', $user);

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            $user->currentAccessToken()?->delete();
            audit('logout', $user);
        }

        return response()->json([
            'message' => 'Signed out successfully.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => new UserResource($request->user()),
        ]);
    }

    public function requestPasswordOtp(Request $request): JsonResponse
    {
        $user = $request->user();
        $result = $this->otpService->generateAndSend(
            email: $user->email,
            purpose: 'reauth',
            ip: $request->ip(),
            shouldMail: true
        );

        if (!$result['allowed']) {
            if ($result['reason'] === 'mail_failed') {
                return response()->json([
                    'message' => 'We could not send your verification code email right now. Please try again in a moment.',
                    'retry_after' => $result['retry_after'],
                ], 503);
            }

            return response()->json([
                'message' => $result['reason'] === 'cooldown'
                    ? "Please wait {$result['retry_after']} seconds before requesting another code."
                    : "Too many code requests. Please try again in {$result['retry_after']} seconds.",
                'retry_after' => $result['retry_after'],
            ], 429);
        }

        return response()->json([
            'message' => 'A 6-digit verification code has been sent to your email.',
            'expires_in' => $result['expires_in'],
            'cooldown_seconds' => $result['cooldown_seconds'],
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $minLength = (int) config('jays.password.min_length', 10);
        $maxLength = (int) config('jays.password.max_length', 72);

        $request->validate([
            'password' => ['required', 'confirmed', Password::min($minLength)->letters()->numbers(), "max:{$maxLength}"],
            'current_password' => ['nullable', 'string'],
            'otp' => ['nullable', 'string', 'size:6'],
        ]);

        // Proof of ownership check
        $authorized = false;
        if ($user->has_password && $request->filled('current_password')) {
            $authorized = Hash::check($request->current_password, $user->password);
            if (!$authorized) {
                return response()->json([
                    'message' => 'Current password is incorrect.',
                ], 422);
            }
        } elseif ($request->filled('otp')) {
            $authorized = $this->otpService->verify($user->email, $request->otp, 'reauth');
            if (!$authorized) {
                return response()->json([
                    'message' => 'Invalid or expired verification code.',
                ], 422);
            }
        } else {
            return response()->json([
                'message' => $user->has_password
                    ? 'Please provide your current password or an emailed verification code.'
                    : 'Please provide the verification code sent to your email.',
            ], 422);
        }

        $action = $user->has_password ? 'password_changed' : 'password_set';

        $user->update([
            'password' => $request->password,
            'password_set_at' => now(),
        ]);

        // Revoke all other tokens except current one
        $currentTokenId = $user->currentAccessToken()?->id;
        $user->tokens()->when($currentTokenId, fn($q) => $q->where('id', '!=', $currentTokenId))->delete();

        audit($action, $user);

        Mail::to($user->email)->queue(new PasswordChangedMail($action === 'password_set' ? 'set' : 'changed'));

        return response()->json([
            'message' => 'Your password has been saved. Other sessions were signed out.',
            'user' => new UserResource($user),
        ]);
    }

    public function removePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user->has_password) {
            return response()->json([
                'message' => 'No password is set on this account.',
            ], 422);
        }

        $request->validate([
            'current_password' => ['nullable', 'string'],
            'otp' => ['nullable', 'string', 'size:6'],
        ]);

        $authorized = false;
        if ($request->filled('current_password')) {
            $authorized = Hash::check($request->current_password, $user->password);
            if (!$authorized) {
                return response()->json([
                    'message' => 'Current password is incorrect.',
                ], 422);
            }
        } elseif ($request->filled('otp')) {
            $authorized = $this->otpService->verify($user->email, $request->otp, 'reauth');
            if (!$authorized) {
                return response()->json([
                    'message' => 'Invalid or expired verification code.',
                ], 422);
            }
        } else {
            return response()->json([
                'message' => 'Please provide your current password or an emailed verification code to remove your password.',
            ], 422);
        }

        $user->update([
            'password' => null,
            'password_set_at' => null,
        ]);

        $currentTokenId = $user->currentAccessToken()?->id;
        $user->tokens()->when($currentTokenId, fn($q) => $q->where('id', '!=', $currentTokenId))->delete();

        audit('password_removed', $user);

        Mail::to($user->email)->queue(new PasswordChangedMail('removed'));

        return response()->json([
            'message' => 'Password removed. Your account now signs in with emailed codes only.',
            'user' => new UserResource($user),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
        ]);

        $user->update($validated);

        audit('profile_updated', $user, [
            'fields' => array_keys($validated),
        ]);

        return response()->json([
            'message' => 'Profile updated.',
            'user' => new UserResource($user->fresh()),
        ]);
    }
}
