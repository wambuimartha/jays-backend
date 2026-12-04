<?php

namespace App\Http\Controllers;

use App\Models\Agreement;
use App\Models\AgreementAcceptance;
use App\Models\AvailabilityDate;
use App\Models\ComplianceDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HostDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $property = $user->property;
        $application = $user->application;

        // Agreements calculation
        $activeAgreements = Agreement::where('is_active', true)->get();
        $signedCount = AgreementAcceptance::where('user_id', $user->id)
            ->whereIn('agreement_id', $activeAgreements->pluck('id'))
            ->count();
        $totalAgreements = $activeAgreements->count();

        // Documents calculation
        $documents = ComplianceDocument::where('user_id', $user->id)->get();
        $verifiedDocs = $documents->where('status', 'verified')->count();

        // Availability calculation
        $openDatesNext30Days = 0;
        $isCalendarStale = true;
        if ($property) {
            $today = now()->toDateString();
            $in30Days = now()->addDays(30)->toDateString();
            $openDatesNext30Days = AvailabilityDate::where('property_id', $property->id)
                ->whereBetween('date', [$today, $in30Days])
                ->where('status', 'open')
                ->count();

            $staleDays = (int) setting('calendar_stale_days', 14);
            $isCalendarStale = $property->isCalendarStale($staleDays);
        }

        // Stepper stage
        $stage = 'application';
        if ($user->access_level === 'active' && $user->status === 'active') {
            $stage = 'activated';
        } elseif ($signedCount >= $totalAgreements && $totalAgreements > 0) {
            $stage = 'agreement_done';
        } elseif ($user->access_level === 'approved') {
            $stage = 'agreement';
        } elseif ($application && $application->status === 'in_verification') {
            $stage = 'verification';
        } elseif ($application && $application->status === 'submitted') {
            $stage = 'submitted';
        }

        return response()->json([
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
                'access_level' => $user->access_level,
                'status' => $user->status,
            ],
            'stage' => $stage,
            'agreements' => [
                'total' => $totalAgreements,
                'signed' => $signedCount,
                'all_signed' => $signedCount >= $totalAgreements && $totalAgreements > 0,
            ],
            'documents' => [
                'total_uploaded' => $documents->count(),
                'verified' => $verifiedDocs,
                'required' => 5,
            ],
            'property' => $property ? [
                'id' => $property->id,
                'name' => $property->name,
                'category' => $property->category,
                'property_type' => $property->property_type,
                'guest_access' => $property->guest_access,
                'status' => $property->status,
                'last_calendar_confirmed_at' => $property->last_calendar_confirmed_at?->toIso8601String(),
                'is_calendar_stale' => $isCalendarStale,
            ] : null,
            'availability' => [
                'open_dates_next_30_days' => $openDatesNext30Days,
                'is_stale' => $isCalendarStale,
            ],
            'guest_features_enabled' => (bool) setting('guest_features_enabled', false),
        ]);
    }
}
