<?php

namespace App\Services;

use App\Mail\OtpNotificationMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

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
        $cooldownUntil = Cache::get($this->cooldownKey($purpose, $email));
        if ($cooldownUntil && $cooldownUntil > time()) {
            return ['allowed' => false, 'reason' => 'cooldown', 'retry_after' => (int) ($cooldownUntil - time())];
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

        // Store hash and zero attempts in cache
        Cache::put($otpKey, [
            'hash' => $codeHash,
            'attempts' => 0,
            'expires_at' => time() + $this->ttl,
        ], $this->ttl);

        // Set cooldown key
        Cache::put($cooldownKey, time() + $this->resendSeconds, $this->resendSeconds);

        if ($shouldMail) {
            try {
                Mail::to(strtolower(trim($email)))->send(new OtpNotificationMail(
                    code: $code,
                    purpose: $purpose,
                    ttlMinutes: (int) ceil($this->ttl / 60)
                ));
            } catch (\Throwable $e) {
                Cache::forget($otpKey);
                Cache::forget($cooldownKey);
                \Illuminate\Support\Facades\Log::error('OTP email delivery failed', [
                    'email_hash' => $emailHash,
                    'purpose' => $purpose,
                    'error' => $e->getMessage(),
                ]);

                return [
                    'allowed' => false,
                    'reason' => 'mail_failed',
                    'retry_after' => 5,
                ];
            }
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
        $payload = Cache::get($otpKey);

        if (!is_array($payload)) {
            return false;
        }

        $expiresAt = (int) ($payload['expires_at'] ?? 0);
        if ($expiresAt <= time()) {
            Cache::forget($otpKey);
            return false;
        }

        // Increment attempts first
        $attempts = ((int) ($payload['attempts'] ?? 0)) + 1;
        if ($attempts > $this->maxAttempts) {
            Cache::forget($otpKey);
            return false;
        }

        $payload['attempts'] = $attempts;
        Cache::put($otpKey, $payload, max(1, $expiresAt - time()));

        $storedHash = $payload['hash'] ?? null;
        if (!$storedHash) {
            return false;
        }

        $appKey = config('app.key') ?: 'base64:jayshomestayssecretkeyforotpauth123=';
        $providedHash = hash_hmac('sha256', trim($code), $appKey);

        if (hash_equals($storedHash, $providedHash)) {
            Cache::forget($otpKey);
            Cache::forget($this->cooldownKey($purpose, $email));
            return true;
        }

        return false;
    }
}
