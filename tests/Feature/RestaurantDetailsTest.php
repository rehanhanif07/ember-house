<?php

namespace Tests\Feature;

use App\Filament\Pages\RestaurantDetails;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

class RestaurantDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_details_are_used_across_the_site(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::flush();

        Livewire::actingAs(User::factory()->create()->assignRole('manager'))->test(RestaurantDetails::class)
            ->set('form.address', '12 High Street')
            ->set('form.city_line', 'London SE1 7PB')
            ->set('form.phone', '020 7946 0123')
            ->set('form.email', 'Hello@Example.co.uk')
            ->set('form.social.Instagram', 'not a link')->call('save')->assertHasErrors('form.social.Instagram')
            ->set('form.social.Instagram', 'https://instagram.com/ember')
            ->set('form.getting_here.bus', '')
            ->call('save')->assertHasNoErrors();

        $this->assertSame('12 High Street', config('ember.address'));
        $this->assertSame('hello@example.co.uk', config('ember.email'));

        $this->get('/contact')->assertInertia(fn (Assert $p) => $p
            ->where('restaurant.address', '12 High Street')
            ->where('restaurant.cityLine', 'London SE1 7PB')
            ->where('restaurant.phone', '020 7946 0123')
            ->where('restaurant.social', ['Instagram' => 'https://instagram.com/ember'])
            ->where('restaurant.gettingHere.1.title', 'Accessibility'));
    }

    public function test_only_people_who_edit_the_website_open_it(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->actingAs(User::factory()->create()->assignRole('manager'))->get('/admin/restaurant')->assertOk()->assertSee('Getting here');
        $this->actingAs(User::factory()->create()->assignRole('staff'))->get('/admin/restaurant')->assertForbidden();
    }
}
