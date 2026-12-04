<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\HostApplication;
use App\Models\Invitation;
use App\Models\Property;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JoinController extends Controller
{
    public function __construct(protected OtpService $otpService) {}

    protected function maskEmail(string $email): string
    {
        $parts = explode('@', $email);
        $name = $parts[0];
        $domain = $parts[1] ?? '';

        $len = strlen($name);
        if ($len <= 2) {
            $masked = $name[0] . '***';
        } else {
            $masked = $name[0] . str_repeat('*', min(4, $len - 2)) . $name[$len - 1];
        }

        return $masked . '@' . $domain;
    }

    public function showInvitation(Request $request): JsonResponse
    {
        $token = $request->query('token');
        if (!$token) {
            return response()->json([
                'valid' => false,
                'message' => 'No invitation token provided.',
            ], 404);
        }

        $tokenHash = hash('sha256', $token);
        $invitation = Invitation::where('token_hash', $tokenHash)->first();

        if (!$invitation || !$invitation->isValid()) {
            return response()->json([
                'valid' => false,
                'message' => 'This invitation link is invalid or has expired. Please contact JAYS coordination team.',
            ], 422);
        }

        return response()->json([
            'valid' => true,
            'name' => $invitation->name,
            'email' => $invitation->email,
            'masked_email' => $this->maskEmail($invitation->email),
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ]);
    }

    public function requestOtp(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
        ]);

        $tokenHash = hash('sha256', $request->token);
        $invitation = Invitation::where('token_hash', $tokenHash)->first();

        if (!$invitation || !$invitation->isValid()) {
            return response()->json([
                'message' => 'This invitation link is invalid or has expired.',
            ], 422);
        }

        $result = $this->otpService->generateAndSend(
            email: $invitation->email,
            purpose: 'join',
            ip: $request->ip(),
            shouldMail: true
        );

        if (!$result['allowed']) {
            if ($result['reason'] === 'mail_failed') {
                return response()->json([
                    'message' => 'We could not send your verification email right now. Please try again in a moment.',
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
            'message' => 'A verification code has been sent to your invited email address.',
            'expires_in' => $result['expires_in'],
            'cooldown_seconds' => $result['cooldown_seconds'],
        ]);
    }

    public function verifyAndJoin(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'code' => ['required', 'string', 'size:6'],
        ]);

        $tokenHash = hash('sha256', $request->token);
        $invitation = Invitation::where('token_hash', $tokenHash)->first();

        if (!$invitation || !$invitation->isValid()) {
            return response()->json([
                'message' => 'This invitation link is invalid or has expired.',
            ], 422);
        }

        $verified = $this->otpService->verify($invitation->email, $request->code, 'join');
        if (!$verified) {
            return response()->json([
                'message' => 'Invalid or expired verification code.',
            ], 422);
        }

        // Accept invitation
        $invitation->update([
            'status' => 'accepted',
            'accepted_at' => now(),
        ]);

        // Find or create host user
        $user = User::where('email', $invitation->email)->first();
        if ($user) {
            $user->update([
                'role' => 'host',
                'status' => 'active',
                'last_login_at' => now(),
            ]);
        } else {
            $user = User::create([
                'name' => $invitation->name,
                'email' => $invitation->email,
                'phone' => $invitation->phone,
                'role' => 'host',
                'status' => 'active',
                'access_level' => 'applicant',
                'last_login_at' => now(),
            ]);
        }

        // Ensure host application exists
        HostApplication::firstOrCreate(
            ['user_id' => $user->id],
            ['status' => 'draft']
        );

        // Ensure property placeholder exists
        Property::firstOrCreate(
            ['user_id' => $user->id],
            [
                'name' => Property::ensureHomestaySuffix(null, $invitation->name),
                'status' => 'pending',
                'category' => 'home_stay',
                'property_type' => 'Private room',
                'guest_access' => 'Private room',
            ]
        );

        $token = $user->createToken('auth-token')->plainTextToken;

        audit('invitation_accepted', $user, ['invitation_id' => $invitation->id]);

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ]);
    }
}
