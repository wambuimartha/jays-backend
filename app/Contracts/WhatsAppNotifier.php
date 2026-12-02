<?php

namespace App\Contracts;

use App\Models\User;

interface WhatsAppNotifier
{
    /**
     * Build or dispatch a WhatsApp nudge for a host.
     *
     * @return array{url: string|null, message: string}
     */
    public function buildNudge(User $host, User $actor, string $message): array;
}
