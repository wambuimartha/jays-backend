<?php

namespace Tests\Feature;

use App\Models\HostApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HostApplicationPhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_host_can_upload_view_and_delete_application_photo(): void
    {
        Storage::fake('private');

        $host = User::factory()->create([
            'role' => 'host',
            'status' => 'active',
            'access_level' => 'applicant',
        ]);

        HostApplication::create([
            'user_id' => $host->id,
            'status' => 'draft',
            'answers' => [],
        ]);

        $this->actingAs($host, 'sanctum')
            ->getJson('/api/host/application')
            ->assertStatus(200);

        $file = UploadedFile::fake()->create('guest-room.jpg', 120, 'image/jpeg');

        $uploadRes = $this->actingAs($host, 'sanctum')
            ->post('/api/host/application/photos', [
                'photo' => $file,
            ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('message', 'Photo uploaded.');

        $photoId = $uploadRes->json('photo.id');
        $path = $uploadRes->json('photo.path');

        $this->assertNotEmpty($path);
        Storage::disk('private')->assertExists($path);

        $this->actingAs($host, 'sanctum')
            ->get("/api/host/photos/{$photoId}")
            ->assertStatus(200);

        $this->actingAs($host, 'sanctum')
            ->deleteJson("/api/host/application/photos/{$photoId}")
            ->assertStatus(200);

        Storage::disk('private')->assertMissing($path);

        $this->actingAs($host, 'sanctum')
            ->postJson('/api/host/application/submit', [
                'answers' => [
                    'full_name' => 'Grace Wanjiku',
                    'references' => [
                        ['referee_name' => 'Pastor John', 'relationship' => 'Pastor', 'contact' => '+254700000001'],
                    ],
                ],
                'consent_information_true' => true,
                'consent_referee_contact' => true,
                'consent_alignment_conversation' => true,
                'consent_privacy' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'submitted');
    }
}
