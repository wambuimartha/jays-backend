<?php

namespace App\Http\Controllers;

use App\Contracts\WhatsAppNotifier;
use App\Models\NotificationLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AdminWhatsAppController extends Controller
{
    public const DEFAULT_TEMPLATE = 'Dear {name}, you have an update from JAYS Homestays. Please check your email (and spam folder) or sign in to the host portal. Thank you.';

    /**
     * GET /api/admin/settings/whatsapp-template
     */
    public function getTemplate(): JsonResponse
    {
        return response()->json([
            'template' => setting('whatsapp_nudge_template', self::DEFAULT_TEMPLATE),
        ]);
    }

    /**
     * PUT /api/admin/settings/whatsapp-template
     */
    public function updateTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'template' => [
                'required',
                'string',
                'max:300',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $text = (string) $value;
                    if (preg_match('/(https?:\/\/|www\.|[a-z0-9-]+\.(com|co\.ke|org|net|io|ke)\b)/i', $text)) {
                        $fail('The WhatsApp template must not contain URLs.');
                    }
                    if (preg_match('/\d{4,}/', $text)) {
                        $fail('The WhatsApp template must not contain sequences of 4 or more digits.');
                    }
                    if (preg_match('/\b(code|otp)\b/i', $text)) {
                        $fail('The WhatsApp template must not contain the words "code" or "OTP".');
                    }
                },
            ],
        ]);

        $template = trim($data['template']);

        Setting::updateOrCreate(
            ['key' => 'whatsapp_nudge_template'],
            ['value' => $template]
        );

        audit('admin.whatsapp_template.updated', 'Setting');

        return response()->json([
            'template' => $template,
            'message' => 'WhatsApp message template saved.',
        ]);
    }

    /**
     * POST /api/admin/hosts/{host}/whatsapp-nudge
     */
    public function nudgeHost(Request $request, User $host, WhatsAppNotifier $notifier): JsonResponse
    {
        if (!$host->whatsapp_opt_in) {
            return response()->json([
                'message' => 'This host has not given consent for WhatsApp messages.',
            ], 422);
        }

        if (!$host->phone) {
            return response()->json([
                'message' => 'This host does not have a phone number on file.',
            ], 422);
        }

        $firstName = explode(' ', trim((string) ($host->name ?: 'Host')))[0] ?: 'Host';
        $template = (string) setting('whatsapp_nudge_template', self::DEFAULT_TEMPLATE);
        $loginUrl = rtrim((string) config('jays.frontend_url'), '/') . '/login';
        $message = str_replace('{name}', $firstName, $template) . "\n\nSign in: {$loginUrl}";

        try {
            $result = $notifier->buildNudge($host, $request->user(), $message);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        NotificationLog::create([
            'user_id' => $host->id,
            'email' => $host->email ?? '',
            'channel' => 'whatsapp_manual',
            'template' => 'whatsapp_nudge',
            'template_code' => 'whatsapp_nudge',
            'status' => 'opened',
            'actor_id' => $request->user()->id,
            'sent_at' => now(),
        ]);

        audit('admin.whatsapp.nudge_opened', $host, [
            'channel' => 'whatsapp_manual',
            'template' => 'whatsapp_nudge',
        ]);

        return response()->json([
            'url' => $result['url'],
            'message' => $result['message'],
        ]);
    }
}
