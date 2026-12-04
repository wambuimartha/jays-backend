<?php

namespace App\Http\Controllers;

use App\Models\AccessRequest;
use App\Models\Agreement;
use App\Models\AuditLog;
use App\Models\AvailabilityDate;
use App\Models\ComplianceDocument;
use App\Models\ContactMessage;
use App\Models\HostApplication;
use App\Models\Invitation;
use App\Models\MessageTemplate;
use App\Models\Property;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSettingsController extends Controller
{
    /**
     * GET /api/admin/settings
     */
    public function index(): JsonResponse
    {
        $settingKeys = [
            'score_approve',
            'score_conditional',
            'score_defer',
            'retention_months',
            'calendar_stale_days',
            'target_homes',
            'guest_features_enabled',
        ];

        $settings = [];
        foreach ($settingKeys as $key) {
            $settings[$key] = setting($key);
        }

        $agreements = Agreement::orderBy('type')
            ->orderByDesc('is_active')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($a) => [
                'id'        => $a->id,
                'type'      => $a->type,
                'title'     => $a->title,
                'version'   => $a->version,
                'content'   => $a->content,
                'is_active' => (bool) $a->is_active,
            ]);

        $templates = MessageTemplate::orderBy('name')->get();

        $archiveList = HostApplication::with(['user:id,name,email', 'evaluation:application_id,decision'])
            ->where('status', 'archived')
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn ($app) => [
                'id'              => $app->id,
                'name'            => $app->user?->name ?? 'Unknown',
                'email'           => $app->user?->email ?? '',
                'outcome'         => $app->evaluation?->decision ?? 'archived',
                'archived_at'     => $app->updated_at?->toDateString(),
                'retention_until' => $app->retention_until?->toDateString(),
            ]);

        $auditLog = AuditLog::with('user:id,name')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn ($log) => [
                'id'         => $log->id,
                'action'     => $log->action,
                'user_name'  => $log->user?->name ?? 'System',
                'details'    => $log->details,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        $admins = User::where('role', 'staff')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'status', 'last_login_at', 'created_at']);

        return response()->json([
            'settings'     => $settings,
            'agreements'   => $agreements,
            'templates'    => $templates,
            'archive_list' => $archiveList,
            'audit_log'    => $auditLog,
            'admins'       => $admins,
        ]);
    }

    /**
     * PUT /api/admin/settings
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'score_approve'          => ['sometimes', 'integer', 'min:0', 'max:30'],
            'score_conditional'      => ['sometimes', 'integer', 'min:0', 'max:30'],
            'score_defer'            => ['sometimes', 'integer', 'min:0', 'max:30'],
            'retention_months'       => ['sometimes', 'integer', 'min:1', 'max:120'],
            'calendar_stale_days'    => ['sometimes', 'integer', 'min:1', 'max:365'],
            'target_homes'           => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'guest_features_enabled' => ['sometimes', 'boolean'],
        ]);

        foreach ($data as $key => $value) {
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }

        audit('admin.settings.updated', 'Setting', ['updated_keys' => array_keys($data)]);

        $updated = [];
        foreach (array_keys($data) as $key) {
            $updated[$key] = setting($key);
        }

        return response()->json([
            'message'  => 'Settings updated.',
            'settings' => $updated,
        ]);
    }

    /**
     * POST /api/admin/agreements/{id}/new-version
     */
    public function publishAgreementVersion(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'title'   => ['required', 'string', 'max:255'],
            'version' => ['required', 'string', 'max:50'],
            'content' => ['required', 'string'],
        ]);

        $old = Agreement::findOrFail($id);

        Agreement::where('type', $old->type)->update(['is_active' => false]);

        $newAgreement = Agreement::create([
            'type'      => $old->type,
            'title'     => $data['title'],
            'version'   => $data['version'],
            'content'   => $data['content'],
            'is_active' => true,
        ]);

        audit('admin.agreement.new_version', $newAgreement, [
            'previous_id' => $old->id,
            'version'     => $data['version'],
        ]);

        return response()->json([
            'message'   => 'New agreement version published.',
            'agreement' => $newAgreement,
        ], 201);
    }

    /**
     * PUT /api/admin/templates/{id}
     */
    public function updateTemplate(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'name'    => ['sometimes', 'string', 'max:255'],
            'subject' => ['sometimes', 'string', 'max:255'],
            'body'    => ['sometimes', 'string'],
        ]);

        $template = MessageTemplate::findOrFail($id);
        $template->update($data);

        audit('admin.template.updated', $template, ['code' => $template->code]);

        return response()->json([
            'message'  => 'Template updated.',
            'template' => $template->fresh(),
        ]);
    }

    /**
     * DELETE /api/admin/archive/{id}
     */
    public function purgeArchive(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'confirmation' => ['required', 'string', 'in:PURGE'],
        ]);

        $application = HostApplication::where('id', $id)
            ->where('status', 'archived')
            ->firstOrFail();

        $appId = $application->id;
        $userId = $application->user_id;
        $application->delete();

        audit('admin.archive.purged', 'HostApplication', [
            'application_id' => $appId,
            'user_id'        => $userId,
        ]);

        return response()->json(['message' => 'Archived application purged.']);
    }

    /**
     * GET /api/admin/audit-log
     */
    public function auditLog(): JsonResponse
    {
        $logs = AuditLog::with('user:id,name')
            ->orderByDesc('created_at')
            ->paginate(50);

        return response()->json($logs);
    }

    /**
     * GET /api/admin/reports?period=daily|weekly|monthly
     */
    public function reports(Request $request): JsonResponse
    {
        $period = $request->query('period', 'weekly');
        if (!in_array($period, ['daily', 'weekly', 'monthly'], true)) {
            $period = 'weekly';
        }

        $since = match ($period) {
            'daily' => now()->startOfDay(),
            'weekly' => now()->subDays(7)->startOfDay(),
            'monthly' => now()->subDays(30)->startOfDay(),
        };

        $metrics = [
            'access_requests' => [
                'label' => 'New Access Requests',
                'period_count' => AccessRequest::where('created_at', '>=', $since)->count(),
                'total_count' => AccessRequest::count(),
            ],
            'invitations_sent' => [
                'label' => 'Host Invitations Sent',
                'period_count' => Invitation::where('created_at', '>=', $since)->count(),
                'total_count' => Invitation::count(),
            ],
            'invitations_accepted' => [
                'label' => 'Invitations Accepted',
                'period_count' => Invitation::whereNotNull('accepted_at')->where('accepted_at', '>=', $since)->count(),
                'total_count' => Invitation::whereNotNull('accepted_at')->count(),
            ],
            'applications_submitted' => [
                'label' => 'Host Applications Submitted',
                'period_count' => HostApplication::whereNotNull('submitted_at')->where('submitted_at', '>=', $since)->count(),
                'total_count' => HostApplication::whereNotNull('submitted_at')->count(),
            ],
            'new_hosts' => [
                'label' => 'Approved / Active Hosts',
                'period_count' => User::where('role', 'host')->whereIn('access_level', ['approved', 'active'])->where('created_at', '>=', $since)->count(),
                'total_count' => User::where('role', 'host')->whereIn('access_level', ['approved', 'active'])->count(),
            ],
            'verified_documents' => [
                'label' => 'Verified Compliance Documents',
                'period_count' => ComplianceDocument::where('status', 'verified')->where('updated_at', '>=', $since)->count(),
                'total_count' => ComplianceDocument::where('status', 'verified')->count(),
            ],
            'calendar_confirmations' => [
                'label' => 'Host Calendar Confirmations',
                'period_count' => Property::whereNotNull('last_calendar_confirmed_at')->where('last_calendar_confirmed_at', '>=', $since)->count(),
                'total_count' => Property::whereNotNull('last_calendar_confirmed_at')->count(),
            ],
            'open_dates' => [
                'label' => 'Open Availability Dates (Upcoming)',
                'period_count' => AvailabilityDate::where('date', '>=', now()->toDateString())->where('status', 'open')->where('updated_at', '>=', $since)->count(),
                'total_count' => AvailabilityDate::where('date', '>=', now()->toDateString())->where('status', 'open')->count(),
            ],
            'contact_messages' => [
                'label' => 'Contact / Guest Enquiries',
                'period_count' => ContactMessage::where('created_at', '>=', $since)->count(),
                'total_count' => ContactMessage::count(),
            ],
        ];

        return response()->json([
            'period' => $period,
            'since' => $since->toIso8601String(),
            'generated_at' => now()->toIso8601String(),
            'metrics' => $metrics,
        ]);
    }

    /**
     * POST /api/admin/admins
     */
    public function createAdmin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $email = strtolower(trim($data['email']));
        $existing = User::where('email', $email)->first();

        if ($existing) {
            $msg = $existing->isStaff()
                ? 'This email is already registered as an admin.'
                : 'This email belongs to a host account. Use a separate email for admin access.';

            return response()->json(['message' => $msg], 422);
        }

        $admin = User::create([
            'name'         => trim($data['name']),
            'email'        => $email,
            'phone'        => !empty($data['phone']) ? trim($data['phone']) : null,
            'role'         => 'staff',
            'status'       => 'active',
            'access_level' => 'active',
        ]);

        audit('admin.staff.created', $admin, [
            'admin_id' => $admin->id,
            'email'    => $admin->email,
            'name'     => $admin->name,
        ]);

        return response()->json([
            'message' => 'Admin account created. They can sign in with a one-time code at /login.',
            'admin'   => [
                'id'            => $admin->id,
                'name'          => $admin->name,
                'email'         => $admin->email,
                'phone'         => $admin->phone,
                'status'        => $admin->status,
                'last_login_at' => null,
                'created_at'    => $admin->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * PUT /api/admin/admins/{id}/status
     */
    public function toggleAdminStatus(Request $request, int $id): JsonResponse
    {
        if ($request->user()->id === $id) {
            return response()->json([
                'message' => 'You cannot deactivate your own admin account.',
            ], 422);
        }

        $admin = User::where('role', 'staff')->findOrFail($id);
        $newStatus = $admin->status === 'active' ? 'suspended' : 'active';
        $admin->update(['status' => $newStatus]);

        audit('admin.staff.status_updated', $admin, [
            'admin_id' => $admin->id,
            'status'   => $newStatus,
        ]);

        return response()->json([
            'message' => $newStatus === 'active' ? 'Admin reactivated.' : 'Admin suspended.',
            'admin'   => [
                'id'     => $admin->id,
                'status' => $admin->status,
            ],
        ]);
    }
}
