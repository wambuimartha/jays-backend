<?php

namespace Tests\Feature;

use App\Mail\OtpNotificationMail;
use App\Mail\PasswordChangedMail;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('pw-ip:127.0.0.1');
        RateLimiter::clear('otp-ip:127.0.0.1');
        foreach (['test@example.com', 'known@example.com', 'unknown@example.com', 'loginuser@example.com', 'locked@example.com', 'hostpass@example.com', 'throttle@example.com', 'guard@example.com'] as $email) {
            $h = hash('sha256', $email);
            RateLimiter::clear("pw-email:{$h}");
            RateLimiter::clear("otp-email:{$h}");
            Cache::forget("otp:login:{$h}");
            Cache::forget("otp:reauth:{$h}");
            Cache::forget("otp:join:{$h}");
            Cache::forget("otp_cooldown:login:{$h}");
            Cache::forget("otp_cooldown:reauth:{$h}");
            Cache::forget("otp_cooldown:join:{$h}");
        }
    }

    public function test_otp_request_gives_identical_response_for_known_and_unknown_email()
    {
        Mail::fake();

        $knownUser = User::factory()->create([
            'email' => 'known@example.com',
            'status' => 'active',
        ]);

        $resKnown = $this->postJson('/api/auth/otp/request', ['email' => 'known@example.com']);
        $resKnown->assertStatus(200)
                 ->assertJsonStructure(['message', 'expires_in', 'cooldown_seconds']);

        Mail::assertSent(OtpNotificationMail::class);

        // Unknown email
        Mail::fake();
        $resUnknown = $this->postJson('/api/auth/otp/request', ['email' => 'unknown@example.com']);
        $resUnknown->assertStatus(200)
                   ->assertJsonStructure(['message', 'expires_in', 'cooldown_seconds']);

        Mail::assertNothingSent();
    }

    public function test_otp_verification_and_login_success()
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'loginuser@example.com',
            'status' => 'active',
        ]);

        $otpService = app(OtpService::class);
        $otpService->generateAndSend('loginuser@example.com', 'login', '127.0.0.1', false);

        // Get code from cache to test
        $key = 'otp:login:' . hash('sha256', 'loginuser@example.com');
        $this->assertTrue(Cache::has($key));

        // Attempt with wrong code
        $wrongRes = $this->postJson('/api/auth/otp/verify', [
            'email' => 'loginuser@example.com',
            'code' => '000000',
        ]);
        $wrongRes->assertStatus(422);

        // Set a known code in cache
        $appKey = config('app.key');
        $code = '123456';
        $hash = hash_hmac('sha256', $code, $appKey);
        $payload = Cache::get($key);
        $payload['hash'] = $hash;
        Cache::put($key, $payload, 600);

        // Verify with right code
        $res = $this->postJson('/api/auth/otp/verify', [
            'email' => 'loginuser@example.com',
            'code' => '123456',
        ]);

        $res->assertStatus(200)
            ->assertJsonStructure(['token', 'user' => ['id', 'email', 'has_password']]);
    }

    public function test_five_wrong_otp_attempts_locks_and_deletes_key()
    {
        $email = 'locked@example.com';
        $otpService = app(OtpService::class);
        $otpService->generateAndSend($email, 'login', '127.0.0.1', false);

        $key = 'otp:login:' . hash('sha256', $email);
        $this->assertTrue(Cache::has($key));

        for ($i = 1; $i <= 5; $i++) {
            $otpService->verify($email, '999999', 'login');
        }

        // On 6th attempt or after max, key is deleted
        $this->assertFalse($otpService->verify($email, '999999', 'login'));
        $this->assertFalse(Cache::has($key));
    }

    public function test_password_sign_in_flow_and_failures()
    {
        $user = User::factory()->create([
            'email' => 'hostpass@example.com',
            'password' => Hash::make('SecretPass123'),
            'status' => 'active',
        ]);

        // Correct password
        $res = $this->postJson('/api/auth/password/login', [
            'email' => 'hostpass@example.com',
            'password' => 'SecretPass123',
        ]);
        $res->assertStatus(200)->assertJsonStructure(['token', 'user']);

        // Wrong password returns 422 with identical message
        $wrong = $this->postJson('/api/auth/password/login', [
            'email' => 'hostpass@example.com',
            'password' => 'WrongPass999',
        ]);
        $wrong->assertStatus(422)->assertJson(['message' => 'Email or password is incorrect.']);

        // Unknown email returns same 422
        $unknown = $this->postJson('/api/auth/password/login', [
            'email' => 'nonexistent@example.com',
            'password' => 'SecretPass123',
        ]);
        $unknown->assertStatus(422)->assertJson(['message' => 'Email or password is incorrect.']);

        // Suspended user returns same 422
        $user->update(['status' => 'suspended']);
        $suspended = $this->postJson('/api/auth/password/login', [
            'email' => 'hostpass@example.com',
            'password' => 'SecretPass123',
        ]);
        $suspended->assertStatus(422)->assertJson(['message' => 'Email or password is incorrect.']);
    }

    public function test_password_rate_limiter_throttles_after_five_failures()
    {
        $email = 'throttle@example.com';
        User::factory()->create([
            'email' => $email,
            'password' => Hash::make('ValidPass123'),
            'status' => 'active',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $res = $this->postJson('/api/auth/password/login', [
                'email' => $email,
                'password' => 'WrongPass' . $i,
            ]);
            $res->assertStatus(422);
        }

        // 6th attempt should be throttled (429)
        $throttled = $this->postJson('/api/auth/password/login', [
            'email' => $email,
            'password' => 'WrongPass6',
        ]);
        $throttled->assertStatus(429);
    }

    public function test_set_change_and_remove_password_with_security_guardrails()
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'guard@example.com',
            'password' => null,
            'password_set_at' => null,
            'status' => 'active',
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        // 1. Setting password without OTP fails
        $res = $this->withHeader('Authorization', "Bearer {$token}")
                    ->putJson('/api/me/password', [
                        'password' => 'NewSecret123',
                        'password_confirmation' => 'NewSecret123',
                    ]);
        $res->assertStatus(422);

        // 2. Set OTP in cache
        $appKey = config('app.key');
        $key = 'otp:reauth:' . hash('sha256', 'guard@example.com');
        Cache::put($key, [
            'hash' => hash_hmac('sha256', '654321', $appKey),
            'attempts' => 0,
            'expires_at' => time() + 600,
        ], 600);

        // Setting password with OTP succeeds
        $setRes = $this->withHeader('Authorization', "Bearer {$token}")
                       ->putJson('/api/me/password', [
                           'password' => 'NewSecret123',
                           'password_confirmation' => 'NewSecret123',
                           'otp' => '654321',
                       ]);
        $setRes->assertStatus(200);

        $user->refresh();
        $this->assertTrue($user->has_password);
        $this->assertTrue(Hash::check('NewSecret123', $user->password));
        Mail::assertQueued(PasswordChangedMail::class);

        // 3. Changing password requires current password
        $changeRes = $this->withHeader('Authorization', "Bearer {$token}")
                          ->putJson('/api/me/password', [
                              'current_password' => 'NewSecret123',
                              'password' => 'SecondSecret456',
                              'password_confirmation' => 'SecondSecret456',
                          ]);
        $changeRes->assertStatus(200);

        // 4. Weak / short password rejected (< 10 chars or no numbers)
        $weakRes = $this->withHeader('Authorization', "Bearer {$token}")
                        ->putJson('/api/me/password', [
                            'current_password' => 'SecondSecret456',
                            'password' => 'short1',
                            'password_confirmation' => 'short1',
                        ]);
        $weakRes->assertStatus(422);

        // 5. Remove password requires current password or OTP
        $removeRes = $this->withHeader('Authorization', "Bearer {$token}")
                          ->deleteJson('/api/me/password', [
                              'current_password' => 'SecondSecret456',
                          ]);
        $removeRes->assertStatus(200);

        $user->refresh();
        $this->assertFalse($user->has_password);
        $this->assertNull($user->password);
    }
}
