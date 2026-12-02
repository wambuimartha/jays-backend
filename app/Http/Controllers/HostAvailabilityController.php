<?php

namespace App\Http\Controllers;

use App\Models\AvailabilityDate;
use App\Models\CalendarDeclaration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HostAvailabilityController extends Controller
{
    /**
     * GET /api/host/availability?month=YYYY-MM
     * Return dates with statuses for a given month.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $property = $user->property;

        if (!$property) {
            return response()->json(['error' => 'No property found.'], 404);
        }

        $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $month = $request->input('month', now()->format('Y-m'));
        [$year, $mon] = explode('-', $month);
        $start = "{$year}-{$mon}-01";
        $end = date('Y-m-t', strtotime($start));

        $dates = AvailabilityDate::where('property_id', $property->id)
            ->whereBetween('date', [$start, $end])
            ->get(['date', 'status'])
            ->keyBy(fn ($d) => $d->date->toDateString());

        // Build full month map
        $calendar = [];
        $current = new \DateTime($start);
        $endDate = new \DateTime($end);
        while ($current <= $endDate) {
            $key = $current->format('Y-m-d');
            $calendar[$key] = $dates->get($key)?->status ?? 'closed';
            $current->modify('+1 day');
        }

        $staleDays = (int) setting('calendar_stale_days', 14);

        return response()->json([
            'month' => $month,
            'calendar' => $calendar,
            'is_stale' => $property->isCalendarStale($staleDays),
            'last_confirmed_at' => $property->last_calendar_confirmed_at?->toIso8601String(),
        ]);
    }

    /**
     * POST /api/host/availability
     * Bulk open or block dates.
     * Body: { dates: ['YYYY-MM-DD', ...], status: 'open' | 'blocked_host' }
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $property = $user->property;

        if (!$property) {
            return response()->json(['error' => 'No property found.'], 404);
        }

        $data = $request->validate([
            'dates' => ['required', 'array', 'min:1', 'max:60'],
            'dates.*' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', 'in:open,blocked_host'],
        ]);

        $today = now()->toDateString();

        $adminBlocked = AvailabilityDate::where('property_id', $property->id)
            ->whereIn('date', $data['dates'])
            ->where('status', 'blocked_admin')
            ->exists();

        if ($adminBlocked) {
            return response()->json([
                'message' => 'Admin-blocked dates cannot be modified or opened by the host.',
            ], 422);
        }

        $count = 0;

        foreach ($data['dates'] as $date) {
            if ($date < $today) {
                continue; // Skip past dates
            }
            AvailabilityDate::updateOrCreate(
                ['property_id' => $property->id, 'date' => $date],
                ['status' => $data['status']]
            );
            $count++;
        }

        audit('availability_updated', "Host updated {$count} dates to {$data['status']}.", [
            'property_id' => $property->id,
        ]);

        return response()->json(['message' => "{$count} date(s) updated.", 'count' => $count]);
    }

    /**
     * POST /api/host/availability/confirm-calendar
     * Log a calendar confirmation declaration.
     */
    public function confirm(Request $request): JsonResponse
    {
        $user = $request->user();
        $property = $user->property;

        if (!$property) {
            return response()->json(['error' => 'No property found.'], 404);
        }

        $requiredKeys = [
            'a1', 'a2', 'a3',
            'b1', 'b2', 'b3', 'b4',
            'c1', 'c2', 'c3', 'c4',
            'd1', 'd2', 'd3',
            'e1', 'e2', 'e3',
        ];

        $rules = ['checklist' => ['required', 'array']];
        foreach ($requiredKeys as $key) {
            $rules["checklist.{$key}"] = ['required', 'accepted'];
        }

        $request->validate($rules);

        CalendarDeclaration::create([
            'property_id' => $property->id,
            'user_id' => $user->id,
            'confirmed_at' => now(),
            'checklist_answers' => $request->checklist,
        ]);

        $property->update(['last_calendar_confirmed_at' => now()]);

        audit('calendar_confirmed', "Host confirmed calendar is up to date.", [
            'property_id' => $property->id,
        ]);

        return response()->json([
            'message' => 'Calendar confirmed.',
            'confirmed_at' => now()->toIso8601String(),
        ]);
    }
}
