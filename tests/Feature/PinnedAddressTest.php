<?php

namespace Tests\Feature;

use App\Models\Dish;
use App\Models\Order;
use App\Models\User;
use App\Operations\Operations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Customers can drop a pin for a new address instead of relying on the typed one. */
class PinnedAddressTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Dish $dish;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ember.timezone' => 'UTC', 'cashier.key' => null, 'cashier.secret' => null]);
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        $this->customer = User::factory()->create();
        $this->dish = Dish::factory()->create(['price' => 20]);
        app(Operations::class)->save([...app(Operations::class)->all(), 'lat' => 31.5204, 'lng' => 74.3587, 'unit' => 'mi',
            'bands' => [['upto' => 1, 'fee' => 2.99], ['upto' => 3, 'fee' => 4.99]], 'road_factor' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dropping_a_pin_fills_in_the_address(): void
    {
        Http::fake(['*/reverse*' => Http::response(['address' => ['house_number' => '12', 'road' => 'Oak Avenue', 'city' => 'Springfield', 'postcode' => '62701']])]);

        $this->actingAs($this->customer)->getJson('/geo/reverse?lat=31.53&lng=74.36')
            ->assertOk()->assertExactJson(['line1' => '12 Oak Avenue', 'city' => 'Springfield', 'postcode' => '62701']);
        // The same spot again is answered from memory.
        RateLimiter::clear('nominatim');
        $this->getJson('/geo/reverse?lat=31.53&lng=74.36')->assertOk();
        Http::assertSentCount(1);

        $this->getJson('/geo/reverse?lat=200&lng=74')->assertUnprocessable();
        auth()->logout();
        $this->getJson('/geo/reverse?lat=31.53&lng=74.36')->assertUnauthorized();
    }

    public function test_the_pin_sets_the_fee_and_is_saved_without_looking_the_address_up(): void
    {
        Http::fake();
        $cart = [
            'lines' => [['dishId' => $this->dish->id, 'choiceIds' => [], 'qty' => 1, 'note' => null]],
            'fulfilment' => 'delivery', 'phone' => '5550102030', 'payment_method' => 'cash', 'tip_percent' => 0, 'save_address' => true,
            // About 2.8 miles north of the restaurant.
            'address' => ['line1' => '9 Mid Street', 'line2' => null, 'city' => 'Springfield', 'postcode' => '62701', 'latitude' => 31.5604, 'longitude' => 74.3587],
        ];

        $this->actingAs($this->customer)->postJson('/checkout/quote', $cart)->assertJson(['deliveryFee' => 4.99, 'deliveryDistance' => '2.8 mi']);
        $this->post('/checkout', $cart)->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame('31.5604000', $order->latitude);
        $this->assertSame('4.99', $order->delivery_fee);
        $this->assertSame('31.5604000', $this->customer->addresses()->sole()->latitude);
        Http::assertNothingSent();

        $this->post('/checkout', [...$cart, 'address' => [...$cart['address'], 'longitude' => null]])->assertSessionHasErrors('address.longitude');
    }

    public function test_an_address_saved_in_the_account_keeps_its_pin(): void
    {
        $this->actingAs($this->customer)->post('/account/addresses', [
            'line1' => '12 Oak Avenue', 'city' => 'Springfield', 'postcode' => '62701', 'latitude' => 31.5304, 'longitude' => 74.3587,
        ])->assertSessionHasNoErrors();

        $this->assertSame('31.5304000', $this->customer->addresses()->sole()->latitude);
        $this->get('/account?tab=addresses')->assertInertia(fn (Assert $p) => $p->where('map.lat', 31.5204));
        $this->get('/checkout')->assertInertia(fn (Assert $p) => $p->where('map.lng', 74.3587));
    }

    public function test_a_new_address_needs_a_pin_unless_that_is_switched_off(): void
    {
        Http::fake();
        $cart = [
            'lines' => [['dishId' => $this->dish->id, 'choiceIds' => [], 'qty' => 1, 'note' => null]],
            'fulfilment' => 'delivery', 'phone' => '5550102030', 'payment_method' => 'cash', 'tip_percent' => 0,
            'address' => ['line1' => '9 Mid Street', 'line2' => null, 'city' => 'Springfield', 'postcode' => '62701'],
        ];

        $this->actingAs($this->customer)->post('/checkout', $cart)->assertSessionHasErrors(['address.latitude' => 'Drop a pin on the map so the rider finds your door.']);
        $this->post('/account/addresses', ['line1' => '12 Oak Avenue', 'city' => 'Springfield', 'postcode' => '62701'])->assertSessionHasErrors('latitude');
        $this->get('/checkout')->assertInertia(fn (Assert $p) => $p->where('map.pinRequired', true));

        // A saved address from before still works without one.
        $saved = $this->customer->addresses()->create(['line1' => '9 Mid Street', 'city' => 'Springfield', 'postcode' => '62701', 'is_default' => true]);
        $this->post('/checkout', [...$cart, 'address' => null, 'address_id' => $saved->id])->assertSessionDoesntHaveErrors('address.latitude');

        app(Operations::class)->save([...app(Operations::class)->all(), 'pin_required' => false]);
        $this->post('/account/addresses', ['line1' => '12 Oak Avenue', 'city' => 'Springfield', 'postcode' => '62701'])->assertSessionHasNoErrors();
    }

    public function test_the_road_factor_stretches_the_straight_line(): void
    {
        Http::fake();
        // 2.8 miles in a straight line; by road about 3.6, past the last band (3 mi).
        app(Operations::class)->save([...app(Operations::class)->all(), 'road_factor' => 1.3]);
        $cart = [
            'lines' => [['dishId' => $this->dish->id, 'choiceIds' => [], 'qty' => 1, 'note' => null]],
            'fulfilment' => 'delivery', 'tip_percent' => 0,
            'address' => ['line1' => '9 Mid Street', 'line2' => null, 'city' => 'Springfield', 'postcode' => '62701', 'latitude' => 31.5604, 'longitude' => 74.3587],
        ];

        $this->actingAs($this->customer)->postJson('/checkout/quote', $cart)
            ->assertJson(['deliveryProblem' => 'Sorry, 9 Mid Street is about 3.6 mi away. We deliver up to 3 mi from the restaurant. You can choose pickup instead.']);
        $this->assertSame(1.3, app(Operations::class)->roadFactor());
    }
}
