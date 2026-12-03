<?php

namespace Tests\Feature;

use App\Filament\Pages\HoursAndDelivery;
use App\Models\Dish;
use App\Models\OperationsSettings;
use App\Models\Order;
use App\Models\User;
use App\Operations\Operations;
use App\Reservations\TableAvailability;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class HoursAndDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $customer;

    private Dish $dish;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['ember.timezone' => 'UTC', 'cashier.key' => null, 'cashier.secret' => null]);
        // Monday 7 Dec 2026, 1 pm.
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        $this->manager = User::factory()->create()->assignRole('manager');
        $this->customer = User::factory()->create();
        $this->dish = Dish::factory()->create(['price' => 10]);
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

    /** @param array<string, mixed> $overrides */
    private function cart(array $overrides = []): array
    {
        return [
            'lines' => [['dishId' => $this->dish->id, 'choiceIds' => [], 'qty' => 1, 'note' => null]],
            'fulfilment' => 'pickup', 'phone' => '5550102030', 'payment_method' => 'cash', 'tip_percent' => 0,
            'address' => ['line1' => '12 Oak Avenue', 'line2' => null, 'city' => 'Springfield', 'postcode' => '62701-1234'],
            ...$overrides,
        ];
    }

    private function quote(array $overrides = [])
    {
        return $this->actingAs($this->customer)->postJson('/checkout/quote', $this->cart($overrides))->assertOk();
    }

    public function test_the_page_saves_and_only_the_right_roles_get_in(): void
    {
        $this->actingAs($this->manager)->get('/admin/hours')->assertOk()->assertSee('Holiday hours')->assertDontSee('Unsaved changes');

        $page = Livewire::test(HoursAndDelivery::class)
            ->set('ops.tax', 'abc')->call('save')->assertHasErrors('ops.tax')
            ->set('ops.tax', '10')->call('choose', 'delivery_slot', 60)->call('choose', 'delivery_slot', 7)
            ->call('toggle', 'day.2')->set('ops.zips', '62701, 62702,62701')->assertSee('Unsaved changes')
            ->call('save')->assertHasNoErrors()->assertDontSee('Unsaved changes');

        $operations = app(Operations::class);
        $this->assertSame([10.0, 60, ['62701', '62702']], [(float) $operations->get('tax'), $operations->get('delivery_slot'), $operations->get('zips')]);
        $this->assertNull($operations->hoursOn(CarbonImmutable::parse('2026-12-08')));
        $this->assertSame(1, OperationsSettings::query()->count());

        $this->manager->syncRoles(['staff']);
        $page->call('save')->assertForbidden();
        $this->actingAs($this->manager->fresh())->get('/admin/hours')->assertForbidden();
    }

    public function test_fees_tax_and_minimum_reach_checkout(): void
    {
        $this->settings(['tax' => 10, 'service_fee' => 2, 'delivery_fee' => 5, 'free_over' => 100, 'min_order' => 15]);

        $this->quote()->assertJson(['tax' => 1, 'serviceFee' => 2, 'deliveryFee' => 0, 'minimumProblem' => null]);
        $this->assertNotNull($this->quote(['fulfilment' => 'delivery'])->assertJson(['deliveryFee' => 5])->json('minimumProblem'));
        $this->post('/checkout', $this->cart(['fulfilment' => 'delivery']))->assertSessionHasErrors('minimum');
    }

    public function test_delivery_only_goes_to_listed_zip_codes(): void
    {
        $this->settings(['zips' => ['62999']]);
        $this->actingAs($this->customer)->post('/checkout', $this->cart(['fulfilment' => 'delivery']))->assertSessionHasErrors('delivery_area');
        $this->assertSame(0, Order::query()->count());

        $this->settings(['zips' => ['62701']]);
        $this->post('/checkout', $this->cart(['fulfilment' => 'delivery']))->assertSessionHasNoErrors();
    }

    public function test_holidays_and_closed_days_stop_orders_and_bookings(): void
    {
        $this->assertNull($this->quote()->json('timeProblem'));
        $this->settings(['holidays' => [['name' => 'Staff party', 'date' => '2026-12-07', 'open' => false, 'from' => '12:00', 'to' => '20:00']]]);

        $this->assertNotNull($this->quote()->json('timeProblem'));
        $this->assertNotNull($this->quote(['scheduled_date' => '2026-12-07', 'scheduled_minutes' => 1080])->json('timeProblem'));
        $this->assertNull($this->quote(['scheduled_date' => '2026-12-08', 'scheduled_minutes' => 1080])->json('timeProblem'));
        $this->assertStringContainsString('closed', app(TableAvailability::class)->problem('2026-12-07', 1080, 2));
        $this->assertNull(app(TableAvailability::class)->problem('2026-12-08', 1080, 2));
        $this->get('/menu')->assertInertia(fn ($page) => $page->where('ordering.days.0', null)->where('ordering.days.1.opens', 720)->has('ordering.closedWindows', 8));
        $this->get('/')->assertInertia(fn ($page) => $page->where('restaurant.hours', ['Mon–Thu · 12 pm – 11 pm', 'Fri–Sun · 12 pm – 1 am', 'Staff party, Dec 7 · Closed']));
    }

    public function test_slot_lengths_follow_delivery_and_pickup(): void
    {
        $this->settings(['delivery_slot' => 60, 'pickup_slot' => 10]);
        $at = fn (int $minutes, string $how) => $this->quote(['fulfilment' => $how, 'scheduled_date' => '2026-12-08', 'scheduled_minutes' => $minutes])->json('timeProblem');

        $this->assertNull($at(1090, 'pickup'));
        $this->assertNotNull($at(1090, 'delivery'));
        $this->assertNull($at(1080, 'delivery'));
    }

    public function test_late_nights_keep_online_orders_before_midnight(): void
    {
        $operations = app(Operations::class);

        $this->assertSame(['opens' => 720, 'last' => 1305], $operations->orderingOn(CarbonImmutable::parse('2026-12-07')));
        $this->assertSame(['opens' => 720, 'closes' => 1500], $operations->hoursOn(CarbonImmutable::parse('2026-12-11')));
        $this->assertSame(['opens' => 720, 'last' => 1425], $operations->orderingOn(CarbonImmutable::parse('2026-12-11')));
    }

    public function test_closing_a_day_warns_about_orders_already_made(): void
    {
        $this->actingAs($this->customer)->post('/checkout', $this->cart(['scheduled_date' => '2026-12-08', 'scheduled_minutes' => 1080]))->assertSessionHasNoErrors();

        Livewire::actingAs($this->manager)->test(HoursAndDelivery::class)
            ->set('holiday.name', 'Closed')->set('holiday.date', '2026-12-01')->call('addHoliday')->assertHasErrors('holiday.date')
            ->set('holiday.date', '2026-12-08')->call('addHoliday')->assertHasNoErrors()
            ->call('save')->assertNotified('Some customers need a call');
    }
}
