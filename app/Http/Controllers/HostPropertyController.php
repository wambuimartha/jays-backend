<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Models\PropertyChangeRequest;
use App\Models\PropertyPhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class HostPropertyController extends Controller
{
    /**
     * GET /api/host/property
     * Return current property details and photos.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $property = $user->property;

        if (!$property) {
            return response()->json(['error' => 'No property found.'], 404);
        }

        $property->load(['photos', 'changeRequests' => fn ($q) => $q->orderByDesc('created_at')]);

        return response()->json([
            'property' => [
                'id' => $property->id,
                'name' => $property->name,
                'category' => $property->category,
                'property_type' => $property->property_type,
                'guest_access' => $property->guest_access,
                'city_neighbourhood' => $property->city_neighbourhood,
                'description' => $property->description,
                'bathrooms' => $property->bathrooms,
                'amenities' => $property->amenities ?? [],
                'safety_features' => $property->safety_features ?? [],
                'status' => $property->status,
            ],
            'photos' => $property->photos->map(fn ($p) => [
                'id' => $p->id,
                'path' => $p->path,
                'caption' => $p->caption,
                'order' => $p->order,
            ]),
            'change_requests' => $property->changeRequests->map(fn ($cr) => [
                'id' => $cr->id,
                'proposed_data' => $cr->proposed_data,
                'status' => $cr->status,
                'review_note' => $cr->review_note,
                'created_at' => $cr->created_at->format('j M'),
            ]),
        ]);
    }

    /**
     * POST /api/host/property/change-request
     * Submit a change request for admin review (single row with proposed_data JSON).
     */
    public function requestChange(Request $request): JsonResponse
    {
        $user = $request->user();
        $property = $user->property;

        if (!$property) {
            return response()->json(['error' => 'No property found.'], 404);
        }

        $data = $request->validate([
            'proposed' => ['required', 'array', 'min:1'],
            'proposed.name' => ['nullable', 'string', 'max:200'],
            'proposed.category' => ['nullable', 'string'],
            'proposed.property_type' => ['nullable', 'string', 'max:100'],
            'proposed.guest_access' => ['nullable', 'string'],
            'proposed.city_neighbourhood' => ['nullable', 'string', 'max:200'],
            'proposed.description' => ['nullable', 'string', 'max:2000'],
            'proposed.bathrooms' => ['nullable', 'integer', 'min:1', 'max:10'],
            'proposed.amenities' => ['nullable', 'array'],
            'proposed.safety_features' => ['nullable', 'array'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        // Filter out nulls
        $proposed = array_filter($data['proposed'], fn ($v) => $v !== null);

        if (isset($proposed['name'])) {
            $proposed['name'] = Property::ensureHomestaySuffix($proposed['name'], $user->name);
        }

        if (empty($proposed)) {
            return response()->json(['error' => 'No changes provided.'], 422);
        }

        PropertyChangeRequest::create([
            'property_id' => $property->id,
            'user_id' => $user->id,
            'proposed_data' => $proposed,
            'status' => 'pending',
        ]);

        audit('property_change_requested', "Host submitted property change request.", [
            'property_id' => $property->id,
        ]);

        return response()->json(['message' => 'Change request submitted for JAYS review.'], 201);
    }

    /**
     * POST /api/host/property/photos
     * Upload a property photo.
     */
    public function uploadPhoto(Request $request): JsonResponse
    {
        $user = $request->user();
        $property = $user->property;

        if (!$property) {
            return response()->json(['error' => 'No property found.'], 404);
        }

        $request->validate([
            'photo' => ['required', 'image', 'max:5120'],
            'caption' => ['nullable', 'string', 'max:200'],
        ]);

        $existing = PropertyPhoto::where('property_id', $property->id)->count();
        if ($existing >= 20) {
            return response()->json(['error' => 'Maximum 20 photos allowed.'], 422);
        }

        $path = $request->file('photo')->store('property-photos', 'private');
        $photo = PropertyPhoto::create([
            'property_id' => $property->id,
            'application_id' => null,
            'path' => $path,
            'caption' => $request->caption,
            'order' => $existing + 1,
        ]);

        return response()->json([
            'message' => 'Photo uploaded.',
            'photo' => ['id' => $photo->id, 'path' => $photo->path, 'caption' => $photo->caption, 'order' => $photo->order],
        ], 201);
    }

    /**
     * DELETE /api/host/property/photos/{id}
     */
    public function deletePhoto(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $property = $user->property;

        if (!$property) {
            return response()->json(['error' => 'No property found.'], 404);
        }

        $photo = PropertyPhoto::where('id', $id)->where('property_id', $property->id)->firstOrFail();
        Storage::disk('private')->delete($photo->path);
        $photo->delete();

        return response()->json(['message' => 'Photo deleted.']);
    }
}
