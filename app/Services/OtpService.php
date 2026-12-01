<?php

namespace App\Services;

use App\Mail\OtpNotificationMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;

class OtpService
{
    protected int $ttl;
    protected int $maxAttempts;
    protected int $resendSeconds;

    public function __construct()
    {
        $this->ttl = (int) config('jays.otp.ttl_seconds', 600);
        $this->maxAttempts = (int) config('jays.otp.max_attempts', 5);
        $this->resendSeconds = (int) config('jays.otp.resend_seconds', 60);
    }

    protected function emailHash(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    protected function otpKey(string $purpose, string $email): string
    {
        return "otp:{$purpose}:" . $this->emailHash($email);
    }

    protected function cooldownKey(string $purpose, string $email): string
    {
        return "otp_cooldown:{$purpose}:" . $this->emailHash($email);
    }

    public function canSend(string $email, string $purpose, ?string $ip = null): array
    {
        $emailHash = $this->emailHash($email);

        // Rate limiter (5 per hour per email and per IP)
        if (RateLimiter::tooManyAttempts("otp-email:{$emailHash}", 5)) {
            $seconds = RateLimiter::availableIn("otp-email:{$emailHash}");
            return ['allowed' => false, 'reason' => 'rate_limited', 'retry_after' => $seconds];
        }

        if ($ip && RateLimiter::tooManyAttempts("otp-ip:{$ip}", 5)) {
            $seconds = RateLimiter::availableIn("otp-ip:{$ip}");
            return ['allowed' => false, 'reason' => 'rate_limited', 'retry_after' => $seconds];
        }

        // Resend cooldown check (60s)
        $cooldown = Redis::ttl($this->cooldownKey($purpose, $email));
        if ($cooldown > 0) {
            return ['allowed' => false, 'reason' => 'cooldown', 'retry_after' => $cooldown];
        }

        return ['allowed' => true];
    }

    public function generateAndSend(string $email, string $purpose = 'login', ?string $ip = null, bool $shouldMail = true): array
    {
        $canSend = $this->canSend($email, $purpose, $ip);
        if (!$canSend['allowed']) {
            return $canSend;
        }

        $emailHash = $this->emailHash($email);
        RateLimiter::hit("otp-email:{$emailHash}", 3600);
        if ($ip) {
            RateLimiter::hit("otp-ip:{$ip}", 3600);
        }

        $code = sprintf('%06d', random_int(100000, 999999));
        $appKey = config('app.key') ?: 'base64:jayshomestayssecretkeyforotpauth123=';
        $codeHash = hash_hmac('sha256', $code, $appKey);

        $otpKey = $this->otpKey($purpose, $email);
        $cooldownKey = $this->cooldownKey($purpose, $email);

        // Store hash and zero attempts in Redis
        Redis::hset($otpKey, 'hash', $codeHash);
        Redis::hset($otpKey, 'attempts', 0);
        Redis::expire($otpKey, $this->ttl);

        // Set cooldown key
        Redis::setex($cooldownKey, $this->resendSeconds, '1');

        if ($shouldMail) {
            Mail::to(strtolower(trim($email)))->queue(new OtpNotificationMail(
                code: $code,
                purpose: $purpose,
                ttlMinutes: (int) ceil($this->ttl / 60)
            ));
        }

        return [
            'allowed' => true,
            'expires_in' => $this->ttl,
            'cooldown_seconds' => $this->resendSeconds,
        ];
    }

    public function verify(string $email, string $code, string $purpose = 'login'): bool
    {
        $otpKey = $this->otpKey($purpose, $email);

        if (!Redis::exists($otpKey)) {
            return false;
        }

        // Increment attempts first to close parallel guessing race
        $attempts = Redis::hincrby($otpKey, 'attempts', 1);
        if ($attempts > $this->maxAttempts) {
            Redis::del($otpKey);
            return false;
        }

        $storedHash = Redis::hget($otpKey, 'hash');
        if (!$storedHash) {
            return false;
        }

        $appKey = config('app.key') ?: 'base64:jayshomestayssecretkeyforotpauth123=';
        $providedHash = hash_hmac('sha256', trim($code), $appKey);

        if (hash_equals($storedHash, $providedHash)) {
            Redis::del($otpKey);
            Redis::del($this->cooldownKey($purpose, $email));
            return true;
        }

        return false;
    }
}
