<?php

namespace App\Http\Controllers;

use App\Models\AccessRequest;
use App\Models\Agreement;
use App\Models\AgreementAcceptance;
use App\Models\ComplianceDocument;
use App\Models\HostApplication;
use App\Models\PropertyChangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * GET /api/notifications
     * Return live actionable notifications/updates for staff or host users.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = [];

        if ($user->role === 'staff') {
            $newRequests = AccessRequest::where('status', 'new')->count();
            if ($newRequests > 0) {
                $items[] = [
                    'id' => "admin-req-{$newRequests}",
                    'title' => "{$newRequests} new access " . ($newRequests === 1 ? 'request' : 'requests'),
                    'subtitle' => 'Waiting for review & invitation',
                    'icon' => 'mdi-email-plus-outline',
                    'color' => '#A85A38',
                    'to' => '/admin/requests',
                ];
            }

            $pendingApps = HostApplication::whereIn('status', ['submitted', 'in_verification'])->count();
            if ($pendingApps > 0) {
                $items[] = [
                    'id' => "admin-apps-{$pendingApps}",
                    'title' => "{$pendingApps} host " . ($pendingApps === 1 ? 'application' : 'applications') . ' in review',
                    'subtitle' => 'Ready for verification or evaluation',
                    'icon' => 'mdi-clipboard-check-outline',
                    'color' => '#294C40',
                    'to' => '/admin/applications',
                ];
            }

            $pendingDocs = ComplianceDocument::where('status', 'pending')->count();
            if ($pendingDocs > 0) {
                $items[] = [
                    'id' => "admin-docs-{$pendingDocs}",
                    'title' => "{$pendingDocs} compliance " . ($pendingDocs === 1 ? 'document' : 'documents') . ' pending',
                    'subtitle' => 'Awaiting admin verification',
                    'icon' => 'mdi-file-document-check-outline',
                    'color' => '#A85A38',
                    'to' => '/admin/changes',
                ];
            }

            $pendingChanges = PropertyChangeRequest::where('status', 'pending')->count();
            if ($pendingChanges > 0) {
                $items[] = [
                    'id' => "admin-chg-{$pendingChanges}",
                    'title' => "{$pendingChanges} property change " . ($pendingChanges === 1 ? 'request' : 'requests'),
                    'subtitle' => 'Requires approval or rejection',
                    'icon' => 'mdi-home-edit-outline',
                    'color' => '#294C40',
                    'to' => '/admin/changes',
                ];
            }
        } else {
            $application = HostApplication::where('user_id', $user->id)->latest()->first();
            if ($application) {
                $statusLabels = [
                    'draft' => 'Application draft in progress',
                    'submitted' => 'Application submitted for review',
                    'in_verification' => 'Application is under verification',
                    'awaiting_agreement' => 'Application approved — sign your agreements',
                    'conditional' => 'Conditional approval recorded',
                ];
                if (isset($statusLabels[$application->status])) {
                    $items[] = [
                        'id' => "host-app-{$application->id}-{$application->status}",
                        'title' => $statusLabels[$application->status],
                        'subtitle' => 'Tap to view your application status',
                        'icon' => 'mdi-clipboard-text-outline',
                        'color' => '#294C40',
                        'to' => $application->status === 'awaiting_agreement' ? '/host/agreements' : '/host/application/status',
                    ];
                }
            }

            $activeAgreements = Agreement::where('is_active', true)->count();
            $signedCount = AgreementAcceptance::where('user_id', $user->id)->count();
            if ($activeAgreements > 0 && $signedCount < $activeAgreements && in_array($user->access_level, ['approved', 'active'], true)) {
                $items[] = [
                    'id' => "host-agr-{$signedCount}-{$activeAgreements}",
                    'title' => 'Agreements awaiting signature',
                    'subtitle' => 'Sign all active agreements to activate your home',
                    'icon' => 'mdi-file-sign',
                    'color' => '#A85A38',
                    'to' => '/host/agreements',
                ];
            }

            if ($user->property) {
                $staleDays = (int) setting('calendar_stale_days', 30);
                $isStale = is_null($user->property->last_calendar_confirmed_at)
                    || $user->property->last_calendar_confirmed_at < now()->subDays($staleDays);
                if ($isStale) {
                    $items[] = [
                        'id' => 'host-cal-stale',
                        'title' => 'Confirm your availability calendar',
                        'subtitle' => 'Please confirm your upcoming dates are up to date',
                        'icon' => 'mdi-calendar-alert',
                        'color' => '#A85A38',
                        'to' => '/host/availability',
                    ];
                }
            }

            $rejectedDocs = ComplianceDocument::where('user_id', $user->id)->where('status', 'rejected')->count();
            if ($rejectedDocs > 0) {
                $items[] = [
                    'id' => "host-doc-rej-{$rejectedDocs}",
                    'title' => "{$rejectedDocs} compliance " . ($rejectedDocs === 1 ? 'document needs' : 'documents need') . ' re-upload',
                    'subtitle' => 'Review feedback and upload an updated file',
                    'icon' => 'mdi-alert-circle-outline',
                    'color' => '#A85A38',
                    'to' => '/host/documents',
                ];
            }
        }

        return response()->json([
            'data' => $items,
            'count' => count($items),
        ]);
    }
}
