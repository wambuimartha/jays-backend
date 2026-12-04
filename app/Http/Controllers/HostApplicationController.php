<?php

namespace App\Http\Controllers;

use App\Models\ApplicationReference;
use App\Models\HostApplication;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Models\VerificationStep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class HostApplicationController extends Controller
{
    /**
     * GET /api/host/application
     * Return current application, verification steps, references.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $application = $user->application;

        if (!$application) {
            return response()->json(['error' => 'No application found.'], 404);
        }

        $application->load(['verificationSteps', 'references', 'evaluation']);

        // Gather application photos
        $photos = PropertyPhoto::where('application_id', $application->id)
            ->orderBy('order')
            ->get(['id', 'path', 'caption', 'order']);

        return response()->json([
            'application' => [
                'id' => $application->id,
                'status' => $application->status,
                'answers' => $application->answers ?? [],
                'submitted_at' => $application->submitted_at?->toIso8601String(),
                'created_at' => $application->created_at->toIso8601String(),
            ],
            'photos' => $photos,
            'verification_steps' => $application->verificationSteps->map(fn ($s) => [
                'id' => $s->id,
                'step_name' => $s->step_name,
                'status' => $s->status,
                'completed_at' => $s->completed_at?->toIso8601String(),
                'notes' => $s->notes,
            ]),
            'references' => $application->references->map(fn ($r) => [
                'id' => $r->id,
                'referee_name' => $r->referee_name,
                'relationship' => $r->relationship,
                'contact' => $r->contact,
                'confirmed' => $r->confirmed,
                'confirmed_at' => $r->confirmed_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * PUT /api/host/application
     * Save draft answers.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $application = $user->application;

        if (!$application) {
            return response()->json(['error' => 'No application found.'], 404);
        }

        if (!in_array($application->status, ['draft'])) {
            return response()->json(['error' => 'Application has been submitted and cannot be edited.'], 422);
        }

        $data = $request->validate([
            'answers' => ['required', 'array'],
        ]);

        $application->update(['answers' => $data['answers']]);

        audit('application_draft_saved', "Application draft saved.", ['application_id' => $application->id]);

        return response()->json([
            'message' => 'Draft saved.',
            'answers' => $application->fresh()->answers,
        ]);
    }

    /**
     * POST /api/host/application/submit
     * Submit the application (transitions to submitted).
     */
    public function submit(Request $request): JsonResponse
    {
        $user = $request->user();
        $application = $user->application;

        if (!$application) {
            return response()->json(['error' => 'No application found.'], 404);
        }

        if ($application->status !== 'draft') {
            return response()->json(['error' => 'Application is already submitted.'], 422);
        }

        $request->validate([
            'answers' => ['required', 'array'],
            'consent_information_true' => ['required', 'accepted'],
            'consent_referee_contact' => ['required', 'accepted'],
            'consent_alignment_conversation' => ['required', 'accepted'],
            'consent_privacy' => ['required', 'accepted'],
        ]);

        // Save final answers
        $application->update([
            'answers' => $request->answers,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        if (!$user->whatsapp_opt_in) {
            $user->update(['whatsapp_opt_in' => true]);
        }

        // Sync application answers into the host's Property record
        $answers = $request->answers ?? [];
        $categoryRaw = strtolower((string) ($answers['category'] ?? 'home_stay'));
        $category = str_replace(['-', ' '], '_', $categoryRaw);
        if (!in_array($category, ['home_stay', 'farm_stay', 'guest_house'], true)) {
            $category = 'home_stay';
        }
        $hostNames = trim((string) ($answers['host_names'] ?? $user->name ?? 'Host'));
        $rawPropertyName = trim((string) ($answers['property_name'] ?? ''));
        $propertyName = Property::ensureHomestaySuffix($rawPropertyName, $hostNames);
        Property::updateOrCreate(
            ['user_id' => $user->id],
            [
                'name' => $propertyName,
                'category' => $category,
                'property_type' => $answers['property_type'] ?? 'Private room',
                'guest_access' => $answers['guest_access'] ?? 'Private room',
                'city_neighbourhood' => $answers['location'] ?? null,
                'description' => $answers['guest_space_description'] ?? null,
                'amenities' => $answers['amenities'] ?? [],
                'safety_features' => !empty($answers['clean_and_safe']) ? [$answers['clean_and_safe']] : [],
            ]
        );

        // Sync references from answers
        $refs = $request->input('answers.references', []);
        if (!empty($refs)) {
            ApplicationReference::where('application_id', $application->id)->delete();
            foreach ($refs as $ref) {
                ApplicationReference::create([
                    'application_id' => $application->id,
                    'referee_name' => $ref['referee_name'] ?? '',
                    'relationship' => $ref['relationship'] ?? null,
                    'contact' => $ref['contact'] ?? null,
                ]);
            }
        }

        // Create default verification steps
        $defaultSteps = [
            'alignment_conversation',
            'home_walkthrough',
            'agreement_completed',
        ];
        foreach ($defaultSteps as $stepName) {
            VerificationStep::firstOrCreate([
                'application_id' => $application->id,
                'step' => $stepName,
            ], ['completed' => false]);
        }

        audit('application_submitted', "Host application submitted.", ['application_id' => $application->id]);

        return response()->json(['message' => 'Application submitted successfully.', 'status' => 'submitted']);
    }

    /**
     * POST /api/host/application/photos
     * Upload application photos (up to 10).
     */
    public function uploadPhoto(Request $request): JsonResponse
    {
        $user = $request->user();
        $application = $user->application;

        if (!$application) {
            return response()->json(['error' => 'No application found.'], 404);
        }

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:15360'], // 15 MB
            'caption' => ['nullable', 'string', 'max:200'],
        ]);

        $existing = PropertyPhoto::where('application_id', $application->id)->count();
        if ($existing >= 10) {
            return response()->json(['error' => 'Maximum 10 photos allowed.'], 422);
        }

        $path = $request->file('photo')->store('application-photos', 'private');
        $photo = PropertyPhoto::create([
            'application_id' => $application->id,
            'property_id' => null,
            'path' => $path,
            'caption' => $request->caption,
            'order' => $existing + 1,
        ]);

        return response()->json([
            'message' => 'Photo uploaded.',
            'photo' => [
                'id' => $photo->id,
                'path' => $photo->path,
                'caption' => $photo->caption,
                'order' => $photo->order,
            ],
        ], 201);
    }

    /**
     * GET /api/host/photos/{id}
     */
    public function viewPhoto(Request $request, int $id)
    {
        $user = $request->user();
        $photo = PropertyPhoto::findOrFail($id);

        $ownsApplication = $photo->application_id && $user->application?->id === $photo->application_id;
        $ownsProperty = $photo->property_id && $user->property?->id === $photo->property_id;

        if (!$user->isStaff() && !$ownsApplication && !$ownsProperty) {
            abort(403);
        }

        if (!Storage::disk('private')->exists($photo->path)) {
            abort(404);
        }

        return response()->file(Storage::disk('private')->path($photo->path));
    }

    /**
     * DELETE /api/host/application/photos/{id}
     * Delete a pending application photo.
     */
    public function deletePhoto(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $application = $user->application;

        if (!$application) {
            return response()->json(['error' => 'No application found.'], 404);
        }

        $photo = PropertyPhoto::where('id', $id)
            ->where('application_id', $application->id)
            ->firstOrFail();

        Storage::disk('private')->delete($photo->path);
        $photo->delete();

        return response()->json(['message' => 'Photo deleted.']);
    }
}
