<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:4200', 'Referer' => 'http://localhost:4200/']);
    }

    public function test_only_the_authenticated_empty_student_profile_is_deleted(): void
    {
        $owner = User::factory()->create(['role' => 'student', 'password' => 'Password123!']);
        $other = User::factory()->create();
        $this->actingAs($owner)->deleteJson('/api/v1/profile', ['password' => 'Password123!', 'id' => $other->id])->assertOk();
        $this->assertModelMissing($owner);
        $this->assertModelExists($other);
        Auth::forgetGuards();
        $this->getJson('/api/v1/auth/user')->assertUnauthorized();
    }

    public function test_profile_deletion_requires_the_current_password(): void
    {
        $user = User::factory()->create(['role' => 'student', 'password' => 'Password123!']);
        $this->actingAs($user)->deleteJson('/api/v1/profile', ['password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertModelExists($user);
    }

    public function test_a_wallet_prevents_cascading_financial_deletion(): void
    {
        $user = User::factory()->create(['role' => 'student', 'password' => 'Password123!']);
        $wallet = Wallet::query()->create(['user_id' => $user->id, 'balance' => '1.00']);
        $this->actingAs($user)->deleteJson('/api/v1/profile', ['password' => 'Password123!'])->assertConflict();
        $this->assertModelExists($user);
        $this->assertSame('1.00', $wallet->fresh()->balance);
    }

    public function test_guests_cannot_delete_profiles(): void
    {
        $this->deleteJson('/api/v1/profile', ['password' => 'Password123!'])->assertUnauthorized();
    }

    public function test_an_invoice_without_a_wallet_also_prevents_profile_deletion(): void
    {
        $user = User::factory()->create(['role' => 'student', 'password' => 'Password123!']);
        $invoice = $user->invoices()->create(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'tuition',
            'description' => 'Synthetic tuition', 'amount' => '100.00', 'due_date' => '2026-12-13', 'status' => 'unpaid']);
        $this->actingAs($user)->deleteJson('/api/v1/profile', ['password' => 'Password123!'])->assertConflict();
        $this->assertModelExists($user);
        $this->assertModelExists($invoice);
    }

    public static function protectedRoles(): array
    {
        return [['accounting'], ['admin'], ['cafeteria-staff']];
    }

    #[DataProvider('protectedRoles')]
    public function test_privileged_accounts_cannot_be_self_deleted(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'password' => 'Password123!']);
        $this->actingAs($user)->deleteJson('/api/v1/profile', ['password' => 'Password123!'])->assertForbidden();
        $this->assertModelExists($user);
    }
}
