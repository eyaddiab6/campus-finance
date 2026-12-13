<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:4200', 'Referer' => 'http://localhost:4200/']);
    }

    private function registration(array $extra = []): array
    {
        return ['fullName' => 'New Student', 'username' => 'New_Student', 'email' => 'NEW@Example.test',
            'password' => 'Student123!', 'password_confirmation' => 'Student123!', ...$extra];
    }

    public function test_registration_normalizes_identity_hashes_password_and_forces_student_role(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registration(['role' => 'admin', 'id' => 900]))
            ->assertCreated()->assertJsonPath('data.role', 'student')->assertJsonPath('data.username', 'new_student')
            ->assertJsonPath('data.email', 'new@example.test')->assertJsonMissingPath('data.password');
        $user = User::query()->findOrFail($response->json('data.id'));
        $this->assertTrue(Hash::check('Student123!', $user->password));
        $this->assertNotSame(900, $user->id);
        $this->getJson('/api/v1/auth/user')->assertOk()->assertJsonPath('data.id', (string) $user->id);
    }

    public static function duplicateIdentity(): array
    {
        return [['email', 'EXISTING@EXAMPLE.TEST'], ['username', 'EXISTING_USER']];
    }

    #[DataProvider('duplicateIdentity')]
    public function test_duplicate_identities_are_case_insensitive_validation_errors(string $field, string $value): void
    {
        User::factory()->create(['username' => 'existing_user', 'email' => 'existing@example.test']);
        $this->postJson('/api/v1/auth/register', $this->registration([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_legacy_mixed_case_identity_is_also_unique(): void
    {
        User::factory()->create(['username' => 'Existing_User', 'email' => 'Existing@Example.test']);
        $this->postJson('/api/v1/auth/register', $this->registration(['username' => 'existing_user', 'email' => 'existing@example.test']))
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'username']);
    }

    public function test_login_accepts_normalized_email_and_logout_ends_the_session(): void
    {
        $user = User::factory()->create(['email' => 'staff@example.test', 'role' => 'accounting', 'password' => Hash::make('Password123!')]);
        $this->postJson('/api/v1/auth/login', ['email' => ' STAFF@EXAMPLE.TEST ', 'password' => 'Password123!'])
            ->assertOk()->assertJsonPath('data.role', 'accounting');
        $this->assertAuthenticatedAs($user);
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertGuest('web');
        // A new HTTP request resolves fresh guards; the test application otherwise
        // retains the Sanctum guard's cached user from the logout middleware.
        Auth::forgetGuards();
        $this->getJson('/api/v1/auth/user')->assertUnauthorized();
    }

    public function test_failed_login_never_authenticates(): void
    {
        User::factory()->create(['email' => 'student@example.test']);
        $this->postJson('/api/v1/auth/login', ['email' => 'student@example.test', 'password' => 'WrongPassword'])
            ->assertUnprocessable()->assertJsonPath('message', 'The supplied credentials are invalid.');
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'missing@example.test', 'password' => 'WrongPassword'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'MISSING@example.test', 'password' => 'WrongPassword'])->assertTooManyRequests();
    }

    public function test_registration_is_rate_limited_even_for_invalid_requests(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/register', [])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/register', [])->assertTooManyRequests();
    }

    public function test_own_profile_changes_persist_without_exposing_passwords(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $this->actingAs($user)->getJson('/api/v1/profile')->assertOk();
        $this->patchJson('/api/v1/profile', ['fullName' => 'Updated Student', 'username' => 'UPDATED_USER', 'email' => 'UPDATED@Example.test'])
            ->assertOk()->assertJsonPath('data.fullName', 'Updated Student')->assertJsonPath('data.username', 'updated_user')
            ->assertJsonPath('data.email', 'updated@example.test')->assertJsonMissingPath('data.password');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Updated Student', 'username' => 'updated_user', 'email' => 'updated@example.test', 'role' => 'student']);
        $this->getJson('/api/v1/auth/user')->assertOk()->assertJsonPath('data.fullName', 'Updated Student');
    }

    public function test_profile_rejects_protected_fields_other_users_and_invalid_identity(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $other = User::factory()->create(['username' => 'other_user', 'email' => 'other@example.test']);
        $this->actingAs($student)->patchJson('/api/v1/profile', ['id' => $other->id, 'role' => 'admin'])->assertUnprocessable();
        $this->patchJson('/api/v1/profile', ['username' => 'OTHER_USER'])->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->patchJson('/api/v1/profile', ['email' => 'not-an-email'])->assertUnprocessable();
        $this->patchJson('/api/v1/profile/'.$other->id, ['fullName' => 'Hijacked'])->assertNotFound();
        $this->assertSame('student', $student->fresh()->role);
        $this->assertNotSame('Hijacked', $other->fresh()->name);
    }

    public function test_each_existing_role_can_update_its_own_profile(): void
    {
        foreach (['student', 'accounting', 'admin', 'cafeteria-staff'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->patchJson('/api/v1/profile', ['fullName' => 'Updated '.$role])->assertOk()->assertJsonPath('data.role', $role);
        }
    }

    public function test_expired_or_absent_sessions_cannot_access_profile_or_user(): void
    {
        $this->getJson('/api/v1/auth/user')->assertUnauthorized();
        $this->getJson('/api/v1/profile')->assertUnauthorized();
        $this->patchJson('/api/v1/profile', ['fullName' => 'Nobody'])->assertUnauthorized();
    }

    public function test_malformed_registration_fields_and_mismatched_passwords_are_rejected(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration(['username' => ['invalid'], 'email' => ['invalid'], 'fullName' => ['invalid']]))->assertUnprocessable();
        $this->postJson('/api/v1/auth/register', $this->registration(['password_confirmation' => 'Mismatch']))->assertUnprocessable();
        $this->assertDatabaseCount('users', 0);
    }
}
