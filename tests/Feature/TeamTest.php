<?php

namespace Tests\Feature;

use App\Enums\Ability;
use App\Enums\StaffRole;
use App\Filament\Pages\RolePermissions;
use App\Filament\Resources\Team\Pages\ManageTeam;
use App\Models\User;
use App\Notifications\TeamInvitation;
use App\Team\TeamException;
use App\Team\TeamRoster;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private TeamRoster $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        $this->owner = $this->member('owner');
        $this->team = app(TeamRoster::class);
    }

    private function member(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    private function refused(callable $change): void
    {
        try {
            $change();
            $this->fail('The change should have been refused.');
        } catch (TeamException|AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_only_owners_can_open_the_team_screens(): void
    {
        $this->actingAs($this->owner)->get('/admin/team')->assertOk()->assertSee($this->owner->name);
        $this->actingAs($this->owner)->get('/admin/roles')->assertOk()->assertSee('What each role can do');

        foreach (['manager', 'staff', 'kitchen', 'rider'] as $role) {
            $this->actingAs($this->member($role))->get('/admin/team')->assertForbidden();
            $this->get('/admin/roles')->assertForbidden();
        }
    }

    public function test_customers_are_not_listed(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($this->owner);
        Livewire::test(ManageTeam::class)->assertCanSeeTableRecords([$this->owner])->assertCanNotSeeTableRecords([$customer]);
    }

    public function test_an_invited_person_sets_a_password_once(): void
    {
        $this->actingAs($this->owner);
        Livewire::test(ManageTeam::class)
            ->callAction('invite', ['role' => 'kitchen', 'name' => 'Jamie Lee', 'email' => 'Jamie@Example.com'])
            ->assertHasNoFormErrors();

        $jamie = User::query()->where('email', 'jamie@example.com')->sole();
        $this->assertSame(StaffRole::Kitchen, $jamie->teamRole());
        $url = null;
        Notification::assertSentTo($jamie, TeamInvitation::class, function (TeamInvitation $n) use ($jamie, &$url) {
            $url = $n->toMail($jamie)->actionUrl;

            return true;
        });
        auth()->logout();

        $this->get($url)->assertOk();
        $this->get($url.'x')->assertForbidden();
        $this->post($url, ['password' => 'a-good-long-password'])->assertRedirect('/staff/kitchen');
        $this->assertAuthenticatedAs($jamie);
        $this->assertNull($jamie->fresh()->invited_at);
        $this->assertNotNull($jamie->fresh()->email_verified_at);

        auth()->logout();
        $this->get($url)->assertStatus(410);
        $this->post($url, ['password' => 'someone-elses-password'])->assertStatus(410);
    }

    public function test_old_links_stop_working_after_a_new_invite_removal_or_seven_days(): void
    {
        $link = fn (User $u) => (new TeamInvitation($u->teamRole(), $u->invited_at->getTimestamp()))->toMail($u)->actionUrl;

        $this->team->invite($this->owner, 'Jamie', 'jamie@example.com', StaffRole::Staff);
        $jamie = User::query()->where('email', 'jamie@example.com')->sole();
        $first = $link($jamie);

        $this->travel(1)->hours();
        $this->team->resendInvite($this->owner, $jamie);
        $this->get($first)->assertStatus(410);

        $second = $link($jamie->fresh());
        $this->travel(8)->days();
        $this->get($second)->assertForbidden();
        $this->travelBack();

        $this->team->remove($this->owner, $jamie);
        $this->get($second)->assertStatus(410);
    }

    public function test_an_unverified_customer_account_cannot_be_given_staff_access(): void
    {
        $unverified = User::factory()->unverified()->create();
        $verified = User::factory()->create();

        $this->refused(fn () => $this->team->invite($this->owner, 'X', $unverified->email, StaffRole::Manager));
        $this->assertNull($unverified->fresh()->teamRole());

        $this->assertFalse($this->team->invite($this->owner, 'X', $verified->email, StaffRole::Manager));
        $this->assertSame(StaffRole::Manager, $verified->fresh()->teamRole());
        $this->refused(fn () => $this->team->invite($this->owner, 'X', $verified->email, StaffRole::Staff));
    }

    public function test_owners_cannot_lock_everyone_out(): void
    {
        $other = $this->member('owner');

        $this->refused(fn () => $this->team->changeRole($this->owner, $this->owner, StaffRole::Staff));
        $this->refused(fn () => $this->team->remove($this->owner, $this->owner));
        $this->team->changeRole($this->owner, $other, StaffRole::Staff);
        // No longer an owner, so can't act on the one who is left.
        $this->refused(fn () => $this->team->remove($other, $this->owner));
        $this->assertSame(1, User::role('owner')->count());

        $this->artisan('ember:assign-role', ['email' => $this->owner->email, 'role' => 'staff'])->assertFailed();
        $this->assertTrue($this->owner->fresh()->hasRole('owner'));
    }

    public function test_managers_cannot_change_the_team(): void
    {
        $manager = $this->member('manager');
        $staff = $this->member('staff');

        $this->refused(fn () => $this->team->invite($manager, 'X', 'x@example.com', StaffRole::Owner));
        $this->refused(fn () => $this->team->changeRole($manager, $staff, StaffRole::Owner));
        $this->refused(fn () => $this->team->remove($manager, $staff));
        $this->refused(fn () => $this->team->setPermission($manager, StaffRole::Manager, Ability::MenuEdit, false));
        $this->actingAs($manager);
        Livewire::test(RolePermissions::class)->assertForbidden();
    }

    public function test_removing_someone_takes_away_access_but_keeps_the_account(): void
    {
        $staff = $this->member('staff');
        $this->team->remove($this->owner, $staff);

        $this->assertModelExists($staff);
        $this->actingAs($staff->fresh())->get('/staff/orders')->assertForbidden();
        $this->get('/admin')->assertForbidden();
    }

    public function test_the_grid_changes_what_a_role_can_do_and_the_seeder_keeps_it(): void
    {
        $this->actingAs($this->owner);
        Livewire::test(RolePermissions::class)
            ->call('toggle', 'staff', Ability::OrdersManage->value)
            ->call('toggle', 'staff', Ability::MenuEdit->value);

        $this->seed(RolesAndPermissionsSeeder::class);

        $staff = $this->member('staff');
        $this->assertFalse($staff->can(Ability::OrdersManage->value));
        $this->assertTrue($staff->can(Ability::MenuEdit->value));
        $this->actingAs($staff)->get('/staff/orders')->assertForbidden();
    }

    public function test_owner_rider_and_team_permissions_are_locked(): void
    {
        $this->refused(fn () => $this->team->setPermission($this->owner, StaffRole::Owner, Ability::MenuEdit, false));
        $this->refused(fn () => $this->team->setPermission($this->owner, StaffRole::Rider, Ability::DashboardAccess, true));
        $this->refused(fn () => $this->team->setPermission($this->owner, StaffRole::Manager, Ability::TeamManage, true));
        $this->assertFalse(Role::findByName('manager')->hasPermissionTo(Ability::TeamManage->value));
    }

    public function test_riders_need_no_email_and_paused_riders_cannot_go_on_shift(): void
    {
        $this->actingAs($this->owner);
        Livewire::test(ManageTeam::class)
            ->callAction('addRider', ['name' => 'Carlos Ruiz', 'phone' => '(555) 014-7720', 'vehicle' => 'Bike'])
            ->assertHasNoFormErrors();
        $this->team->addRider($this->owner, 'Imran', '(555) 014-3312', 'Car');

        $carlos = User::query()->where('name', 'Carlos Ruiz')->sole();
        $this->assertNull($carlos->email);
        $this->get('/staff/availability')->assertInertia(fn ($page) => $page->has('riders', 2));

        $this->team->setRiderPaused($this->owner, $carlos, true);
        $this->get('/staff/availability')->assertInertia(fn ($page) => $page->has('riders', 1));
        $this->post("/staff/availability/riders/{$carlos->id}", ['on_shift' => true])->assertNotFound();
    }

    public function test_kitchen_staff_cannot_open_the_admin_orders_list(): void
    {
        $this->actingAs($this->member('kitchen'))->get('/admin/orders')->assertForbidden();
        $this->get('/staff/kitchen')->assertOk();
        $this->actingAs($this->member('staff'))->get('/admin/orders')->assertOk();
    }
}
