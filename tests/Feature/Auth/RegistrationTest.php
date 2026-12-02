<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    public function test_registration_screen_can_be_rendered()
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register()
    {
        $response = $this->post(route('register.store'), [
            'first_name' => 'Test',
            'last_name' => 'User',
            'phone' => '(555) 010-2030',
            'email' => 'test@example.com',
            'password' => 'password',
            'terms' => '1',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect('/menu');
        $this->assertDatabaseHas('users', ['name' => 'Test User', 'phone' => '(555) 010-2030']);
    }

    public function test_new_users_must_accept_the_terms()
    {
        $this->post(route('register.store'), [
            'first_name' => 'Test',
            'last_name' => 'User',
            'phone' => '(555) 010-2030',
            'email' => 'test@example.com',
            'password' => 'password',
        ])->assertSessionHasErrors('terms');

        $this->assertGuest();
    }
}
