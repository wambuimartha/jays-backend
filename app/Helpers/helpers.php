<?php

use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

if (!function_exists('setting')) {
    function setting(string $key, $default = null)
    {
        $setting = Setting::where('key', $key)->first();
        if ($setting && $setting->value !== null) {
            return $setting->value;
        }

        return config("jays.defaults.{$key}", $default);
    }
}

if (!function_exists('audit')) {
    function audit(string $action, $target = null, array $details = []): AuditLog
    {
        $userId = Auth::id();
        $targetType = null;
        $targetId = null;

        if (is_object($target)) {
            $targetType = get_class($target);
            $targetId = $target->getKey();
        } elseif (is_string($target)) {
            $targetType = $target;
        }

        return AuditLog::create([
            'user_id' => $userId,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'details' => empty($details) ? null : $details,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ]);
    }
}
