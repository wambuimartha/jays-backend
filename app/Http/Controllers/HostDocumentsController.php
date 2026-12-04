<?php

namespace App\Http\Controllers;

use App\Models\ComplianceDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class HostDocumentsController extends Controller
{
    /**
     * GET /api/host/documents
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $documents = ComplianceDocument::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'documents' => $documents->map(fn ($d) => [
                'id' => $d->id,
                'document_type' => $d->type,
                'filename' => $d->file_name,
                'status' => $d->status,
                'admin_note' => $d->admin_feedback,
                'expires_at' => $d->expires_at?->toDateString(),
                'uploaded_at' => $d->created_at->format('j M'),
            ]),
        ]);
    }

    /**
     * POST /api/host/documents
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'document_type' => ['required', 'in:licence,tax_records,insurance,safety,id_passport'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $path = $request->file('file')->store('compliance-documents', 'private');

        $doc = ComplianceDocument::create([
            'user_id' => $user->id,
            'type' => $data['document_type'],
            'file_name' => $request->file('file')->getClientOriginalName(),
            'file_path' => $path,
            'status' => 'pending_review',
            'expires_at' => $data['expires_at'] ?? null,
        ]);

        audit('document_uploaded', "Host uploaded document: {$data['document_type']}.", [
            'document_id' => $doc->id,
        ]);

        return response()->json([
            'message' => 'Document uploaded for review.',
            'document' => [
                'id' => $doc->id,
                'document_type' => $doc->type,
                'filename' => $doc->file_name,
                'status' => $doc->status,
                'expires_at' => $doc->expires_at?->toDateString(),
                'uploaded_at' => $doc->created_at->format('j M'),
            ],
        ], 201);
    }

    /**
     * GET /api/host/documents/{id}/view
     */
    public function view(Request $request, int $id)
    {
        $user = $request->user();
        $doc = ComplianceDocument::findOrFail($id);

        if (!$user->isStaff() && $doc->user_id !== $user->id) {
            abort(403);
        }

        if (!Storage::disk('private')->exists($doc->file_path)) {
            abort(404);
        }

        return response()->file(Storage::disk('private')->path($doc->file_path), [
            'Content-Disposition' => 'inline; filename="' . $doc->file_name . '"',
        ]);
    }

    /**
     * DELETE /api/host/documents/{id}
     * Delete a pending document only.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $doc = ComplianceDocument::where('id', $id)->where('user_id', $user->id)->firstOrFail();

        if ($doc->status !== 'pending_review') {
            return response()->json(['error' => 'Only pending documents can be deleted.'], 422);
        }

        Storage::disk('private')->delete($doc->file_path);
        $doc->delete();

        return response()->json(['message' => 'Document deleted.']);
    }
}
