<?php

namespace Tests\Feature;

use App\Mail\HostInvitationMail;
use App\Models\AccessRequest;
use App\Models\ApplicationReference;
use App\Models\ComplianceDocument;
use App\Models\HostApplication;
use App\Models\User;
use App\Models\VerificationStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_staff_cannot_access_admin_endpoints(): void
    {
        $host = User::factory()->create(['role' => 'host', 'access_level' => 'applicant']);

        $this->actingAs($host, 'sanctum')
            ->getJson('/api/admin/dashboard')
            ->assertStatus(403);

        $this->actingAs($host, 'sanctum')
            ->postJson('/api/admin/admins', ['name' => 'Fake Admin', 'email' => 'fake@example.com'])
            ->assertStatus(403);
    }

    public function test_staff_can_add_another_admin(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'status' => 'active']);

        $res = $this->actingAs($staff, 'sanctum')
            ->postJson('/api/admin/admins', [
                'name' => 'Second Admin',
                'email' => 'second.admin@example.com',
                'phone' => '+254712345678',
            ]);

        $res->assertStatus(201)
            ->assertJsonPath('admin.email', 'second.admin@example.com');

        $this->assertDatabaseHas('users', [
            'email' => 'second.admin@example.com',
            'role' => 'staff',
            'status' => 'active',
        ]);
    }

    public function test_staff_can_use_admin_dashboard_requests_evaluation_hosts_and_settings(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $host = User::factory()->create(['role' => 'host', 'status' => 'active', 'access_level' => 'applicant']);

        $application = HostApplication::create([
            'user_id' => $host->id,
            'status' => 'submitted',
            'answers' => ['property_name' => 'Karen Peace Home', 'city_neighbourhood' => 'Karen, Nairobi'],
            'submitted_at' => now(),
        ]);

        $accessReq = AccessRequest::create([
            'name' => 'Grace Wanjiku',
            'email' => 'grace@example.com',
            'phone' => '+254700000001',
            'city_neighbourhood' => 'Kilimani',
            'referee_name' => 'Pastor John',
            'referee_relationship' => 'Pastor',
            'referee_contact' => '+254700000002',
            'status' => 'new',
        ]);

        // 1. Dashboard
        $this->actingAs($staff, 'sanctum')
            ->getJson('/api/admin/dashboard')
            ->assertStatus(200)
            ->assertJsonStructure(['pipeline', 'needs_attention', 'target_homes', 'recent_audit']);

        // 2. Invite access request
        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/admin/requests/{$accessReq->id}/invite", [
                'personal_note' => 'Welcome to JAYS!',
            ])
            ->assertStatus(201);

        $this->assertEquals('invited', $accessReq->fresh()->status);

        // 3. Evaluate & Approve application
        $this->actingAs($staff, 'sanctum')
            ->putJson("/api/admin/applications/{$application->id}/evaluation", [
                'score_a' => 2,
                'score_b' => 5,
                'score_c' => 4,
                'score_d' => 5,
                'score_e' => 4,
                'score_f' => 3,
                'score_g' => 4,
                'notes' => 'Strong alignment and welcoming home.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.total_score', 27)
            ->assertJsonPath('data.suggested_outcome', 'approve');

        // Seed gate pre-conditions: 2 confirmed references + alignment + home walkthrough
        ApplicationReference::create([
            'application_id' => $application->id,
            'referee_name' => 'Pastor John Kamau',
            'relationship' => 'Pastor',
            'contact' => '+254700000010',
            'confirmed' => true,
            'confirmed_at' => now(),
        ]);
        ApplicationReference::create([
            'application_id' => $application->id,
            'referee_name' => 'Elder James Otieno',
            'relationship' => 'Church elder',
            'contact' => '+254700000011',
            'confirmed' => true,
            'confirmed_at' => now(),
        ]);
        VerificationStep::create([
            'application_id' => $application->id,
            'step' => 'alignment_conversation',
            'completed' => true,
            'completed_at' => now(),
            'completed_by' => $staff->id,
        ]);
        VerificationStep::create([
            'application_id' => $application->id,
            'step' => 'home_walkthrough',
            'completed' => true,
            'completed_at' => now(),
            'completed_by' => $staff->id,
        ]);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/admin/applications/{$application->id}/decision", [
                'decision' => 'approved',
                'decision_notes' => 'Approved for pilot.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'awaiting_agreement');

        $this->assertEquals('approved', $host->fresh()->access_level);
        $this->assertNotNull($host->fresh()->property);

        // 4. Hosts list & enforce suspend
        $this->actingAs($staff, 'sanctum')
            ->getJson('/api/admin/hosts')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/admin/hosts/{$host->id}/enforce", [
                'action_type' => 'suspend',
                'reason' => 'Compliance review pending.',
            ])
            ->assertStatus(201);

        $this->assertEquals('suspended', $host->fresh()->status);

        // 5. Settings
        $this->actingAs($staff, 'sanctum')
            ->putJson('/api/admin/settings', ['target_homes' => 15])
            ->assertStatus(200)
            ->assertJsonPath('settings.target_homes', 15);
    }

    public function test_staff_can_send_direct_invitation_and_resend(): void
    {
        Mail::fake();
        $staff = User::factory()->create(['role' => 'staff', 'status' => 'active']);

        $res = $this->actingAs($staff, 'sanctum')
            ->postJson('/api/admin/invitations/direct', [
                'name'          => 'Ruth Kiprop',
                'email'         => 'ruth@example.com',
                'phone'         => '+254711223344',
                'personal_note' => 'Looking forward to hosting with you!',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.email', 'ruth@example.com')
            ->assertJsonPath('data.status', 'sent');

        $invitationId = $res->json('data.id');

        Mail::assertQueued(HostInvitationMail::class, function (HostInvitationMail $mail) {
            return $mail->hasTo('ruth@example.com')
                && str_contains($mail->inviteUrl, '/join?token=');
        });

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/admin/invitations/{$invitationId}/resend")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'sent');

        // Also works with only an email address
        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/admin/invitations/direct', [
                'email' => 'emailonly@example.com',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'Host Partner')
            ->assertJsonPath('data.email', 'emailonly@example.com');

        Mail::assertQueuedCount(3);
    }

    public function test_staff_can_view_and_review_compliance_document(): void
    {
        Storage::fake('private');
        $staff = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $host = User::factory()->create(['role' => 'host', 'status' => 'active', 'access_level' => 'approved']);

        Storage::disk('private')->put('compliance-docs/licence.pdf', 'dummy pdf content');
        $doc = ComplianceDocument::create([
            'user_id' => $host->id,
            'type' => 'licence',
            'file_path' => 'compliance-docs/licence.pdf',
            'file_name' => 'licence.pdf',
            'status' => 'pending_review',
        ]);

        $this->actingAs($staff, 'sanctum')
            ->get("/api/admin/documents/{$doc->id}/view")
            ->assertStatus(200);

        $this->actingAs($staff, 'sanctum')
            ->putJson("/api/admin/documents/{$doc->id}/review", [
                'status' => 'verified',
                'admin_feedback' => 'All clear.',
            ])
            ->assertStatus(200);

        $this->assertEquals('verified', $doc->fresh()->status);
        $this->assertEquals('All clear.', $doc->fresh()->admin_feedback);
    }
}
