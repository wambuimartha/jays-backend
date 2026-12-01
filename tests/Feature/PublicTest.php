<?php

namespace Tests\Feature;

use App\Mail\AccessRequestReceivedMail;
use App\Mail\StaffNotificationMail;
use App\Models\AccessRequest;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PublicTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('contact-ip:127.0.0.1');
    }

    public function test_access_request_submission_validates_and_queues_notifications()
    {
        Mail::fake();

        // 1. Missing consent or referee fails validation
        $invalid = $this->postJson('/api/access-requests', [
            'name' => 'Grace Wanjiku',
            'email' => 'grace@example.com',
            'consent_given' => false,
        ]);
        $invalid->assertStatus(422);

        // 2. Full valid submission
        $res = $this->postJson('/api/access-requests', [
            'name' => 'Grace Wanjiku',
            'email' => 'grace@example.com',
            'phone' => '+254712345678',
            'city_neighbourhood' => 'Nakuru Milimani',
            'referee_name' => 'Pastor John Kamau',
            'referee_relationship' => 'Senior Pastor',
            'referee_contact' => '+254722000000',
            'referee_church' => 'Nakuru Chapel',
            'line_about_you' => 'Homemaker with passion for Christian hospitality',
            'consent_given' => true,
        ]);

        $res->assertStatus(201);
        $this->assertDatabaseHas('access_requests', [
            'email' => 'grace@example.com',
            'status' => 'new',
            'referee_name' => 'Pastor John Kamau',
        ]);

        Mail::assertQueued(AccessRequestReceivedMail::class);
        Mail::assertQueued(StaffNotificationMail::class);
    }

    public function test_contact_submission_honeypot_and_rate_limiting()
    {
        Mail::fake();

        // 1. Honeypot check: bot fills hp_website
        $botRes = $this->postJson('/api/contact', [
            'name' => 'Spam Bot',
            'email' => 'bot@spammer.com',
            'message' => 'Buy cheap links now',
            'hp_website' => 'http://spam.com',
        ]);
        $botRes->assertStatus(200);
        $this->assertDatabaseMissing('contact_messages', ['email' => 'bot@spammer.com']);
        Mail::assertNothingQueued();

        // 2. Valid contact message
        $validRes = $this->postJson('/api/contact', [
            'name' => 'Samuel Mutiso',
            'email' => 'samuel@example.com',
            'message' => 'I would like to enquire about hosting guests in Eldoret.',
        ]);
        $validRes->assertStatus(200);
        $this->assertDatabaseHas('contact_messages', ['email' => 'samuel@example.com', 'status' => 'new']);
        Mail::assertQueued(StaffNotificationMail::class);

        // 3. Rate limiting after 5 requests from same IP
        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/contact', [
                'name' => 'User ' . $i,
                'email' => "user{$i}@example.com",
                'message' => 'Testing rate limiting ' . $i,
            ])->assertStatus(200);
        }

        // 6th attempt should be throttled
        $throttled = $this->postJson('/api/contact', [
            'name' => 'User 6',
            'email' => 'user6@example.com',
            'message' => 'Should be throttled',
        ]);
        $throttled->assertStatus(429);
    }
}
