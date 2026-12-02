<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppNotifier;
use App\Models\User;
use RuntimeException;

class CloudWhatsAppNotifier implements WhatsAppNotifier
{
    public function buildNudge(User $host, User $actor, string $message): array
    {
        throw new RuntimeException('WhatsApp Cloud API driver is disabled. Use WHATSAPP_DRIVER=manual.');
    }
}
