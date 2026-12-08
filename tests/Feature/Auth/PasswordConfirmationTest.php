<?php

namespace Tests\Feature\Auth;

use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_password_screen_can_be_rendered(): void
    {
        $pg = Pg::factory()->create();

        $response = $this->actingAs($pg)->get('/confirm-password');

        $response->assertStatus(200);
    }

    public function test_password_can_be_confirmed(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg);

        $response = Volt::test('auth.confirm-password')
            ->set('password', 'password')
            ->call('confirmPassword');

        $response
            ->assertHasNoErrors()
            ->assertRedirect(route('accueil', absolute: false));
    }

    public function test_password_is_not_confirmed_with_invalid_password(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg);

        $response = Volt::test('auth.confirm-password')
            ->set('password', 'wrong-password')
            ->call('confirmPassword');

        $response->assertHasErrors(['password']);
    }
}
