<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StaffEndToEndAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_signs_in_with_otp_sets_password_and_signs_in_with_password()
    {
        Mail::fake();

        // 1. Create staff user with make-staff
        $this->artisan('jays:make-staff admin@jayshomestays.com "JAYS Admin"')
             ->assertExitCode(0);

        $staff = User::where('email', 'admin@jayshomestays.com')->first();
        $this->assertNotNull($staff);
        $this->assertEquals('staff', $staff->role);
        $this->assertFalse($staff->has_password);

        // 2. Request OTP for sign in
        $otpReq = $this->postJson('/api/auth/otp/request', [
            'email' => 'admin@jayshomestays.com',
        ]);
        $otpReq->assertStatus(200);

        // Overwrite with known code in cache
        $appKey = config('app.key');
        $loginKey = 'otp:login:' . hash('sha256', 'admin@jayshomestays.com');
        $loginPayload = Cache::get($loginKey);
        $loginPayload['hash'] = hash_hmac('sha256', '123456', $appKey);
        Cache::put($loginKey, $loginPayload, 600);

        // 3. Verify OTP sign in
        $loginRes = $this->postJson('/api/auth/otp/verify', [
            'email' => 'admin@jayshomestays.com',
            'code' => '123456',
        ]);
        $loginRes->assertStatus(200);
        $token = $loginRes->json('token');
        $this->assertNotEmpty($token);
        $this->assertEquals('staff', $loginRes->json('user.role'));
        $this->assertFalse($loginRes->json('user.has_password'));

        // 4. Request reauth OTP to set initial password in Security
        $reauthReq = $this->withHeader('Authorization', "Bearer {$token}")
                          ->postJson('/api/me/password/otp');
        $reauthReq->assertStatus(200);

        $reauthKey = 'otp:reauth:' . hash('sha256', 'admin@jayshomestays.com');
        $reauthPayload = Cache::get($reauthKey);
        $reauthPayload['hash'] = hash_hmac('sha256', '654321', $appKey);
        Cache::put($reauthKey, $reauthPayload, 600);

        // 5. Set initial password with reauth OTP
        $setPassRes = $this->withHeader('Authorization', "Bearer {$token}")
                           ->putJson('/api/me/password', [
                               'password' => 'StaffPass1234',
                               'password_confirmation' => 'StaffPass1234',
                               'otp' => '654321',
                           ]);
        $setPassRes->assertStatus(200);
        $this->assertTrue($setPassRes->json('user.has_password'));

        // 6. Sign in with the new password
        $passLoginRes = $this->postJson('/api/auth/password/login', [
            'email' => 'admin@jayshomestays.com',
            'password' => 'StaffPass1234',
        ]);
        $passLoginRes->assertStatus(200);
        $newToken = $passLoginRes->json('token');
        $this->assertNotEmpty($newToken);
        $this->assertEquals('staff', $passLoginRes->json('user.role'));
        $this->assertTrue($passLoginRes->json('user.has_password'));
    }
}
