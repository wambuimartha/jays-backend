<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WhatsApp\PhoneNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppNudgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_kenya_phone_normalisation_variants(): void
    {
        $this->assertSame('254712345678', PhoneNormalizer::normalizeKenya('0712345678'));
        $this->assertSame('254712345678', PhoneNormalizer::normalizeKenya('+254712345678'));
        $this->assertSame('254712345678', PhoneNormalizer::normalizeKenya('254712345678'));
        $this->assertSame('254712345678', PhoneNormalizer::normalizeKenya('712345678'));
        $this->assertSame('254112345678', PhoneNormalizer::normalizeKenya('0112345678'));
        $this->assertNull(PhoneNormalizer::normalizeKenya('12345'));
        $this->assertNull(PhoneNormalizer::normalizeKenya(''));
    }

    public function test_admin_can_get_whatsapp_nudge_link_and_logs_are_created(): void
    {
        $admin = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $host = User::factory()->create([
            'name' => 'Grace Wanjiku',
            'role' => 'host',
            'status' => 'active',
            'phone' => '0712345678',
            'whatsapp_opt_in' => true,
        ]);

        $res = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/hosts/{$host->id}/whatsapp-nudge")
            ->assertStatus(200)
            ->assertJsonStructure(['url', 'message']);

        $url = $res->json('url');
        $message = $res->json('message');

        $this->assertStringStartsWith('https://wa.me/254712345678?text=', $url);
        $this->assertStringContainsString('Dear Grace,', $message);

        $this->assertDatabaseHas('notification_logs', [
            'user_id' => $host->id,
            'channel' => 'whatsapp_manual',
            'template' => 'whatsapp_nudge',
            'status' => 'opened',
            'actor_id' => $admin->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'admin.whatsapp.nudge_opened',
            'target_id' => $host->id,
        ]);
    }

    public function test_non_admin_cannot_use_whatsapp_nudge_or_template_endpoints(): void
    {
        $host = User::factory()->create([
            'role' => 'host',
            'status' => 'active',
            'phone' => '0712345678',
            'whatsapp_opt_in' => true,
        ]);

        $this->actingAs($host, 'sanctum')
            ->postJson("/api/admin/hosts/{$host->id}/whatsapp-nudge")
            ->assertStatus(403);

        $this->actingAs($host, 'sanctum')
            ->getJson('/api/admin/settings/whatsapp-template')
            ->assertStatus(403);

        $this->actingAs($host, 'sanctum')
            ->putJson('/api/admin/settings/whatsapp-template', ['template' => 'Hello {name}'])
            ->assertStatus(403);
    }

    public function test_nudge_refuses_host_without_consent_or_with_invalid_phone(): void
    {
        $admin = User::factory()->create(['role' => 'staff', 'status' => 'active']);

        $noConsentHost = User::factory()->create([
            'role' => 'host',
            'phone' => '0712345678',
            'whatsapp_opt_in' => false,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/hosts/{$noConsentHost->id}/whatsapp-nudge")
            ->assertStatus(422);

        $invalidPhoneHost = User::factory()->create([
            'role' => 'host',
            'phone' => '12345',
            'whatsapp_opt_in' => true,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/hosts/{$invalidPhoneHost->id}/whatsapp-nudge")
            ->assertStatus(422);
    }

    public function test_template_validation_rejects_digits_urls_and_otp_words(): void
    {
        $admin = User::factory()->create(['role' => 'staff', 'status' => 'active']);

        // Rejects URL
        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings/whatsapp-template', [
                'template' => 'Hi {name}, visit https://evil.com now',
            ])
            ->assertStatus(422);

        // Rejects 4+ digit sequence
        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings/whatsapp-template', [
                'template' => 'Hi {name}, your number is 1234',
            ])
            ->assertStatus(422);

        // Rejects OTP / code
        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings/whatsapp-template', [
                'template' => 'Hi {name}, check your OTP in email',
            ])
            ->assertStatus(422);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings/whatsapp-template', [
                'template' => 'Hi {name}, your code is ready',
            ])
            ->assertStatus(422);

        // Accepts clean template
        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings/whatsapp-template', [
                'template' => 'Hi {name}, please check your email for a JAYS Homely update.',
            ])
            ->assertStatus(200);
    }
}
