<?php

namespace Tests\Feature;

use App\Geo\Geocoder;
use App\Models\User;
use App\Operations\Operations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** With a Geoapify key: suggestions while typing, and lookups through Geoapify. */
class GeoapifyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.geoapify.key' => 'test-key', 'ember.country' => 'gb']);
        app(Operations::class)->save([...app(Operations::class)->all(), 'lat' => 51.5074, 'lng' => -0.1278]);
    }

    public function test_addresses_are_suggested_near_the_restaurant_in_the_country(): void
    {
        Http::fake(['api.geoapify.com/v1/geocode/autocomplete*' => Http::response(['results' => [
            ['formatted' => '10 Downing Street, London SW1A 2AA', 'housenumber' => '10', 'street' => 'Downing Street', 'city' => 'London', 'postcode' => 'SW1A 2AA', 'lat' => 51.5034, 'lon' => -0.1276],
        ]])]);

        $this->actingAs(User::factory()->create())->getJson('/geo/suggest?q=10 Downing')
            ->assertOk()
            ->assertExactJson([['label' => '10 Downing Street, London SW1A 2AA', 'line1' => '10 Downing Street', 'city' => 'London', 'postcode' => 'SW1A 2AA', 'lat' => 51.5034, 'lng' => -0.1276]]);

        Http::assertSent(fn (Request $r) => $r['filter'] === 'countrycode:gb' && $r['bias'] === 'proximity:-0.1278,51.5074' && $r['apiKey'] === 'test-key');

        // Asked once, then remembered; too short asks nothing.
        $this->getJson('/geo/suggest?q=10 downing')->assertOk();
        $this->getJson('/geo/suggest?q=10')->assertOk()->assertExactJson([]);
        Http::assertSentCount(1);
    }

    public function test_pages_know_suggestions_are_on(): void
    {
        $this->actingAs(User::factory()->create())->get('/checkout')->assertInertia(fn (Assert $p) => $p->where('map.suggest', true));

        config(['services.geoapify.key' => null]);
        $this->get('/checkout')->assertInertia(fn (Assert $p) => $p->where('map.suggest', false));
        $this->assertSame([], app(Geocoder::class)->suggest('10 Downing Street'));
    }

    public function test_lookups_and_pins_use_geoapify_when_set(): void
    {
        Http::fake([
            'api.geoapify.com/v1/geocode/search*' => Http::response(['results' => [['lat' => 51.5034, 'lon' => -0.1276]]]),
            'api.geoapify.com/v1/geocode/reverse*' => Http::response(['results' => [['housenumber' => '10', 'street' => 'Downing Street', 'city' => 'London', 'postcode' => 'SW1A 2AA']]]),
        ]);

        $this->assertSame(['lat' => 51.5034, 'lng' => -0.1276], app(Geocoder::class)->find('10 Downing Street, London'));
        $this->assertSame(['line1' => '10 Downing Street', 'city' => 'London', 'postcode' => 'SW1A 2AA'], app(Geocoder::class)->reverse(51.5034, -0.1276));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'nominatim'));
    }
}
