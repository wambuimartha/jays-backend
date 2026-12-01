<?php

namespace App\Http\Controllers;

use App\Mail\AccessRequestReceivedMail;
use App\Mail\StaffNotificationMail;
use App\Models\AccessRequest;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

class PublicController extends Controller
{
    public function submitAccessRequest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'city_neighbourhood' => ['required', 'string', 'max:255'],
            'referee_name' => ['required', 'string', 'max:255'],
            'referee_relationship' => ['required', 'string', 'max:255'],
            'referee_contact' => ['required', 'string', 'max:255'],
            'referee_church' => ['nullable', 'string', 'max:255'],
            'line_about_you' => ['nullable', 'string', 'max:1000'],
            'consent_given' => ['required', 'accepted'],
        ]);

        $accessRequest = AccessRequest::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => trim($validated['phone']),
            'city_neighbourhood' => trim($validated['city_neighbourhood']),
            'referee_name' => trim($validated['referee_name']),
            'referee_relationship' => trim($validated['referee_relationship']),
            'referee_contact' => trim($validated['referee_contact']),
            'referee_church' => $validated['referee_church'] ? trim($validated['referee_church']) : null,
            'line_about_you' => $validated['line_about_you'] ? trim($validated['line_about_you']) : null,
            'consent_given' => true,
            'status' => 'new',
        ]);

        audit('access_request_submitted', $accessRequest, [
            'email' => $accessRequest->email,
            'name' => $accessRequest->name,
            'city' => $accessRequest->city_neighbourhood,
        ]);

        // Send acknowledgement email to applicant
        Mail::to($accessRequest->email)->queue(new AccessRequestReceivedMail($accessRequest->name));

        // Notify staff
        $staffRecipient = config('mail.from.address');
        if ($staffRecipient) {
            Mail::to($staffRecipient)->queue(new StaffNotificationMail(
                subjectLine: 'New JAYS Host Access Request: ' . $accessRequest->name,
                headline: 'New Host Access Request Received',
                details: [
                    'Applicant Name' => $accessRequest->name,
                    'Email' => $accessRequest->email,
                    'Phone' => $accessRequest->phone,
                    'Location' => $accessRequest->city_neighbourhood,
                    'Referee Name' => $accessRequest->referee_name,
                    'Relationship' => $accessRequest->referee_relationship,
                    'Referee Contact' => $accessRequest->referee_contact,
                    'Church' => $accessRequest->referee_church ?? 'N/A',
                ]
            ));
        }

        return response()->json([
            'message' => 'Your request has been received. Our team will review your referral and be in touch.',
        ], 201);
    }

    public function submitContact(Request $request): JsonResponse
    {
        // Honeypot check
        if ($request->filled('hp_website')) {
            // Silently accept without saving
            return response()->json([
                'message' => 'Thank you for contacting us. We will get back to you shortly.',
            ]);
        }

        // Throttle 5 requests per hour per IP
        $ipKey = 'contact-ip:' . $request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 5)) {
            $seconds = RateLimiter::availableIn($ipKey);
            return response()->json([
                'message' => "Too many messages sent. Please wait {$seconds} seconds before sending another message.",
                'retry_after' => $seconds,
            ], 429);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'message' => ['required', 'string', 'max:3000'],
        ]);

        RateLimiter::hit($ipKey, 3600);

        $contact = ContactMessage::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'message' => trim($validated['message']),
            'status' => 'new',
        ]);

        audit('contact_message_sent', $contact, [
            'email' => $contact->email,
            'name' => $contact->name,
        ]);

        // Notify staff
        $staffRecipient = config('mail.from.address');
        if ($staffRecipient) {
            Mail::to($staffRecipient)->queue(new StaffNotificationMail(
                subjectLine: 'New Contact Message from ' . $contact->name,
                headline: 'New Public Contact Enquiry',
                details: [
                    'Name' => $contact->name,
                    'Email' => $contact->email,
                    'Message' => nl2br(e($contact->message)),
                ]
            ));
        }

        return response()->json([
            'message' => 'Thank you for reaching out. Our team will get back to you within two working days.',
        ]);
    }
}
