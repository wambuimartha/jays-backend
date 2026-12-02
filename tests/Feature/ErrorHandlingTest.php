<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_safe_401_json(): void
    {
        $this->getJson('/api/me')
            ->assertStatus(401)
            ->assertExactJson([
                'message' => 'Unauthenticated. Please sign in to continue.',
            ]);
    }

    public function test_forbidden_request_returns_safe_403_json(): void
    {
        $host = User::factory()->create(['role' => 'host', 'access_level' => 'applicant']);

        $this->actingAs($host, 'sanctum')
            ->getJson('/api/admin/dashboard')
            ->assertStatus(403)
            ->assertJsonStructure(['message']);
    }

    public function test_missing_route_returns_safe_404_json_without_internals(): void
    {
        $res = $this->getJson('/api/nonexistent-endpoint-12345')
            ->assertStatus(404)
            ->assertExactJson([
                'message' => 'The requested resource was not found.',
            ]);

        $this->assertStringNotContainsString('vendor', $res->getContent());
    }

    public function test_unhandled_500_exception_hides_internal_details(): void
    {
        Route::get('/api/test-crash-500', function () {
            throw new \RuntimeException('SQLSTATE[42S02]: Base table secret_table not found at /var/www/app');
        });

        $res = $this->getJson('/api/test-crash-500')
            ->assertStatus(500)
            ->assertExactJson([
                'message' => 'Something went wrong. Please try again later.',
            ]);

        $this->assertStringNotContainsString('SQLSTATE', $res->getContent());
        $this->assertStringNotContainsString('secret_table', $res->getContent());
    }
}
