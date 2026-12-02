<?php

namespace App\Http\Controllers;

use App\Models\AgreementAcceptance;
use App\Models\AvailabilityDate;
use App\Models\ComplianceDocument;
use App\Models\EnforcementAction;
use App\Models\HostApplication;
use App\Models\NotificationLog;
use App\Models\Property;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminHostsController extends Controller
{
    // GET /api/admin/hosts
    public function index(Request $request): JsonResponse
    {
        $staleDays = (int) setting('calendar_stale_days', 30);
        $staleThreshold = now()->subDays($staleDays);

        $query = User::where('role', 'host')
            ->whereIn('access_level', ['approved', 'active'])
            ->with(['property:id,user_id,name,status,last_calendar_confirmed_at']);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $hosts = $query->get()->map(function ($user) use ($staleThreshold) {
            $property = $user->property;
            $isCalendarStale = $property
                ? (is_null($property->last_calendar_confirmed_at) || $property->last_calendar_confirmed_at < $staleThreshold)
                : null;

            $verifiedDocsCount = $property
                ? ComplianceDocument::where('user_id', $user->id)->where('status', 'verified')->count()
                : 0;

            $lastNudge = NotificationLog::where('user_id', $user->id)
                ->where('channel', 'whatsapp_manual')
                ->where('template', 'whatsapp_nudge')
                ->where('status', 'opened')
                ->with('actor:id,name')
                ->orderByDesc('sent_at')
                ->first();

            return [
                'id'              => $user->id,
                'name'            => $user->name,
                'email'           => $user->email,
                'phone'           => $user->phone,
                'whatsapp_opt_in' => (bool) $user->whatsapp_opt_in,
                'status'          => $user->status,
                'access_level'    => $user->access_level,
                'property'        => $property ? [
                    'id'                         => $property->id,
                    'name'                       => $property->name,
                    'status'                     => $property->status,
                    'last_calendar_confirmed_at' => $property->last_calendar_confirmed_at,
                    'is_calendar_stale'          => $isCalendarStale,
                ] : null,
                'verified_docs_count' => $verifiedDocsCount,
                'last_nudge' => $lastNudge ? [
                    'sent_at'    => $lastNudge->sent_at?->toIso8601String(),
                    'actor_name' => $lastNudge->actor?->name ?? 'Admin',
                ] : null,
            ];
        });

        return response()->json(['data' => $hosts]);
    }

    // GET /api/admin/hosts/{id}
    public function show(Request $request, int $id): JsonResponse
    {
        $staleDays = (int) setting('calendar_stale_days', 30);
        $staleThreshold = now()->subDays($staleDays);

        $user = User::findOrFail($id);

        // Application with evaluation
        $application = HostApplication::where('user_id', $id)
            ->with('evaluation:application_id,total_score,suggested_outcome,decision')
            ->latest()
            ->first();

        // Property
        $property = Property::where('user_id', $id)->first();

        // Agreement acceptances
        $agreementAcceptances = AgreementAcceptance::where('user_id', $id)
            ->with('agreement:id,title,type,version')
            ->get()
            ->map(fn($a) => [
                'id'          => $a->id,
                'accepted_at' => $a->accepted_at,
                'agreement'   => $a->agreement ? [
                    'title'   => $a->agreement->title,
                    'type'    => $a->agreement->type,
                    'version' => $a->agreement->version,
                ] : null,
            ]);

        // Compliance documents grouped by type
        $complianceDocuments = ComplianceDocument::where('user_id', $id)
            ->get()
            ->groupBy('type');

        // Last 5 enforcement actions
        $enforcementActions = EnforcementAction::where('user_id', $id)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $isCalendarStale = $property
            ? (is_null($property->last_calendar_confirmed_at) || $property->last_calendar_confirmed_at < $staleThreshold)
            : null;

        $lastNudge = NotificationLog::where('user_id', $user->id)
            ->where('channel', 'whatsapp_manual')
            ->where('template', 'whatsapp_nudge')
            ->where('status', 'opened')
            ->with('actor:id,name')
            ->orderByDesc('sent_at')
            ->first();

        return response()->json([
            'data' => [
                'user'                  => [
                    'id'              => $user->id,
                    'name'            => $user->name,
                    'email'           => $user->email,
                    'phone'           => $user->phone,
                    'whatsapp_opt_in' => (bool) $user->whatsapp_opt_in,
                    'role'            => $user->role,
                    'status'          => $user->status,
                    'access_level'    => $user->access_level,
                ],
                'last_nudge' => $lastNudge ? [
                    'sent_at'    => $lastNudge->sent_at?->toIso8601String(),
                    'actor_name' => $lastNudge->actor?->name ?? 'Admin',
                ] : null,
                'application'           => $application ? [
                    'id'           => $application->id,
                    'status'       => $application->status,
                    'submitted_at' => $application->submitted_at,
                    'total_score'  => optional($application->evaluation)->total_score,
                ] : null,
                'property'              => $property,
                'agreement_acceptances' => $agreementAcceptances,
                'compliance_documents'  => $complianceDocuments,
                'enforcement_actions'   => $enforcementActions,
                'calendar_last_confirmed' => $property?->last_calendar_confirmed_at,
                'is_calendar_stale'     => $isCalendarStale,
            ],
        ]);
    }

    // POST /api/admin/hosts/{id}/enforce
    public function enforce(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'action_type' => ['required', 'in:block_dates,suspend,reactivate,deactivate'],
            'reason'      => ['required', 'string'],
            'date_start'  => ['required_if:action_type,block_dates', 'nullable', 'date'],
            'date_end'    => ['required_if:action_type,block_dates', 'nullable', 'date', 'after_or_equal:date_start'],
        ]);

        $user = User::findOrFail($id);

        if ($user->role !== 'host') {
            abort(422, 'User is not a host.');
        }

        $property = Property::where('user_id', $id)->first();

        // Create enforcement action record
        $enforcementAction = EnforcementAction::create([
            'user_id'     => $id,
            'property_id' => $property?->id,
            'action_type' => $data['action_type'],
            'reason'      => $data['reason'],
            'created_by'  => $request->user()->id,
        ]);

        switch ($data['action_type']) {
            case 'suspend':
                $user->update(['status' => 'suspended']);
                if ($property) {
                    $property->update(['status' => 'suspended']);
                }
                break;

            case 'reactivate':
                $user->update(['status' => 'active']);
                if ($property) {
                    $property->update(['status' => 'active']);
                }
                break;

            case 'deactivate':
                $user->update([
                    'access_level' => 'applicant',
                    'status'       => 'deactivated',
                ]);
                break;

            case 'block_dates':
                if ($property) {
                    $start = \Carbon\Carbon::parse($data['date_start']);
                    $end   = \Carbon\Carbon::parse($data['date_end']);
                    $current = $start->copy();

                    while ($current->lte($end)) {
                        $dateStr = $current->toDateString();
                        AvailabilityDate::updateOrCreate(
                            ['property_id' => $property->id, 'date' => $dateStr],
                            ['status' => 'blocked_admin', 'reason' => $data['reason']]
                        );
                        $current->addDay();
                    }
                }
                break;
        }

        audit('admin.host.enforce', $user, [
            'action_type' => $data['action_type'],
            'reason'      => $data['reason'],
        ]);

        return response()->json(['data' => $enforcementAction->fresh()], 201);
    }
}
