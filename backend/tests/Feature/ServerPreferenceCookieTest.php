<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerPreferenceCookieTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_initializes_a_readable_allowlisted_preference_on_the_server(): void
    {
        $response = $this->withHeaders(['Origin' => 'http://localhost:4200'])->postJson('/api/v1/auth/register', [
            'fullName' => 'Synthetic Student', 'username' => 'synthetic', 'email' => 'synthetic@example.test',
            'password' => 'Student123!', 'password_confirmation' => 'Student123!', 'foodPreference' => 'vegetarian',
        ])->assertCreated();
        $cookies = array_values(array_filter($response->headers->getCookies(), fn ($cookie) => $cookie->getName() === 'campus_finance_food_preference'));
        $this->assertCount(1, $cookies);
        $this->assertSame('vegetarian', $cookies[0]->getValue());
        $this->assertFalse($cookies[0]->isHttpOnly());
        $this->assertSame('lax', $cookies[0]->getSameSite());
    }

    public function test_invalid_preference_is_not_accepted_or_stored_as_a_cookie(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'fullName' => 'Synthetic Student', 'username' => 'synthetic', 'email' => 'synthetic@example.test',
            'password' => 'Student123!', 'password_confirmation' => 'Student123!', 'foodPreference' => 'untrusted-value',
        ])->assertUnprocessable()->assertJsonValidationErrors('foodPreference');
        $this->assertDatabaseCount('users', 0);
    }
}
