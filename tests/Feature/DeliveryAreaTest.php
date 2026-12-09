<?php

namespace Tests\Feature;

use App\Filament\Pages\HoursAndDelivery;
use App\Models\Dish;
use App\Models\Order;
use App\Models\User;
use App\Operations\Operations;
use App\Support\Money;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class DeliveryAreaTest extends TestCase
{
    use RefreshDatabase;

    /** The restaurant, and addresses about 0.7, 2.8 and 6.9 miles north of it. */
    private const PIN = ['lat' => 31.5204, 'lng' => 74.3587];

    private const NEAR = ['lat' => '31.5304', 'lon' => '74.3587'];

    private const MID = ['lat' => '31.5604', 'lon' => '74.3587'];

    private const FAR = ['lat' => '31.6204', 'lon' => '74.3587'];

    private const BANDS = [['upto' => 1, 'fee' => 2.99], ['upto' => 3, 'fee' => 4.99], ['upto' => 5, 'fee' => 6.99]];

    private User $customer;

    private Dish $dish;

    /** Set to make the map service stop answering. */
    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['ember.timezone' => 'UTC', 'cashier.key' => null, 'cashier.secret' => null]);
        // Monday 7 Dec 2026, 1 pm: open.
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        Sleep::fake();
        $this->customer = User::factory()->create();
        // Under the free delivery amount.
        $this->dish = Dish::factory()->create(['price' => 20]);
        $this->settings(['road_factor' => 1, 'pin_required' => false]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $changes */
    private function settings(array $changes): void
    {
        app(Operations::class)->save([...app(Operations::class)->all(), ...$changes]);
    }

    /** @return array<string, mixed> */
    private function cart(string $street, string $zip): array
    {
        // Each lookup is a new second, as it would be between two customers.
        RateLimiter::clear('nominatim');

        return [
            'lines' => [['dishId' => $this->dish->id, 'choiceIds' => [], 'qty' => 1, 'note' => null]],
            'fulfilment' => 'delivery', 'phone' => '5550102030', 'payment_method' => 'cash', 'tip_percent' => 0,
            'address' => ['line1' => $street, 'line2' => null, 'city' => 'Springfield', 'postcode' => $zip],
            'save_address' => true,
        ];
    }

    private function order(string $street = '12 Oak Avenue', string $zip = '62701'): TestResponse
    {
        return $this->actingAs($this->customer)->post('/checkout', $this->cart($street, $zip));
    }

    private function quote(string $street = '12 Oak Avenue', string $zip = '62701'): TestResponse
    {
        return $this->actingAs($this->customer)->postJson('/checkout/quote', $this->cart($street, $zip))->assertOk();
    }

    private function fakeMap(): void
    {
        Http::fake(fn (Request $r) => $this->down ? Http::response('', 503) : Http::response(match (true) {
            str_contains($r['q'], 'Far Road') => [self::FAR],
            str_contains($r['q'], 'Mid Street') => [self::MID],
            str_contains($r['q'], 'Nowhere') => [],
            default => [self::NEAR],
        }));
    }

    public function test_the_distance_picks_the_fee_and_beyond_the_last_band_is_refused(): void
    {
        $this->fakeMap();
        $this->settings(['bands' => self::BANDS, 'unit' => 'mi', ...self::PIN]);

        $this->quote()->assertJson(['deliveryFee' => 2.99, 'deliveryFeeKnown' => true, 'deliveryDistance' => '0.7 mi', 'deliveryProblem' => null]);
        $this->quote('9 Mid Street')->assertJson(['deliveryFee' => 4.99, 'deliveryDistance' => '2.8 mi']);
        $this->quote('3 Far Road')->assertJson(['deliveryProblem' => 'Sorry, 3 Far Road is about 6.9 mi away. We deliver up to 5 mi from the restaurant. You can choose pickup instead.']);

        $this->order('9 Mid Street')->assertSessionHasNoErrors();
        $this->assertSame('4.99', Order::query()->sole()->delivery_fee);
        $this->order('3 Far Road')->assertSessionHasErrors('delivery_area');
        $this->assertSame(1, Order::query()->count());
        // A refused address isn't saved to the account.
        $this->assertSame(['9 Mid Street'], $this->customer->addresses()->pluck('line1')->all());

        Http::assertSent(fn (Request $r) => str_contains($r->header('User-Agent')[0] ?? '', 'address check') && $r['viewbox'] !== null);
    }

    public function test_kilometres_and_free_delivery(): void
    {
        $this->fakeMap();
        $this->settings(['bands' => [['upto' => 5, 'fee' => 3], ['upto' => 12, 'fee' => 5]], 'unit' => 'km', ...self::PIN]);

        $this->quote('3 Far Road')->assertJson(['deliveryFee' => 5, 'deliveryDistance' => '11.1 km', 'deliveryProblem' => null]);

        $this->settings(['free_over' => 15]);
        $this->quote('3 Far Road')->assertJson(['deliveryFee' => 0, 'freeDelivery' => true]);
    }

    public function test_before_the_address_is_in_the_nearest_fee_is_a_from_price(): void
    {
        Http::fake();
        $this->settings(['bands' => self::BANDS, ...self::PIN]);
        $cart = $this->cart('', '');
        unset($cart['address']);

        $this->actingAs($this->customer)->postJson('/checkout/quote', $cart)->assertJson(['deliveryFee' => 2.99, 'deliveryFeeKnown' => false]);
        $this->get('/menu')->assertInertia(fn ($p) => $p->where('ordering.deliveryFee', 2.99)->where('ordering.deliveryFeeFrom', true));
        Http::assertNothingSent();
    }

    public function test_each_address_is_looked_up_once(): void
    {
        $this->fakeMap();
        $this->settings(['bands' => self::BANDS, ...self::PIN]);

        $this->quote();
        $this->order()->assertSessionHasNoErrors();

        Http::assertSentCount(1);
    }

    public function test_the_zip_list_decides_when_the_map_cant_help_and_the_highest_fee_applies(): void
    {
        $this->settings(['bands' => self::BANDS, ...self::PIN, 'zips' => ['62701']]);

        // Not on the map.
        $this->fakeMap();
        $this->order('1 Nowhere Lane', '62999')->assertSessionHasErrors(['delivery_area' => 'Sorry, we don’t deliver to 62999 yet. You can choose pickup instead.']);
        $this->quote('1 Nowhere Lane')->assertJson(['deliveryFee' => 6.99, 'deliveryDistance' => null, 'deliveryProblem' => null]);

        // The service is down.
        $this->down = true;
        $this->order('3 Far Road')->assertSessionHasNoErrors();

        // Busy: one wait for the next second, then the ZIP list.
        $this->down = false;
        $this->actingAs($this->customer);
        $cart = [...$this->cart('5 Far Road', '62701'), 'save_address' => false];
        RateLimiter::hit('nominatim');
        $this->post('/checkout', $cart)->assertSessionHasNoErrors();
        Sleep::assertSleptTimes(1);
    }

    public function test_without_a_map_pin_nothing_is_looked_up(): void
    {
        Http::fake();
        $this->settings(['zips' => ['62701'], 'delivery_fee' => 3.5]);

        $this->quote()->assertJson(['deliveryFee' => 3.5, 'deliveryFeeKnown' => true]);
        $this->order()->assertSessionHasNoErrors();
        Http::assertNothingSent();
        $this->assertNull(Order::query()->sole()->latitude);
    }

    public function test_the_spot_is_saved_on_the_order_and_a_saved_address_is_never_looked_up_again(): void
    {
        $this->fakeMap();
        // A pin without bands: a flat fee, but the rider still gets a map.
        $this->settings(['zips' => [], 'delivery_fee' => 3.5, ...self::PIN]);

        $this->order('9 Mid Street')->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $this->assertSame('31.5604000', $order->latitude);
        $this->assertSame('74.3587000', $order->longitude);
        $address = $this->customer->addresses()->sole();
        $this->assertSame('31.5604000', $address->latitude);
        $this->assertSame('3.50', $order->delivery_fee);

        // Next time, by its saved id: no lookup at all, even after the remembered answer is gone.
        Cache::flush();
        Http::fake();
        $this->actingAs($this->customer)->post('/checkout', [...$this->cart('', ''), 'address' => null, 'address_id' => $address->id])->assertSessionHasNoErrors();
        Http::assertNothingSent();
        $this->assertSame('31.5604000', Order::query()->latest('id')->first()->latitude);
    }

    public function test_managers_set_the_bands_unit_pin_and_currency(): void
    {
        Http::fake(['*' => Http::response([['lat' => '31.52041234', 'lon' => '74.35871234']])]);
        $page = Livewire::actingAs(User::factory()->create()->assignRole('manager'))->test(HoursAndDelivery::class);

        $page->call('addBand')->set('ops.bands.0.fee', '2.5')->set('ops.lat', '')->set('ops.lng', '')->call('save')
            ->assertHasErrors(['ops.lat' => 'Set where the restaurant is first.']);

        $page->call('findPin')->assertSet('ops.lat', '31.520412')->assertSet('ops.lng', '74.358712')
            ->call('addBand')->assertSet('ops.bands.1.upto', '6')->set('ops.bands.1.upto', '3')
            ->call('save')->assertHasErrors('ops.bands.1.upto')
            ->set('ops.bands.1.upto', '1.5')->set('ops.bands.1.fee', '1.99')
            ->call('setUnit', 'km')->set('ops.currency', '12')->call('save')->assertHasErrors('ops.currency')
            ->set('ops.currency', 'Rs')->call('save')->assertHasNoErrors()
            ->assertSee('up to 3 km away');

        $operations = app(Operations::class);
        $this->assertSame([['upto' => 1.5, 'fee' => 1.99], ['upto' => 3.0, 'fee' => 2.5]], $operations->bands());
        $this->assertSame('km', $operations->unit());
        $this->assertSame(['lat' => 31.520412, 'lng' => 74.358712], $operations->pin());

        $page->call('removeBand', 0)->call('removeBand', 0)->call('save')->assertHasNoErrors();
        $this->assertSame([], app(Operations::class)->bands());
    }

    public function test_the_contact_page_shows_the_map_and_the_delivery_area(): void
    {
        $this->get('/contact')->assertInertia(fn ($p) => $p->where('map', null)->where('deliveryArea', null));

        $this->settings(['bands' => self::BANDS, 'unit' => 'mi', ...self::PIN]);
        $this->get('/contact')->assertInertia(fn ($p) => $p
            ->where('map.lat', 31.5204)
            ->where('map.tiles', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png')
            ->where('deliveryArea', 'We deliver up to 5 mi from the restaurant, for $2.99 to $6.99 depending on distance. The exact fee is shown at checkout.'));
    }

    public function test_the_currency_sign_shows_everywhere(): void
    {
        $this->settings(['currency' => 'Rs', 'min_order' => 1500]);

        $this->get('/menu')->assertInertia(fn ($p) => $p->where('currency', 'Rs'));
        $this->quote()->assertJson(['minimumProblem' => 'Delivery orders start at Rs 1,500.00. Add a little more, or choose pickup.']);

        $this->settings(['currency' => '£']);
        $this->assertSame('£12.50', Money::format(12.5));
        $this->assertSame('-£3.00', Money::format(-3));
    }
}
