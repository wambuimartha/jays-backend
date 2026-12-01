<?php

namespace App\Http\Controllers;

use App\Models\AccessRequest;
use App\Models\AuditLog;
use App\Models\ComplianceDocument;
use App\Models\HostApplication;
use App\Models\Property;
use App\Models\PropertyChangeRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AdminDashboardController extends Controller
{
    // GET /api/admin/dashboard
    public function index(Request $request): JsonResponse
    {
        $staleDays = (int) setting('calendar_stale_days', 30);

        // Pipeline counts
        $pipeline = [
            'new_requests'       => AccessRequest::where('status', 'new')->count(),
            'invited'            => AccessRequest::where('status', 'invited')->count(),
            'in_application'     => HostApplication::where('status', 'draft')->count(),
            'submitted'          => HostApplication::where('status', 'submitted')->count(),
            'in_verification'    => HostApplication::where('status', 'in_verification')->count(),
            'awaiting_agreement' => HostApplication::where('status', 'awaiting_agreement')->count(),
            'active'             => User::where('access_level', 'active')->count(),
        ];

        // Needs attention
        $needsAttention = [];

        // Stale calendars
        $staleThreshold = now()->subDays($staleDays);
        $staleProperties = Property::where(function ($q) use ($staleThreshold) {
            $q->whereNull('last_calendar_confirmed_at')
              ->orWhere('last_calendar_confirmed_at', '<', $staleThreshold);
        })->get();

        foreach ($staleProperties as $property) {
            $needsAttention[] = [
                'type'    => 'stale_calendar',
                'label'   => 'Stale Calendar',
                'detail'  => $property->name . ' — calendar not confirmed in ' . $staleDays . ' days',
                'link_id' => $property->id,
            ];
        }

        // Expiring docs (next 30 days, status=verified)
        $expiringDocs = ComplianceDocument::where('status', 'verified')
            ->whereBetween('expires_at', [now(), now()->addDays(30)])
            ->get();

        foreach ($expiringDocs as $doc) {
            $needsAttention[] = [
                'type'    => 'expiring_docs',
                'label'   => 'Expiring Document',
                'detail'  => $doc->type . ' expires ' . optional($doc->expires_at)->toDateString(),
                'link_id' => $doc->id,
            ];
        }

        // Pending property change requests
        $pendingChanges = PropertyChangeRequest::where('status', 'pending')->get();

        foreach ($pendingChanges as $change) {
            $needsAttention[] = [
                'type'    => 'pending_changes',
                'label'   => 'Pending Change Request',
                'detail'  => 'Property change request awaiting review',
                'link_id' => $change->id,
            ];
        }

        // Target homes
        $targetHomes = [
            'target'  => (int) setting('target_homes', 10),
            'current' => User::where('access_level', 'active')->count(),
        ];

        // Recent audit logs (last 10)
        $recentAudit = AuditLog::with('user:id,name')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn($log) => [
                'id'          => $log->id,
                'action'      => $log->action,
                'target_type' => $log->target_type,
                'target_id'   => $log->target_id,
                'details'     => $log->details,
                'ip_address'  => $log->ip_address,
                'created_at'  => $log->created_at,
                'user'        => $log->user ? ['id' => $log->user->id, 'name' => $log->user->name] : null,
            ]);

        return response()->json([
            'pipeline'      => $pipeline,
            'needs_attention' => $needsAttention,
            'target_homes'  => $targetHomes,
            'recent_audit'  => $recentAudit,
        ]);
    }
}
