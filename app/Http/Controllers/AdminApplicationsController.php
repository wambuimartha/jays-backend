<?php

namespace App\Http\Controllers;

use App\Models\HostApplication;
use App\Models\PropertyPhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminApplicationsController extends Controller
{
    // GET /api/admin/applications
    public function index(Request $request): JsonResponse
    {
        $applications = HostApplication::with([
            'user:id,name,email,access_level',
            'evaluation:application_id,total_score,suggested_outcome,decision',
        ])->orderByDesc('submitted_at')->get();

        $grouped = $applications->groupBy(function ($app) {
            if ($app->status === 'awaiting_agreement' && $app->user?->access_level === 'active') {
                return 'agreed';
            }
            return $app->status;
        })->map(function ($group) {
            return $group->map(function ($app) {
                $answers = is_array($app->answers) ? $app->answers : (json_decode($app->answers, true) ?? []);
                return [
                    'id'           => $app->id,
                    'user_id'      => $app->user_id,
                    'status'       => $app->status,
                    'submitted_at' => $app->submitted_at,
                    'user'         => $app->user ? [
                        'id'    => $app->user->id,
                        'name'  => $app->user->name,
                        'email' => $app->user->email,
                        'city'  => $answers['location'] ?? $answers['city_neighbourhood'] ?? null,
                    ] : null,
                    'evaluation'   => $app->evaluation ? [
                        'total_score'       => $app->evaluation->total_score,
                        'suggested_outcome' => $app->evaluation->suggested_outcome,
                        'decision'          => $app->evaluation->decision,
                    ] : null,
                ];
            })->values();
        });

        return response()->json(['data' => $grouped]);
    }

    // GET /api/admin/applications/{id}
    public function show(Request $request, int $id): JsonResponse
    {
        $application = HostApplication::with([
            'user:id,name,email,phone,role,status,access_level',
            'evaluation',
            'references',
            'verificationSteps',
        ])->findOrFail($id);

        // Photos — both application photos and any linked property photos
        $photos = PropertyPhoto::where('application_id', $application->id)
            ->get()
            ->map(fn($photo) => [
                'id'   => $photo->id,
                'path' => url("/api/admin/photos/{$photo->id}"),
            ]);

        return response()->json([
            'data' => [
                'id'                 => $application->id,
                'status'             => $application->status,
                'submitted_at'       => $application->submitted_at,
                'retention_until'    => $application->retention_until,
                'answers'            => $application->answers,
                'user'               => $application->user,
                'photos'             => $photos,
                'references'         => $application->references,
                'evaluation'         => $application->evaluation,
                'verification_steps' => $application->verificationSteps,
            ],
        ]);
    }
}
