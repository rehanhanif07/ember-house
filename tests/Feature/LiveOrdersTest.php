<?php

namespace Tests\Feature;

use App\Broadcasting\OrderChannel;
use App\Broadcasting\StaffOrdersChannel;
use App\Enums\OrderStatus;
use App\Events\OrderChanged;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class LiveOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withoutDefer();
    }

    /** @param array<string, mixed> $overrides */
    private function order(array $overrides = []): Order
    {
        return User::factory()->create()->orders()->create([
            'status' => OrderStatus::Received, 'fulfilment' => 'pickup', 'contact_name' => 'Ayesha', 'contact_phone' => '555', 'contact_email' => 'a@example.com',
            'payment_method' => 'cash', 'payment_status' => 'unpaid', 'subtotal' => 10, 'discount' => 0, 'delivery_fee' => 0, 'service_fee' => 0, 'tax' => 0,
            'tip_percent' => 0, 'tip' => 0, 'total' => 10, 'placed_at' => now(), ...$overrides,
        ])->refresh();
    }

    public function test_screens_hear_about_new_orders_and_status_changes(): void
    {
        Event::fake([OrderChanged::class]);
        $order = $this->order();
        Event::assertDispatchedTimes(OrderChanged::class, 1);

        $order->moveTo(OrderStatus::Preparing);
        $order->forceFill(['rating' => 5])->save();
        Event::assertDispatchedTimes(OrderChanged::class, 2);
        Event::assertDispatched(OrderChanged::class, fn (OrderChanged $e) => $e->number === $order->number);
    }

    public function test_unpaid_card_orders_and_rolled_back_orders_stay_quiet(): void
    {
        Event::fake([OrderChanged::class]);
        $this->order(['status' => OrderStatus::AwaitingPayment, 'payment_method' => 'card']);
        rescue(fn () => DB::transaction(function () {
            $this->order();
            throw new \RuntimeException('Nope');
        }), report: false);

        Event::assertNotDispatched(OrderChanged::class);
    }

    public function test_a_stopped_websocket_server_is_not_tried_again_straight_away(): void
    {
        $tries = 0;
        Event::listen(OrderChanged::class, function () use (&$tries) {
            $tries++;
            throw new \RuntimeException('Reverb is down');
        });

        $order = $this->order();
        $order->moveTo(OrderStatus::Preparing);
        $this->assertSame(1, $tries);
        $this->assertSame(OrderStatus::Preparing, $order->fresh()->status);

        $this->travel(31)->seconds();
        $order->moveTo(OrderStatus::Ready);
        $this->assertSame(2, $tries);
    }

    public function test_the_message_carries_no_customer_details(): void
    {
        $event = new OrderChanged('EH-10001');

        $this->assertSame(['number' => 'EH-10001'], get_object_vars($event));
        $this->assertSame(['private-orders', 'private-order.EH-10001'], array_map('strval', $event->broadcastOn()));
    }

    public function test_only_the_right_people_can_listen(): void
    {
        $order = $this->order();
        $staff = new StaffOrdersChannel;

        foreach (['owner', 'manager', 'staff', 'kitchen'] as $role) {
            $this->assertTrue($staff->join(User::factory()->create()->assignRole($role)), $role);
        }

        $this->assertFalse($staff->join(User::factory()->create()->assignRole('rider')));
        $this->assertFalse($staff->join($order->user));

        $one = new OrderChannel;
        $this->assertTrue($one->join($order->user, $order->number));
        $this->assertFalse($one->join(User::factory()->create(), $order->number));
        $this->assertFalse($one->join($order->user, 'EH-1'));
    }

    public function test_every_staff_page_has_the_waiting_orders_and_the_kitchen_count(): void
    {
        $now = $this->order();
        $soon = $this->order(['scheduled_for' => now()->addMinutes(20)]);
        $this->order(['scheduled_for' => now()->addDays(2)]);
        $this->order(['status' => OrderStatus::Preparing]);

        $this->actingAs(User::factory()->create()->assignRole('staff'));

        foreach (['orders', 'kitchen', 'availability', 'today'] as $page) {
            $this->get("/staff/{$page}")->assertInertia(fn ($p) => $p->where('today.waiting', [$now->number, $soon->number])->where('today.cooking', 1));
        }
    }
}
