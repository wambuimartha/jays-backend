<?php

namespace App\Http\Controllers;

use App\Models\ApplicationEvaluation;
use App\Models\ApplicationReference;
use App\Models\HostApplication;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Models\VerificationStep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AdminEvaluationController extends Controller
{
    // PUT /api/admin/applications/{id}/evaluation
    public function updateEvaluation(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'score_a'          => ['required', 'integer', 'min:0', 'max:2'],
            'score_b'          => ['required', 'integer', 'min:0', 'max:5'],
            'score_c'          => ['required', 'integer', 'min:0', 'max:5'],
            'score_d'          => ['required', 'integer', 'min:0', 'max:5'],
            'score_e'          => ['required', 'integer', 'min:0', 'max:5'],
            'score_f'          => ['required', 'integer', 'min:0', 'max:3'],
            'score_g'          => ['required', 'integer', 'min:0', 'max:5'],
            'notes'            => ['nullable', 'string'],
            'suggested_outcome' => ['nullable', 'string'],
        ]);

        $application = HostApplication::findOrFail($id);

        $totalScore = $data['score_a'] + $data['score_b'] + $data['score_c']
            + $data['score_d'] + $data['score_e'] + $data['score_f'] + $data['score_g'];

        $suggestedOutcome = $data['suggested_outcome']
            ?? ApplicationEvaluation::calculateOutcome($totalScore);

        $evaluation = ApplicationEvaluation::updateOrCreate(
            ['application_id' => $id],
            [
                'evaluator_id'      => $request->user()->id,
                'score_a'           => $data['score_a'],
                'score_b'           => $data['score_b'],
                'score_c'           => $data['score_c'],
                'score_d'           => $data['score_d'],
                'score_e'           => $data['score_e'],
                'score_f'           => $data['score_f'],
                'score_g'           => $data['score_g'],
                'total_score'       => $totalScore,
                'suggested_outcome' => $suggestedOutcome,
                'notes'             => $data['notes'] ?? null,
            ]
        );

        audit('admin.evaluation.updated', $evaluation, [
            'application_id' => $id,
            'total_score'    => $totalScore,
            'suggested_outcome' => $suggestedOutcome,
        ]);

        return response()->json(['data' => $evaluation->fresh()]);
    }

    // POST /api/admin/applications/{id}/decision
    public function makeDecision(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'decision'                  => ['required', 'in:approved,conditional,deferred,rejected'],
            'decision_notes'            => ['nullable', 'string'],
            'conditions'                => ['nullable', 'required_if:decision,conditional', 'string'],
            'decision_override_reason'  => ['nullable', 'string'],
        ]);

        $application = HostApplication::with(['user', 'evaluation', 'references', 'verificationSteps'])->findOrFail($id);

        if (in_array($data['decision'], ['approved', 'conditional'], true)) {
            $confirmedRefs = $application->references->where('confirmed', true)->count();
            $alignmentDone = $application->verificationSteps->where('step', 'alignment_conversation')->where('completed', true)->isNotEmpty();
            $walkthroughDone = $application->verificationSteps->where('step', 'home_walkthrough')->where('completed', true)->isNotEmpty();

            if ($confirmedRefs < 1 || !$alignmentDone || !$walkthroughDone) {
                return response()->json([
                    'message' => 'Approve and Conditional decisions require at least 1 confirmed reference, alignment conversation, and home walkthrough.',
                ], 422);
            }
        }

        $existingEval = $application->evaluation;
        if ($existingEval && $existingEval->suggested_outcome) {
            $decisionToOutcome = [
                'approved'    => 'approve',
                'conditional' => 'conditional',
                'deferred'    => 'defer',
                'rejected'    => 'reject',
            ];
            $isPassingApprove = $data['decision'] === 'approved' && (int) ($existingEval->total_score ?? 0) >= 15;
            if (!$isPassingApprove
                && ($decisionToOutcome[$data['decision']] ?? null) !== $existingEval->suggested_outcome
                && empty(trim((string) ($data['decision_override_reason'] ?? '')))) {
                return response()->json([
                    'message' => 'A reason is required when overriding the suggested evaluation outcome.',
                ], 422);
            }
        }

        // Update or create evaluation with decision
        $evaluation = ApplicationEvaluation::updateOrCreate(
            ['application_id' => $id],
            [
                'evaluator_id'              => $request->user()->id,
                'decision'                  => $data['decision'],
                'decision_notes'            => $data['decision_notes'] ?? null,
                'conditions'                => $data['conditions'] ?? null,
                'decision_override_reason'  => $data['decision_override_reason'] ?? null,
                'decided_at'                => now(),
            ]
        );

        // Update application status based on decision
        $newStatus = match ($data['decision']) {
            'approved'    => 'awaiting_agreement',
            'conditional' => 'conditional',
            'deferred'    => 'deferred',
            'rejected'    => 'rejected',
        };

        $application->update(['status' => $newStatus]);

        // On approval: update user access_level and create property if none
        if ($data['decision'] === 'approved' && $application->user) {
            $application->user->update(['access_level' => 'approved']);

            $existingProperty = Property::where('user_id', $application->user_id)->first();
            if (!$existingProperty) {
                $answers = is_array($application->answers)
                    ? $application->answers
                    : (json_decode($application->answers, true) ?? []);

                $propertyName = Property::ensureHomestaySuffix(
                    $answers['property_name'] ?? null,
                    $answers['host_names'] ?? $application->user?->name
                );

                Property::create([
                    'user_id' => $application->user_id,
                    'name'    => $propertyName,
                    'status'  => 'pending',
                ]);
            }
        }

        audit('admin.application.decision', $application, [
            'decision'   => $data['decision'],
            'new_status' => $newStatus,
        ]);

        return response()->json([
            'data' => $application->fresh(['evaluation']),
        ]);
    }

    // PUT /api/admin/applications/{id}/verification/{step}
    public function updateVerification(Request $request, int $id, string $step): JsonResponse
    {
        $data = $request->validate([
            'completed' => ['required', 'boolean'],
            'notes'     => ['nullable', 'string'],
        ]);

        $application = HostApplication::findOrFail($id);

        $verificationStep = VerificationStep::updateOrCreate(
            ['application_id' => $id, 'step' => $step],
            [
                'completed'    => $data['completed'],
                'notes'        => $data['notes'] ?? null,
                'completed_by' => $data['completed'] ? $request->user()->id : null,
                'completed_at' => $data['completed'] ? now() : null,
            ]
        );

        // If completing a step and application is still 'submitted', move to 'in_verification'
        if ($data['completed'] && $application->status === 'submitted') {
            $application->update(['status' => 'in_verification']);
        }

        audit('admin.verification.step_updated', $verificationStep, [
            'application_id' => $id,
            'step'           => $step,
            'completed'      => $data['completed'],
        ]);

        return response()->json(['data' => $verificationStep->fresh()]);
    }

    // PUT /api/admin/references/{refId}/confirm
    public function confirmReference(Request $request, int $refId): JsonResponse
    {
        $data = $request->validate([
            'confirmed' => ['required', 'boolean'],
            'notes'     => ['nullable', 'string'],
        ]);

        $reference = ApplicationReference::findOrFail($refId);
        $reference->update([
            'confirmed'    => $data['confirmed'],
            'notes'        => $data['notes'] ?? $reference->notes,
            'confirmed_at' => $data['confirmed'] ? now() : null,
        ]);

        audit('admin.reference.confirmed', $reference, [
            'confirmed' => $data['confirmed'],
        ]);

        return response()->json(['data' => $reference->fresh()]);
    }

    // GET /api/admin/photos/{photoId}
    public function viewApplicationPhoto(Request $request, int $photoId): mixed
    {
        $photo = PropertyPhoto::findOrFail($photoId);

        $fullPath = Storage::disk('private')->path($photo->path);

        if (!file_exists($fullPath)) {
            abort(404, 'Photo not found.');
        }

        return response()->file($fullPath);
    }
}
