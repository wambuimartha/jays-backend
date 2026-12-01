<?php

namespace App\Console\Commands;

use App\Models\HostApplication;
use Illuminate\Console\Command;

class RetentionReportCommand extends Command
{
    protected $signature = 'jays:retention-report';
    protected $description = 'List archived applications past retention_until (never purges automatically)';

    public function handle(): int
    {
        $due = HostApplication::with('user:id,email,name')
            ->where('status', 'archived')
            ->whereNotNull('retention_until')
            ->where('retention_until', '<=', now())
            ->get();

        $this->info("Archived applications past retention_until: {$due->count()} (manual staff purge required).");
        return self::SUCCESS;
    }
}
