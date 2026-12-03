<?php

namespace App\Http\Controllers;

use App\Mail\AccessRequestDeclinedMail;
use App\Mail\HostInvitationMail;
use App\Models\AccessRequest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AdminRequestsController extends Controller
{
    // GET /api/admin/requests
    public function index(Request $request): JsonResponse
    {
        $query = AccessRequest::with(['invitations' => function ($q) {
            $q->latest()->limit(1);
        }]);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $emails = $query->pluck('email')->map(fn ($e) => strtolower(trim((string) $e)))->filter()->unique()->all();
        $usersByEmail = User::whereIn('email', $emails)->pluck('id', 'email');

        $requests = $query->orderByDesc('created_at')->get()->map(function ($ar) use ($usersByEmail) {
            $data = $ar->toArray();
            $data['latest_invitation'] = $ar->invitations->first();
            $data['host_id'] = $usersByEmail[strtolower(trim((string) $ar->email))] ?? null;
            unset($data['invitations']);
            return $data;
        });

        return response()->json(['data' => $requests]);
    }

    // GET /api/admin/invitations
    public function invitations(Request $request): JsonResponse
    {
        $invitations = Invitation::with('accessRequest')
            ->orderByDesc('created_at')
            ->get();

        $emails = $invitations->pluck('email')->map(fn ($e) => strtolower(trim((string) $e)))->filter()->unique()->all();
        $usersByEmail = User::whereIn('email', $emails)->pluck('id', 'email');

        $mapped = $invitations->map(function ($inv) use ($usersByEmail) {
            $row = $inv->toArray();
            $row['host_id'] = $usersByEmail[strtolower(trim((string) $inv->email))] ?? null;
            return $row;
        });

        return response()->json(['data' => $mapped]);
    }

    // POST /api/admin/invitations/direct  — invite someone who never submitted a request
    public function directInvite(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'            => ['nullable', 'string', 'max:255'],
            'email'           => ['required', 'email', 'max:255'],
            'phone'           => ['nullable', 'string', 'max:50'],
            'personal_note'   => ['nullable', 'string', 'max:2000'],
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
        ]);

        $rawToken  = Str::random(64);
        $tokenHash = hash('sha256', $rawToken);
        $name      = trim($data['name'] ?? '') ?: 'Host Partner';
        $email     = strtolower(trim($data['email']));

        $invitation = Invitation::create([
            'access_request_id' => null,
            'name'              => $name,
            'email'             => $email,
            'phone'             => $data['phone'] ?? null,
            'personal_note'     => $data['personal_note'] ?? null,
            'token_hash'        => $tokenHash,
            'status'            => 'sent',
            'expires_at'        => now()->addDays(30),
            'invited_by'        => $request->user()->id,
            'last_sent_at'      => now(),
        ]);

        $hostUser = User::where('email', $email)->first();
        if (!$hostUser && !empty($data['whatsapp_opt_in']) && !empty($data['phone'])) {
            $hostUser = User::create([
                'name'            => $name,
                'email'           => $email,
                'phone'           => $data['phone'],
                'whatsapp_opt_in' => true,
                'role'            => 'host',
                'status'          => 'active',
                'access_level'    => 'applicant',
            ]);
        } elseif ($hostUser && !empty($data['whatsapp_opt_in'])) {
            $hostUser->update([
                'phone'           => $hostUser->phone ?: ($data['phone'] ?? null),
                'whatsapp_opt_in' => true,
            ]);
        }

        $this->queueInvitationEmail($invitation, $rawToken, $request->user()->name);

        audit('admin.invitation.direct', $invitation, [
            'email' => $invitation->email,
            'name'  => $invitation->name,
        ]);

        return response()->json([
            'data'    => $invitation->fresh(),
            'host_id' => $hostUser?->id,
        ], 201);
    }

    // POST /api/admin/requests/{id}/invite
    public function invite(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'personal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $accessRequest = AccessRequest::findOrFail($id);

        $rawToken  = Str::random(64);
        $tokenHash = hash('sha256', $rawToken);

        $invitation = Invitation::create([
            'access_request_id' => $accessRequest->id,
            'name'              => $accessRequest->name,
            'email'             => $accessRequest->email,
            'phone'             => $accessRequest->phone,
            'personal_note'     => $request->input('personal_note'),
            'token_hash'        => $tokenHash,
            'status'            => 'sent',
            'expires_at'        => now()->addDays(30),
            'invited_by'        => $request->user()->id,
            'last_sent_at'      => now(),
        ]);

        $accessRequest->update(['status' => 'invited']);

        $this->queueInvitationEmail($invitation, $rawToken, $request->user()->name);

        audit('admin.request.invited', $accessRequest, [
            'invitation_id' => $invitation->id,
            'email'         => $accessRequest->email,
        ]);

        return response()->json(['data' => $invitation->fresh()], 201);
    }

    // POST /api/admin/requests/{id}/decline
    public function decline(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ], [
            'reason.required' => 'Please provide a reason for declining this request.',
            'reason.min' => 'Please provide a clear reason (at least 3 characters).',
        ]);

        $reason = trim($validated['reason']);

        $accessRequest = AccessRequest::findOrFail($id);
        $accessRequest->update([
            'status'          => 'declined',
            'declined_reason' => $reason,
        ]);

        if (!empty($accessRequest->email)) {
            Mail::to($accessRequest->email)->queue(new AccessRequestDeclinedMail(
                recipientName: $accessRequest->name,
                reason: $reason,
            ));
        }

        audit('admin.request.declined', $accessRequest, [
            'reason' => $reason,
        ]);

        return response()->json(['data' => $accessRequest->fresh()]);
    }

    // POST /api/admin/requests/{id}/archive
    public function archive(Request $request, int $id): JsonResponse
    {
        $accessRequest = AccessRequest::findOrFail($id);
        $accessRequest->update(['status' => 'archived']);

        audit('admin.request.archived', $accessRequest);

        return response()->json(['data' => $accessRequest->fresh()]);
    }

    // POST /api/admin/invitations/{id}/resend
    public function resend(Request $request, int $id): JsonResponse
    {
        $invitation = Invitation::findOrFail($id);

        // Rotate token on resend
        $rawToken  = Str::random(64);
        $tokenHash = hash('sha256', $rawToken);

        $invitation->update([
            'token_hash'   => $tokenHash,
            'last_sent_at' => now(),
            'expires_at'   => now()->addDays(30),
            'status'       => 'sent',
        ]);

        $this->queueInvitationEmail($invitation, $rawToken, $request->user()->name);

        audit('admin.invitation.resent', $invitation, [
            'email' => $invitation->email,
        ]);

        return response()->json(['data' => $invitation->fresh()]);
    }

    private function queueInvitationEmail(Invitation $invitation, string $rawToken, ?string $inviterName): void
    {
        $frontendUrl = rtrim((string) config('jays.frontend_url'), '/');
        $inviteUrl   = $frontendUrl . '/join?token=' . $rawToken;

        Mail::to($invitation->email)->queue(new HostInvitationMail(
            recipientName: $invitation->name,
            inviteUrl:     $inviteUrl,
            personalNote:  $invitation->personal_note,
            inviterName:   $inviterName ?? 'The JAYS Team',
        ));
    }

    // POST /api/admin/invitations/{id}/revoke
    public function revoke(Request $request, int $id): JsonResponse
    {
        $invitation = Invitation::findOrFail($id);
        $invitation->update(['status' => 'revoked']);

        audit('admin.invitation.revoked', $invitation, [
            'email' => $invitation->email,
        ]);

        return response()->json(['data' => $invitation->fresh()]);
    }
}
