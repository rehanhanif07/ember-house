<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Password, two-factor and deleting the account, all on Account → Profile and settings. */
class AccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_old_dashboard_and_settings_addresses_lead_to_the_account_page(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));

        $user = User::factory()->create();

        foreach (['/dashboard', '/settings', '/settings/profile', '/settings/security', '/settings/appearance'] as $old) {
            $this->actingAs($user)->get($old)->assertRedirect('/account?tab=profile');
        }
    }

    public function test_the_profile_tab_carries_the_security_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/account?tab=profile')->assertInertia(fn (Assert $p) => $p
            ->where('security.twoFactor', true)
            ->where('security.twoFactorEnabled', false)
            ->where('security.requiresConfirmation', true)
            ->where('security.unlocked', false)
            ->has('security.passwordRules'));

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->get('/account?tab=profile')->assertInertia(fn (Assert $p) => $p->where('security.unlocked', true));
    }

    public function test_two_factor_changes_ask_for_the_password_first_then_come_back(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('account.security'))->assertRedirect(route('password.confirm'));

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('account.security'))->assertRedirect('/account?tab=profile#security');
    }

    public function test_password_can_be_changed_with_the_current_one(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/account?tab=profile')
            ->put(route('user-password.update'), ['current_password' => 'wrong', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/account?tab=profile');

        $this->from('/account?tab=profile')
            ->put(route('user-password.update'), ['current_password' => 'password', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/account?tab=profile');

        $this->assertTrue(Hash::check('new-password-123', $user->refresh()->password));
        $this->get('/account?tab=profile')->assertInertia(fn (Assert $p) => $p->where('security.passwordSaved', true));
    }

    public function test_an_account_is_deleted_only_with_the_right_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/account?tab=profile')
            ->delete(route('profile.destroy'), ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password')
            ->assertRedirect('/account?tab=profile');
        $this->assertNotNull($user->fresh());

        $this->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));
        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_email_is_saved_in_lowercase_and_must_be_unique_whatever_the_case(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $user = User::factory()->create();

        $this->actingAs($user)->from('/account?tab=profile')
            ->patch(route('account.profile.update'), ['first_name' => 'Ayesha', 'email' => 'Taken@Example.com'])
            ->assertSessionHasErrors('email');

        $this->patch(route('account.profile.update'), ['first_name' => 'Ayesha', 'email' => 'Ayesha@Example.com'])
            ->assertSessionHasNoErrors();
        $this->assertSame('ayesha@example.com', $user->refresh()->email);
        $this->assertNull($user->email_verified_at);

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => 'AYESHA@example.com', 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
    }
}
