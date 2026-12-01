<?php

namespace App\Console\Commands;

use App\Models\NotificationLog;
use App\Models\Property;
use Illuminate\Console\Command;

class CalendarRemindersCommand extends Command
{
    protected $signature = 'jays:calendar-reminders';
    protected $description = 'Find active properties with stale calendars and queue/log reminders';

    public function handle(): int
    {
        $staleDays = (int) setting('calendar_stale_days', 14);
        $threshold = now()->subDays($staleDays);

        $staleProperties = Property::with('user:id,email,name')
            ->where('status', 'active')
            ->where(function ($q) use ($threshold) {
                $q->whereNull('last_calendar_confirmed_at')
                    ->orWhere('last_calendar_confirmed_at', '<', $threshold);
            })
            ->get();

        foreach ($staleProperties as $property) {
            if (!$property->user) {
                continue;
            }
            NotificationLog::create([
                'user_id' => $property->user->id,
                'email' => $property->user->email,
                'template_code' => 'calendar_reminder',
                'status' => 'queued',
                'payload' => ['property_id' => $property->id],
            ]);
        }

        $this->info("Processed {$staleProperties->count()} stale calendar reminder(s).");
        return self::SUCCESS;
    }
}
