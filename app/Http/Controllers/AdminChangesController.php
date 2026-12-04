<?php

namespace App\Http\Controllers;

use App\Models\AvailabilityDate;
use App\Models\ComplianceDocument;
use App\Models\Property;
use App\Models\PropertyChangeRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AdminChangesController extends Controller
{
    // GET /api/admin/changes
    public function index(Request $request): JsonResponse
    {
        $staleDays = (int) setting('calendar_stale_days', 30);
        $staleThreshold = now()->subDays($staleDays);

        $pendingChanges = PropertyChangeRequest::where('status', 'pending')
            ->with(['property:id,name,user_id', 'property.user:id,name'])
            ->get()
            ->map(fn($change) => [
                'id'            => $change->id,
                'property'      => $change->property ? [
                    'name' => $change->property->name,
                    'user' => $change->property->user ? ['name' => $change->property->user->name] : null,
                ] : null,
                'proposed_data' => $change->proposed_data,
                'created_at'    => $change->created_at,
            ]);

        $calendarStatus = Property::with('user:id,name')->get()->map(function ($property) use ($staleThreshold) {
            $displayName = trim((string) $property->name);
            if ($displayName === '') {
                $displayName = $property->user?->name
                    ? "{$property->user->name}'s Homestay"
                    : "Property #{$property->id}";
            }

            $today = now()->toDateString();
            $openDaysCount = AvailabilityDate::where('property_id', $property->id)
                ->where('date', '>=', $today)
                ->where('status', 'open')
                ->count();
            $blockedDaysCount = AvailabilityDate::where('property_id', $property->id)
                ->where('date', '>=', $today)
                ->whereIn('status', ['blocked_host', 'blocked_admin'])
                ->count();

            return [
                'id'                         => $property->id,
                'user_id'                    => $property->user_id,
                'name'                       => $displayName,
                'host_name'                  => $property->user?->name,
                'last_calendar_confirmed_at' => $property->last_calendar_confirmed_at,
                'is_calendar_stale'          => is_null($property->last_calendar_confirmed_at)
                    || $property->last_calendar_confirmed_at < $staleThreshold,
                'open_days_count'            => $openDaysCount,
                'blocked_days_count'         => $blockedDaysCount,
            ];
        });

        return response()->json([
            'pending_changes' => $pendingChanges,
            'calendar_status' => $calendarStatus,
        ]);
    }

    // GET /api/admin/calendars/{propertyId}?month=YYYY-MM
    public function showCalendar(Request $request, int $propertyId): JsonResponse
    {
        $property = Property::with('user:id,name,email,phone')->findOrFail($propertyId);

        $month = $request->query('month', now()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = now()->format('Y-m');
        }

        [$year, $mon] = explode('-', $month);
        $start = "{$year}-{$mon}-01";
        $end = date('Y-m-t', strtotime($start));

        $dates = AvailabilityDate::where('property_id', $property->id)
            ->whereBetween('date', [$start, $end])
            ->get(['date', 'status', 'reason'])
            ->keyBy(fn ($d) => $d->date->toDateString());

        $calendar = [];
        $reasons = [];
        $counts = ['open' => 0, 'blocked_host' => 0, 'blocked_admin' => 0, 'closed' => 0];

        $current = new \DateTime($start);
        $endDate = new \DateTime($end);
        while ($current <= $endDate) {
            $key = $current->format('Y-m-d');
            $entry = $dates->get($key);
            $status = $entry?->status ?? 'closed';
            $calendar[$key] = $status;
            if ($entry?->reason) {
                $reasons[$key] = $entry->reason;
            }
            $counts[$status] = ($counts[$status] ?? 0) + 1;
            $current->modify('+1 day');
        }

        $staleDays = (int) setting('calendar_stale_days', 30);

        return response()->json([
            'property' => [
                'id' => $property->id,
                'user_id' => $property->user_id,
                'name' => trim((string) $property->name) ?: (($property->user?->name ?? 'Host') . "'s Homestay"),
                'host_name' => $property->user?->name,
                'host_email' => $property->user?->email,
            ],
            'month' => $month,
            'calendar' => $calendar,
            'reasons' => $reasons,
            'counts' => $counts,
            'last_confirmed_at' => $property->last_calendar_confirmed_at?->toIso8601String(),
            'is_stale' => is_null($property->last_calendar_confirmed_at)
                || $property->last_calendar_confirmed_at < now()->subDays($staleDays),
        ]);
    }

    // POST /api/admin/changes/{id}/approve
    public function approveChange(Request $request, int $id): JsonResponse
    {
        $changeRequest = PropertyChangeRequest::findOrFail($id);
        $property = $changeRequest->property;

        if ($property) {
            $safeFields = [
                'name', 'description', 'city_neighbourhood',
                'guest_access', 'property_type', 'bathrooms',
                'amenities', 'safety_features',
            ];

            $proposedData = is_array($changeRequest->proposed_data)
                ? $changeRequest->proposed_data
                : (json_decode($changeRequest->proposed_data, true) ?? []);

            $filteredData = array_intersect_key($proposedData, array_flip($safeFields));
            if (array_key_exists('name', $filteredData)) {
                $filteredData['name'] = Property::ensureHomestaySuffix(
                    $filteredData['name'],
                    $property->user?->name
                );
            }
            $property->fill($filteredData);
            $property->save();

            if (!empty($proposedData['remove_photo_ids']) && is_array($proposedData['remove_photo_ids'])) {
                $ids = array_map('intval', $proposedData['remove_photo_ids']);
                $photosToRemove = \App\Models\PropertyPhoto::where('property_id', $property->id)
                    ->whereIn('id', $ids)
                    ->get();
                foreach ($photosToRemove as $p) {
                    Storage::disk('private')->delete($p->path);
                    $p->delete();
                }
            }
        }

        $changeRequest->update([
            'status'      => 'approved',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        audit('admin.change.approved', $changeRequest, [
            'property_id' => $changeRequest->property_id,
        ]);

        return response()->json(['data' => $changeRequest->fresh()]);
    }

    // POST /api/admin/changes/{id}/reject
    public function rejectChange(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'review_note' => ['required', 'string'],
        ]);

        $changeRequest = PropertyChangeRequest::findOrFail($id);
        $changeRequest->update([
            'status'      => 'rejected',
            'review_note' => $request->input('review_note'),
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        audit('admin.change.rejected', $changeRequest, [
            'property_id' => $changeRequest->property_id,
            'review_note' => $request->input('review_note'),
        ]);

        return response()->json(['data' => $changeRequest->fresh()]);
    }

    // POST /api/admin/calendars/block
    public function blockDates(Request $request): JsonResponse
    {
        $data = $request->validate([
            'host_id'    => ['required', 'integer'],
            'date_start' => ['required', 'date'],
            'date_end'   => ['required', 'date', 'after_or_equal:date_start'],
            'reason'     => ['required', 'string'],
        ]);

        $user = User::findOrFail($data['host_id']);
        $property = Property::where('user_id', $user->id)->first();

        if (!$property) {
            abort(404, 'No property found for this host.');
        }

        $start   = Carbon::parse($data['date_start']);
        $end     = Carbon::parse($data['date_end']);
        $current = $start->copy();
        $count   = 0;

        while ($current->lte($end)) {
            $dateStr = $current->toDateString();
            AvailabilityDate::updateOrCreate(
                ['property_id' => $property->id, 'date' => $dateStr],
                ['status' => 'blocked_admin', 'reason' => $data['reason']]
            );
            $current->addDay();
            $count++;
        }

        audit('admin.calendar.blocked', $property, [
            'host_id'    => $user->id,
            'date_start' => $data['date_start'],
            'date_end'   => $data['date_end'],
            'count'      => $count,
            'reason'     => $data['reason'],
        ]);

        return response()->json(['dates_blocked' => $count]);
    }

    // GET /api/admin/documents/{docId}/view
    public function viewDocument(int $docId)
    {
        $document = ComplianceDocument::findOrFail($docId);

        if (!Storage::disk('private')->exists($document->file_path)) {
            abort(404);
        }

        return response()->file(Storage::disk('private')->path($document->file_path), [
            'Content-Disposition' => 'inline; filename="' . ($document->file_name ?: 'document') . '"',
        ]);
    }

    // PUT /api/admin/documents/{docId}/review
    public function reviewDocument(Request $request, int $docId): JsonResponse
    {
        $data = $request->validate([
            'status'         => ['required', 'in:verified,more_info_needed'],
            'admin_feedback' => ['nullable', 'string'],
        ]);

        $document = ComplianceDocument::findOrFail($docId);
        $document->update([
            'status'         => $data['status'],
            'admin_feedback' => $data['admin_feedback'] ?? null,
            'reviewed_by'    => $request->user()->id,
            'reviewed_at'    => now(),
        ]);

        audit('admin.document.reviewed', $document, [
            'status'         => $data['status'],
            'admin_feedback' => $data['admin_feedback'] ?? null,
        ]);

        return response()->json(['data' => $document->fresh()]);
    }
}
