<?php

namespace Tests\Feature;

use App\Enums\Ability;
use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesAndAdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_the_five_team_roles_exist(): void
    {
        $this->assertEqualsCanonicalizing(StaffRole::values(), Role::query()->pluck('name')->all());
    }

    public function test_permissions_match_the_team_and_roles_grid(): void
    {
        $owner = Role::findByName('owner');
        $manager = Role::findByName('manager');
        $staff = Role::findByName('staff');
        $kitchen = Role::findByName('kitchen');
        $rider = Role::findByName('rider');

        $this->assertCount(count(Ability::cases()), $owner->permissions);
        $this->assertFalse($manager->hasPermissionTo(Ability::TeamManage->value));
        $this->assertTrue($manager->hasPermissionTo(Ability::RefundsIssue->value));
        $this->assertTrue($staff->hasPermissionTo(Ability::OrdersManage->value));
        $this->assertFalse($staff->hasPermissionTo(Ability::MenuEdit->value));
        $this->assertTrue($kitchen->hasPermissionTo(Ability::KitchenView->value));
        $this->assertFalse($kitchen->hasPermissionTo(Ability::OrdersManage->value));
        $this->assertCount(0, $rider->permissions);
    }

    public function test_running_the_seeder_again_is_safe(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(count(StaffRole::cases()), Role::query()->count());
    }

    public function test_dashboard_roles_can_open_the_admin_panel(): void
    {
        foreach ([StaffRole::Owner, StaffRole::Manager, StaffRole::Staff, StaffRole::Kitchen] as $role) {
            $user = User::factory()->create()->assignRole($role->value);

            $this->actingAs($user)->get('/admin')->assertOk();
        }
    }

    public function test_customers_and_riders_cannot_open_the_admin_panel(): void
    {
        $customer = User::factory()->create();
        $rider = User::factory()->create()->assignRole(StaffRole::Rider->value);

        $this->actingAs($customer)->get('/admin')->assertForbidden();
        $this->actingAs($rider)->get('/admin')->assertForbidden();
    }

    public function test_guests_are_sent_to_the_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_assign_role_command_makes_a_user_owner(): void
    {
        $user = User::factory()->create(['email' => 'boss@example.com']);

        $this->artisan('ember:assign-role', ['email' => 'boss@example.com', 'role' => 'owner'])
            ->expectsOutputToContain('is now Owner')
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole('owner'));
    }

    public function test_assign_role_command_rejects_unknown_roles_and_emails(): void
    {
        User::factory()->create(['email' => 'boss@example.com']);

        $this->artisan('ember:assign-role', ['email' => 'boss@example.com', 'role' => 'chef'])->assertFailed();
        $this->artisan('ember:assign-role', ['email' => 'nobody@example.com', 'role' => 'owner'])->assertFailed();
    }
}
