<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchEnginesTest extends TestCase
{
    use RefreshDatabase;

    public function test_nothing_is_listed_until_search_engines_are_allowed(): void
    {
        foreach (['/', '/menu', '/contact', '/policies/privacy', '/reservations'] as $url) {
            $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_once_allowed_the_public_website_can_be_listed(): void
    {
        config(['ember.search_engines' => true]);

        foreach (['/', '/menu', '/contact', '/policies/privacy', '/reservations'] as $url) {
            $this->get($url)->assertOk()->assertHeaderMissing('X-Robots-Tag');
        }
    }

    public function test_private_and_sign_in_pages_are_kept_out_of_search_even_when_allowed(): void
    {
        config(['ember.search_engines' => true]);

        // Signed out, /account and /checkout redirect to Sign in, which is kept out itself.
        foreach (['/login', '/register', '/forgot-password', '/admin/login', '/a-page-that-does-not-exist'] as $url) {
            $this->get($url)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('owner'));

        foreach (['/account', '/checkout', '/staff/orders', '/admin', '/admin/menu'] as $url) {
            $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }
}
