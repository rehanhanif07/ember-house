<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\User;
use App\Reservations\TableAvailability;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffTodayTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['ember.timezone' => 'UTC', 'cashier.key' => null, 'cashier.secret' => null]);
        // Monday 7 Dec 2026, 1 pm.
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        $this->staff = User::factory()->create()->assignRole('staff');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $overrides */
    private function booking(array $overrides = []): Reservation
    {
        return Reservation::query()->create([
            'user_id' => User::factory()->create()->id,
            'party_size' => 4,
            'starts_at' => '2026-12-07 18:00',
            'status' => ReservationStatus::Confirmed,
            'seating' => 'any',
            'contact_name' => 'Ayesha Khan',
            'contact_phone' => '(555) 010-2030',
            'contact_email' => 'ayesha@example.com',
            ...$overrides,
        ])->refresh();
    }

    private function scheduleOrder(string $date, int $minutes, int $qty = 1): Order
    {
        $dish = Dish::factory()->create(['price' => 10]);

        $this->actingAs(User::factory()->create())->post('/checkout', [
            'lines' => [['dishId' => $dish->id, 'choiceIds' => [], 'qty' => $qty]],
            'fulfilment' => 'pickup',
            'phone' => '(555) 010-2030',
            'payment_method' => 'cash',
            'scheduled_date' => $date,
            'scheduled_minutes' => $minutes,
        ])->assertSessionHasNoErrors();

        return Order::query()->latest('id')->first();
    }

    private function move(Reservation $r, string $status): TestResponse
    {
        return $this->actingAs($this->staff)->post("/staff/today/bookings/{$r->reference}", ['status' => $status]);
    }

    public function test_it_lists_only_todays_scheduled_orders_and_bookings(): void
    {
        $order = $this->scheduleOrder('2026-12-07', 18 * 60);
        $this->scheduleOrder('2026-12-08', 18 * 60);
        $this->booking();
        $this->booking(['party_size' => 2, 'status' => ReservationStatus::NoShow]);
        $this->booking(['status' => ReservationStatus::Cancelled]);
        $this->booking(['starts_at' => '2026-12-08 18:00']);

        $this->actingAs($this->staff)->get('/staff/today')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('staff/today')
            ->has('scheduled', 1)
            ->where('scheduled.0.number', $order->number)
            ->where('scheduled.0.cookAt', '5:35 pm')
            ->where('today.scheduledWaiting', 1)
            ->has('bookings', 2)
            ->where('expected', ['bookings' => 1, 'guests' => 4]));
    }

    public function test_starting_a_scheduled_order_sends_it_to_the_kitchen(): void
    {
        $order = $this->scheduleOrder('2026-12-07', 18 * 60);

        $this->actingAs($this->staff)->post("/staff/kitchen/{$order->number}/start");

        $this->assertSame(OrderStatus::Preparing, $order->fresh()->status);
        $this->get('/staff/today')->assertInertia(fn (Assert $page) => $page
            ->where('scheduled.0.statusLabel', 'In the kitchen')
            ->where('today.scheduledWaiting', 0));
    }

    public function test_large_orders_start_earlier_and_reach_the_kitchen_in_time(): void
    {
        $order = $this->scheduleOrder('2026-12-08', 18 * 60, 15);
        $this->assertTrue($order->isLarge());
        $this->assertSame('17:20', $order->cookingStartsAt()->format('H:i'));

        Carbon::setTestNow(Carbon::parse('2026-12-08 17:20', 'UTC'));
        $this->actingAs($this->staff)->get('/staff/kitchen')->assertInertia(fn (Assert $page) => $page->has('upNext', 1));
    }

    public function test_a_booking_moves_from_booked_to_finished(): void
    {
        $r = $this->booking();

        foreach (['arrived', 'seated', 'completed'] as $status) {
            $this->move($r, $status)->assertSessionHasNoErrors();
            $this->assertSame($status, $r->fresh()->status->value);
        }

        $this->assertNotNull($r->fresh()->seated_at);
        $this->move($r, 'seated')->assertSessionHasErrors('board');
        $this->assertSame(ReservationStatus::Completed, $r->fresh()->status);
    }

    public function test_steps_cannot_be_skipped_and_no_show_waits_for_the_table_time(): void
    {
        $r = $this->booking();

        $this->move($r, 'completed')->assertSessionHasErrors('board');
        $this->move($r, 'cancelled')->assertSessionHasErrors('board');
        $this->move($r, 'no_show')->assertSessionHasErrors('board');
        $this->assertSame(ReservationStatus::Confirmed, $r->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-12-07 18:16', 'UTC'));
        $this->move($r, 'no_show')->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::NoShow, $r->fresh()->status);
    }

    public function test_guests_who_have_arrived_still_hold_their_seats(): void
    {
        config(['ember.reservations.tables' => [['name' => 'Tables', 'seats' => 4, 'count' => 1]]]);
        $this->move($this->booking(), 'arrived');

        $this->assertNotNull(app(TableAvailability::class)->problem('2026-12-07', 18 * 60, 1));
    }

    public function test_kitchen_staff_and_customers_cannot_open_it(): void
    {
        $r = $this->booking();

        foreach ([User::factory()->create()->assignRole('kitchen'), User::factory()->create()] as $user) {
            $this->actingAs($user)->get('/staff/today')->assertForbidden();
            $this->actingAs($user)->post("/staff/today/bookings/{$r->reference}", ['status' => 'arrived'])->assertForbidden();
        }
    }
}
