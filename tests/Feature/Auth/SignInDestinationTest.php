<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SignInDestinationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customers_land_on_the_menu(): void
    {
        $customer = User::factory()->create();

        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])->assertRedirect('/menu');
    }

    public function test_team_members_land_in_the_admin_panel(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $manager = User::factory()->create()->assignRole('manager');

        $this->post('/login', ['email' => $manager->email, 'password' => 'password'])->assertRedirect('/admin');
    }

    public function test_customers_sent_to_sign_in_from_checkout_go_back_to_checkout(): void
    {
        $customer = User::factory()->create();

        $this->get('/checkout')->assertRedirect('/login');
        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])->assertRedirect('/checkout');
    }

    public function test_new_customers_can_order_before_verifying_their_email(): void
    {
        $customer = User::factory()->unverified()->create();

        $this->actingAs($customer)->get('/checkout')->assertOk();
    }
}
