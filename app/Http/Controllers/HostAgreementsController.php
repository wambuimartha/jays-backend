<?php

namespace App\Http\Controllers;

use App\Models\Agreement;
use App\Models\AgreementAcceptance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HostAgreementsController extends Controller
{
    /**
     * GET /api/host/agreements
     * List active agreements with current user's acceptance status.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $agreements = Agreement::where('is_active', true)->orderBy('id')->get();

        $acceptances = AgreementAcceptance::where('user_id', $user->id)
            ->whereIn('agreement_id', $agreements->pluck('id'))
            ->get()
            ->keyBy('agreement_id');

        $data = $agreements->map(function ($agreement) use ($acceptances) {
            $acceptance = $acceptances->get($agreement->id);
            return [
                'id' => $agreement->id,
                'title' => $agreement->title,
                'type' => $agreement->type,
                'version' => $agreement->version,
                'content' => $agreement->content,
                'accepted' => (bool) $acceptance,
                'accepted_at' => $acceptance?->accepted_at?->toIso8601String(),
                'accepted_name' => $acceptance?->full_name,
            ];
        });

        return response()->json([
            'agreements' => $data,
            'all_signed' => $acceptances->count() >= $agreements->count() && $agreements->count() > 0,
        ]);
    }

    /**
     * POST /api/host/agreements/{id}/accept
     * Record acceptance with full_name, IP, user-agent, timestamp.
     */
    public function accept(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $agreement = Agreement::where('is_active', true)->findOrFail($id);

        $request->validate([
            'full_name' => ['required', 'string', 'min:3', 'max:200'],
            'consent_statutory' => ['required', 'accepted'],
            'consent_host_partner' => ['required', 'accepted'],
        ]);

        $existing = AgreementAcceptance::where('user_id', $user->id)
            ->where('agreement_id', $agreement->id)
            ->first();

        if ($existing) {
            return response()->json(['message' => 'Already signed.', 'accepted_at' => $existing->accepted_at->toIso8601String()]);
        }

        $acceptance = AgreementAcceptance::create([
            'user_id' => $user->id,
            'agreement_id' => $agreement->id,
            'full_name' => $request->full_name,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'accepted_at' => now(),
        ]);

        audit('agreement_accepted', "Host accepted agreement: {$agreement->title}", [
            'agreement_id' => $agreement->id,
            'full_name' => $request->full_name,
        ]);

        if (!$user->whatsapp_opt_in) {
            $user->update(['whatsapp_opt_in' => true]);
        }

        $this->checkAndActivateHost($user);

        return response()->json([
            'message' => 'Agreement signed successfully.',
            'accepted_at' => $acceptance->accepted_at->toIso8601String(),
            'access_level' => $user->fresh()->access_level,
        ]);
    }

    /**
     * POST /api/host/agreements/accept-all
     * Sign all active agreements at once (matches Screen 09 declaration flow).
     */
    public function acceptAll(Request $request): JsonResponse
    {
        $user = $request->user();

        $request->validate([
            'full_name' => ['required', 'string', 'min:3', 'max:200'],
            'consent_statutory' => ['required', 'accepted'],
            'consent_host_partner' => ['required', 'accepted'],
        ]);

        $agreements = Agreement::where('is_active', true)->get();
        $now = now();

        foreach ($agreements as $agreement) {
            AgreementAcceptance::firstOrCreate(
                ['user_id' => $user->id, 'agreement_id' => $agreement->id],
                [
                    'full_name' => $request->full_name,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'accepted_at' => $now,
                ]
            );
        }

        audit('agreements_accepted_all', 'Host accepted all active agreements.', [
            'full_name' => $request->full_name,
            'count' => $agreements->count(),
        ]);

        if (!$user->whatsapp_opt_in) {
            $user->update(['whatsapp_opt_in' => true]);
        }

        $this->checkAndActivateHost($user);

        return response()->json([
            'message' => 'Agreements signed successfully.',
            'accepted_at' => $now->toIso8601String(),
            'access_level' => $user->fresh()->access_level,
        ]);
    }

    private function checkAndActivateHost($user): void
    {
        $activeIds = Agreement::where('is_active', true)->pluck('id');
        if ($activeIds->isEmpty()) {
            return;
        }

        $signedCount = AgreementAcceptance::where('user_id', $user->id)
            ->whereIn('agreement_id', $activeIds)
            ->count();

        if ($signedCount >= $activeIds->count() && $user->access_level === 'approved') {
            $user->update(['access_level' => 'active', 'status' => 'active']);
            if ($user->property) {
                $user->property->update(['status' => 'active']);
            }
            \App\Models\HostApplication::where('user_id', $user->id)
                ->where('status', 'awaiting_agreement')
                ->update(['status' => 'agreed']);
            audit('host_activated', 'Host activated after signing all agreements.', [
                'user_id' => $user->id,
            ]);
        }
    }
}
