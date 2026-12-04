<?php

namespace App\Http\Controllers;

use App\Models\AgreementAcceptance;
use App\Models\AvailabilityDate;
use App\Models\ComplianceDocument;
use App\Models\EnforcementAction;
use App\Models\HostApplication;
use App\Models\NotificationLog;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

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

        // Application with evaluation, references & verification steps
        $application = HostApplication::where('user_id', $id)
            ->with([
                'evaluation',
                'references',
                'verificationSteps',
            ])
            ->latest()
            ->first();

        // Property
        $property = Property::where('user_id', $id)->first();

        // Confirmed availability calendar dates
        $availabilityDates = $property
            ? AvailabilityDate::where('property_id', $property->id)
                ->where('date', '>=', now()->toDateString())
                ->orderBy('date')
                ->limit(120)
                ->get(['id', 'date', 'status', 'reason as note'])
            : collect();

        // Application & property photos
        $applicationPhotos = $application
            ? PropertyPhoto::where('application_id', $application->id)
                ->orderBy('order')
                ->get(['id', 'property_id', 'caption', 'order', 'created_at'])
            : collect();

        $propertyPhotos = $property
            ? PropertyPhoto::where('property_id', $property->id)
                ->orderBy('order')
                ->get(['id', 'caption', 'order', 'created_at'])
            : collect();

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
                    'id'                 => $application->id,
                    'status'             => $application->status,
                    'submitted_at'       => $application->submitted_at,
                    'total_score'        => optional($application->evaluation)->total_score,
                    'evaluation'         => $application->evaluation,
                    'answers'            => $application->answers,
                    'references'         => $application->references,
                    'verification_steps' => $application->verificationSteps,
                ] : null,
                'property'                => $property,
                'availability_dates'      => $availabilityDates,
                'application_photos'      => $applicationPhotos,
                'property_photos'         => $propertyPhotos,
                'agreement_acceptances'   => $agreementAcceptances,
                'compliance_documents'    => $complianceDocuments,
                'enforcement_actions'     => $enforcementActions,
                'calendar_last_confirmed' => $property?->last_calendar_confirmed_at,
                'is_calendar_stale'       => $isCalendarStale,
            ],
        ]);
    }

    // POST /api/admin/hosts/{id}/photos
    public function uploadPhoto(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'photo'   => ['required', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:15360'],
            'caption' => ['nullable', 'string', 'max:200'],
        ]);

        $user = User::findOrFail($id);
        $property = Property::firstOrCreate(
            ['user_id' => $user->id],
            [
                'name'   => Property::ensureHomestaySuffix(null, $user->name),
                'status' => $user->status === 'active' ? 'active' : 'draft',
            ]
        );

        $existingCount = PropertyPhoto::where('property_id', $property->id)->count();
        if ($existingCount >= 15) {
            return response()->json(['message' => 'Maximum 15 house photos allowed per property.'], 422);
        }

        $path = $request->file('photo')->store('property-photos', 'private');
        $photo = PropertyPhoto::create([
            'application_id' => null,
            'property_id'    => $property->id,
            'path'           => $path,
            'caption'        => $request->input('caption'),
            'order'          => $existingCount + 1,
        ]);

        audit('admin.host.photo_uploaded', $property, [
            'photo_id' => $photo->id,
            'host_id'  => $user->id,
        ]);

        return response()->json([
            'data' => [
                'id'         => $photo->id,
                'caption'    => $photo->caption,
                'order'      => $photo->order,
                'created_at' => $photo->created_at,
            ],
        ], 201);
    }

    // POST /api/admin/photos/{photoId}/verify-to-property
    public function promotePhoto(int $photoId): JsonResponse
    {
        $photo = PropertyPhoto::findOrFail($photoId);
        $application = $photo->application_id ? HostApplication::find($photo->application_id) : null;
        if (!$application) {
            return response()->json(['message' => 'Photo is not linked to a host application.'], 422);
        }

        $user = User::findOrFail($application->user_id);
        $property = Property::firstOrCreate(
            ['user_id' => $user->id],
            [
                'name'   => Property::ensureHomestaySuffix(null, $user->name),
                'status' => $user->status === 'active' ? 'active' : 'draft',
            ]
        );

        $photo->update(['property_id' => $property->id]);

        audit('admin.host.photo_verified_to_property', $property, [
            'photo_id' => $photo->id,
            'host_id'  => $user->id,
        ]);

        return response()->json([
            'message' => 'Photo verified and added to host property.',
            'data'    => $photo->fresh(),
        ]);
    }

    // DELETE /api/admin/photos/{photoId}
    public function deletePhoto(int $photoId): JsonResponse
    {
        $photo = PropertyPhoto::findOrFail($photoId);
        if ($photo->path && Storage::disk('private')->exists($photo->path)) {
            Storage::disk('private')->delete($photo->path);
        }
        $photo->delete();

        return response()->json(['message' => 'Photo deleted.']);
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
