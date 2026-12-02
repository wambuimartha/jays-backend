<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppNotifier;
use App\Models\User;
use InvalidArgumentException;

class ManualWhatsAppNotifier implements WhatsAppNotifier
{
    public function buildNudge(User $host, User $actor, string $message): array
    {
        $normalized = PhoneNormalizer::normalizeKenya($host->phone);

        if (!$normalized) {
            throw new InvalidArgumentException('Invalid phone number');
        }

        return [
            'url' => "https://wa.me/{$normalized}?text=" . rawurlencode($message),
            'message' => $message,
        ];
    }
}
