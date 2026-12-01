<?php

namespace App\Console\Commands;

use App\Models\ComplianceDocument;
use App\Models\NotificationLog;
use Illuminate\Console\Command;

class DocumentExpiryCommand extends Command
{
    protected $signature = 'jays:document-expiry';
    protected $description = 'Find compliance documents expiring within 30 days and log reminders';

    public function handle(): int
    {
        $expiringDocs = ComplianceDocument::with('user:id,email,name')
            ->where('status', 'verified')
            ->whereBetween('expires_at', [now(), now()->addDays(30)])
            ->get();

        foreach ($expiringDocs as $doc) {
            if (!$doc->user) {
                continue;
            }
            NotificationLog::create([
                'user_id' => $doc->user->id,
                'email' => $doc->user->email,
                'template_code' => 'document_expiring',
                'status' => 'queued',
                'payload' => ['document_id' => $doc->id, 'expires_at' => $doc->expires_at?->toDateString()],
            ]);
        }

        $this->info("Processed {$expiringDocs->count()} expiring document reminder(s).");
        return self::SUCCESS;
    }
}
