<?php

use App\Http\Controllers\AdminApplicationsController;
use App\Http\Controllers\AdminChangesController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminEvaluationController;
use App\Http\Controllers\AdminHostsController;
use App\Http\Controllers\AdminRequestsController;
use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\AdminWhatsAppController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HostApplicationController;
use App\Http\Controllers\HostAgreementsController;
use App\Http\Controllers\HostAvailabilityController;
use App\Http\Controllers\HostDashboardController;
use App\Http\Controllers\HostDocumentsController;
use App\Http\Controllers\HostPropertyController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\MetaController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;

// Public metadata & submissions
Route::get('/meta/property-types', [MetaController::class, 'propertyTypes']);
Route::post('/access-requests', [PublicController::class, 'submitAccessRequest']);
Route::post('/contact', [PublicController::class, 'submitContact']);

// Auth & OTP routes
Route::prefix('auth')->group(function () {
    Route::post('/otp/request', [AuthController::class, 'requestOtp']);
    Route::post('/otp/verify', [AuthController::class, 'verifyOtp']);
    Route::post('/password/login', [AuthController::class, 'loginWithPassword']);
});

// Join flow
Route::prefix('join')->group(function () {
    Route::get('/invitation', [JoinController::class, 'showInvitation']);
    Route::post('/otp/request', [JoinController::class, 'requestOtp']);
    Route::post('/verify', [JoinController::class, 'verifyAndJoin']);
});

// Authenticated session & password management
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::put('/me/profile', [AuthController::class, 'updateProfile']);
    Route::post('/me/password/otp', [AuthController::class, 'requestPasswordOtp']);
    Route::put('/me/password', [AuthController::class, 'updatePassword']);
    Route::delete('/me/password', [AuthController::class, 'removePassword']);

    // ── HOST PORTAL ──────────────────────────────────────────────────────────
    Route::prefix('host')->group(function () {
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        // Application (accessible to applicants before approval)
        Route::get('/application', [HostApplicationController::class, 'show']);
        Route::put('/application', [HostApplicationController::class, 'update']);
        Route::post('/application/submit', [HostApplicationController::class, 'submit']);
        Route::post('/application/photos', [HostApplicationController::class, 'uploadPhoto']);
        Route::delete('/application/photos/{id}', [HostApplicationController::class, 'deletePhoto']);
        Route::get('/photos/{id}', [HostApplicationController::class, 'viewPhoto']);

        // Approved host routes (access_level = approved | active)
        Route::middleware('host.approved')->group(function () {
            Route::get('/dashboard', [HostDashboardController::class, 'index']);

            // Agreements
            Route::get('/agreements', [HostAgreementsController::class, 'index']);
            Route::post('/agreements/accept-all', [HostAgreementsController::class, 'acceptAll']);
            Route::post('/agreements/{id}/accept', [HostAgreementsController::class, 'accept']);

            // Compliance documents
            Route::get('/documents', [HostDocumentsController::class, 'index']);
            Route::post('/documents', [HostDocumentsController::class, 'store']);
            Route::get('/documents/{id}/view', [HostDocumentsController::class, 'view']);
            Route::delete('/documents/{id}', [HostDocumentsController::class, 'destroy']);
        });

        // Active host routes (access_level = active & status = active)
        Route::middleware('host.active')->group(function () {
            Route::get('/property', [HostPropertyController::class, 'show']);
            Route::post('/property/change-request', [HostPropertyController::class, 'requestChange']);
            Route::post('/property/photos', [HostPropertyController::class, 'uploadPhoto']);
            Route::delete('/property/photos/{id}', [HostPropertyController::class, 'deletePhoto']);

            Route::get('/availability', [HostAvailabilityController::class, 'index']);
            Route::post('/availability', [HostAvailabilityController::class, 'store']);
            Route::post('/availability/confirm-calendar', [HostAvailabilityController::class, 'confirm']);
        });
    });

    // ── ADMIN PORTAL (staff only) ────────────────────────────────────────────
    Route::prefix('admin')->middleware('staff')->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index']);

        Route::get('/requests', [AdminRequestsController::class, 'index']);
        Route::get('/invitations', [AdminRequestsController::class, 'invitations']);
        Route::post('/invitations/direct', [AdminRequestsController::class, 'directInvite']);
        Route::post('/requests/{id}/invite', [AdminRequestsController::class, 'invite']);
        Route::post('/requests/{id}/decline', [AdminRequestsController::class, 'decline']);
        Route::post('/requests/{id}/archive', [AdminRequestsController::class, 'archive']);
        Route::post('/invitations/{id}/resend', [AdminRequestsController::class, 'resend']);
        Route::post('/invitations/{id}/revoke', [AdminRequestsController::class, 'revoke']);

        Route::get('/applications', [AdminApplicationsController::class, 'index']);
        Route::get('/applications/{id}', [AdminApplicationsController::class, 'show']);
        Route::get('/photos/{photoId}', [AdminEvaluationController::class, 'viewApplicationPhoto']);
        Route::put('/applications/{id}/evaluation', [AdminEvaluationController::class, 'updateEvaluation']);
        Route::post('/applications/{id}/decision', [AdminEvaluationController::class, 'makeDecision']);
        Route::put('/applications/{id}/verification/{step}', [AdminEvaluationController::class, 'updateVerification']);
        Route::put('/references/{refId}/confirm', [AdminEvaluationController::class, 'confirmReference']);

        Route::get('/hosts', [AdminHostsController::class, 'index']);
        Route::get('/hosts/{id}', [AdminHostsController::class, 'show']);
        Route::post('/hosts/{id}/photos', [AdminHostsController::class, 'uploadPhoto']);
        Route::post('/photos/{photoId}/verify-to-property', [AdminHostsController::class, 'promotePhoto']);
        Route::delete('/photos/{photoId}', [AdminHostsController::class, 'deletePhoto']);
        Route::post('/hosts/{id}/enforce', [AdminHostsController::class, 'enforce']);
        Route::post('/hosts/{host}/whatsapp-nudge', [AdminWhatsAppController::class, 'nudgeHost'])
            ->middleware('throttle:10,1');

        Route::get('/changes', [AdminChangesController::class, 'index']);
        Route::get('/calendars/{propertyId}', [AdminChangesController::class, 'showCalendar']);
        Route::post('/changes/{id}/approve', [AdminChangesController::class, 'approveChange']);
        Route::post('/changes/{id}/reject', [AdminChangesController::class, 'rejectChange']);
        Route::post('/calendars/block', [AdminChangesController::class, 'blockDates']);
        Route::get('/documents/{docId}/view', [AdminChangesController::class, 'viewDocument']);
        Route::put('/documents/{docId}/review', [AdminChangesController::class, 'reviewDocument']);

        Route::get('/reports', [AdminSettingsController::class, 'reports']);
        Route::get('/settings', [AdminSettingsController::class, 'index']);
        Route::put('/settings', [AdminSettingsController::class, 'update']);
        Route::get('/settings/whatsapp-template', [AdminWhatsAppController::class, 'getTemplate']);
        Route::put('/settings/whatsapp-template', [AdminWhatsAppController::class, 'updateTemplate']);
        Route::post('/agreements/{id}/new-version', [AdminSettingsController::class, 'publishAgreementVersion']);
        Route::put('/templates/{id}', [AdminSettingsController::class, 'updateTemplate']);
        Route::get('/audit-log', [AdminSettingsController::class, 'auditLog']);
        Route::delete('/archive/{id}', [AdminSettingsController::class, 'purgeArchive']);
        Route::post('/admins', [AdminSettingsController::class, 'createAdmin']);
        Route::put('/admins/{id}/status', [AdminSettingsController::class, 'toggleAdminStatus']);
    });
});
