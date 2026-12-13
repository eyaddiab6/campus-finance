<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestEndpointTest extends TestCase
{
    use RefreshDatabase;

    public static function roles(): array
    {
        return [['student'], ['accounting'], ['admin'], ['cafeteria-staff']];
    }

    #[DataProvider('roles')]
    public function test_guest_endpoints_return_json_without_redirecting_an_existing_session(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withHeaders(['Origin' => 'http://localhost:4200', 'Referer' => 'http://localhost:4200/'])->actingAs($user, 'web');
        foreach (['login', 'register'] as $action) {
            $response = $this->postJson('/api/v1/auth/'.$action, [])
                ->assertConflict()->assertJsonPath('message', 'You are already signed in. Log out before switching accounts.');
            $this->assertFalse($response->headers->has('Location'));
        }
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseCount('users', 1);
    }
}
