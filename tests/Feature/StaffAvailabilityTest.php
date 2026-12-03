<?php

namespace Tests\Feature;

use App\Enums\DishStatus;
use App\Enums\OnlineStatus;
use App\Enums\OrderStatus;
use App\Models\Dish;
use App\Models\OnlineOrdering;
use App\Models\Order;
use App\Models\OrderWindow;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private Dish $dish;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['ember.timezone' => 'UTC', 'cashier.key' => null, 'cashier.secret' => null]);
        // Monday 7 Dec 2026, 1 pm.
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        $this->dish = Dish::factory()->create(['price' => 20]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function member(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    /** @param array<string, mixed> $overrides */
    private function placeOrder(array $overrides = []): TestResponse
    {
        return $this->actingAs(User::factory()->create())->post('/checkout', [
            'lines' => [['dishId' => $this->dish->id, 'choiceIds' => [], 'qty' => 1]],
            'fulfilment' => 'pickup',
            'phone' => '(555) 010-2030',
            'payment_method' => 'cash',
            ...$overrides,
        ]);
    }

    public function test_every_staff_screen_opens_for_the_right_roles(): void
    {
        foreach (['owner', 'manager', 'staff'] as $role) {
            $user = $this->member($role);

            foreach (['availability', 'orders', 'kitchen'] as $screen) {
                $this->actingAs($user)->get("/staff/$screen")->assertOk()
                    ->assertInertia(fn (Assert $page) => $page->component("staff/$screen")->where('today.online.status', 'open'));
            }
        }

        $kitchen = $this->member('kitchen');
        $this->actingAs($kitchen)->get('/staff/kitchen')->assertOk();
        $this->actingAs($kitchen)->get('/staff/orders')->assertForbidden();
        $this->actingAs($this->member('rider'))->get('/staff/availability')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/staff/availability')->assertForbidden();
    }

    public function test_kitchen_staff_can_mark_dishes_sold_out_but_not_change_ordering(): void
    {
        $kitchen = $this->member('kitchen');

        $this->actingAs($kitchen)->get('/staff/availability')
            ->assertInertia(fn (Assert $page) => $page->where('canManageOrders', false)->where('slots', [])->has('menu', 1));
        $this->actingAs($kitchen)->post("/staff/availability/dishes/{$this->dish->id}", ['available' => false]);
        $this->assertSame(DishStatus::SoldOut, $this->dish->fresh()->status);
        $this->actingAs($kitchen)->post("/staff/availability/dishes/{$this->dish->id}", ['available' => true]);
        $this->assertSame(DishStatus::Available, $this->dish->fresh()->status);

        $this->actingAs($kitchen)->post('/staff/availability/online', ['status' => 'paused'])->assertForbidden();
        $this->actingAs($kitchen)->post('/staff/availability/slots', ['minutes' => 1080, 'paused' => true])->assertForbidden();
    }

    public function test_the_switch_never_reveals_a_hidden_dish(): void
    {
        $hidden = Dish::factory()->hidden()->create();

        $this->actingAs($this->member('staff'))->post("/staff/availability/dishes/{$hidden->id}", ['available' => true]);

        $this->assertSame(DishStatus::Hidden, $hidden->fresh()->status);
    }

    public function test_pausing_blocks_new_orders_until_it_is_opened_again(): void
    {
        $staff = $this->member('staff');

        $this->actingAs($staff)->post('/staff/availability/online', ['status' => 'paused']);
        $this->get('/menu')->assertInertia(fn (Assert $page) => $page->where('ordering.paused', true));
        $this->placeOrder()->assertSessionHasErrors('scheduled_minutes');
        $this->placeOrder(['scheduled_date' => '2026-12-08', 'scheduled_minutes' => 1080])->assertSessionHasErrors('scheduled_minutes');
        $this->assertDatabaseCount('orders', 0);

        $this->actingAs($staff)->post('/staff/availability/online', ['status' => 'open']);
        $this->placeOrder()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('online_ordering', 1);
    }

    public function test_busy_makes_quoted_times_longer_and_the_order_remembers_it(): void
    {
        $staff = $this->member('staff');

        $this->actingAs($staff)->post('/staff/availability/online', ['status' => 'busy']);
        $this->get('/menu')->assertInertia(fn (Assert $page) => $page->where('ordering.deliveryEta', '40–50 min'));

        $this->placeOrder()->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $this->assertSame(15, $order->extra_minutes);
        $this->actingAs($order->user)->get("/orders/{$order->number}")
            ->assertInertia(fn (Assert $page) => $page->where('tracking.minutesLeft', 35));

        $this->actingAs($staff)->post('/staff/availability/online', ['extra_minutes' => 0]);
        $this->assertSame(OnlineStatus::Open, OnlineOrdering::current()->status);
        $this->assertSame(15, $order->fresh()->extra_minutes);
    }

    public function test_a_full_window_takes_no_more_scheduled_orders(): void
    {
        $at = fn (int $minutes) => ['scheduled_date' => '2026-12-07', 'scheduled_minutes' => $minutes];
        $this->actingAs($this->member('staff'))->post('/staff/availability/slots', ['minutes' => 1080, 'limit' => 1])->assertSessionHasNoErrors();

        $this->placeOrder($at(1080))->assertSessionHasNoErrors();
        // 6:15 pm is in the same 6:00–6:30 window; 6:30 isn't.
        $this->placeOrder($at(1095))->assertSessionHasErrors('scheduled_minutes');
        $this->placeOrder($at(1110))->assertSessionHasNoErrors();
        $this->placeOrder()->assertSessionHasNoErrors();

        $this->get('/menu')->assertInertia(fn (Assert $page) => $page->where('ordering.closedWindows.0', [1080])->where('ordering.closedWindows.1', []));

        // Cancelling gives the place back.
        Order::query()->whereNotNull('scheduled_for')->orderBy('scheduled_for')->first()->moveTo(OrderStatus::Cancelled);
        $this->placeOrder($at(1095))->assertSessionHasNoErrors();
    }

    public function test_pausing_a_slot_closes_it_for_today_only(): void
    {
        $staff = $this->member('staff');
        $this->actingAs($staff)->post('/staff/availability/slots', ['minutes' => 1080, 'paused' => true]);

        $this->placeOrder(['scheduled_date' => '2026-12-07', 'scheduled_minutes' => 1080])->assertSessionHasErrors('scheduled_minutes');
        $this->placeOrder(['scheduled_date' => '2026-12-08', 'scheduled_minutes' => 1080])->assertSessionHasNoErrors();

        $this->actingAs($staff)->post('/staff/availability/slots', ['minutes' => 1080, 'paused' => false]);
        $this->assertFalse(OrderWindow::query()->sole()->is_paused);
        $this->actingAs($staff)->post('/staff/availability/slots', ['minutes' => 1085, 'paused' => true])->assertSessionHasErrors('minutes');
    }

    public function test_only_free_riders_on_shift_can_take_a_delivery(): void
    {
        $staff = $this->member('staff');
        $rider = $this->member('rider');
        $orders = [];

        foreach ([1, 2] as $_) {
            $this->placeOrder(['fulfilment' => 'delivery', 'address' => ['line1' => '1 Main', 'city' => 'Springfield', 'postcode' => '62701']])->assertSessionHasNoErrors();
            $order = Order::query()->latest('id')->first();
            $this->actingAs($staff)->post("/staff/orders/{$order->number}/accept", ['prep_minutes' => 20]);
            $this->actingAs($staff)->post("/staff/orders/{$order->number}/ready");
            $orders[] = $order;
        }

        $assign = fn (Order $o) => $this->actingAs($staff)->post("/staff/orders/{$o->number}/rider", ['rider_id' => $rider->id]);

        $assign($orders[0])->assertSessionHasErrors('board');
        $this->actingAs($staff)->post("/staff/availability/riders/{$rider->id}", ['on_shift' => true]);
        $assign($orders[0])->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::OutForDelivery, $orders[0]->fresh()->status);
        $assign($orders[1])->assertSessionHasErrors('board');

        $this->actingAs($staff)->post("/staff/availability/riders/{$rider->id}", ['on_shift' => false])->assertSessionHasErrors('board');
        $this->actingAs($staff)->post("/staff/orders/{$orders[0]->number}/complete");
        $this->actingAs($staff)->post("/staff/availability/riders/{$rider->id}", ['on_shift' => false])->assertSessionHasNoErrors();
        $this->assertFalse($rider->fresh()->on_shift);

        $this->actingAs($staff)->post("/staff/availability/riders/{$staff->id}", ['on_shift' => true])->assertNotFound();
    }
}
