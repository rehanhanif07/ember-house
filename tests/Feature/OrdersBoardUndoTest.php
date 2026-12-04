<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderUpdate;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OrdersBoardUndoTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->staff = User::factory()->create()->assignRole('staff');
    }

    private function order(): Order
    {
        return User::factory()->create()->orders()->create([
            'status' => OrderStatus::Received, 'fulfilment' => 'pickup', 'contact_name' => 'Ayesha Khan', 'contact_phone' => '555', 'contact_email' => 'a@example.com',
            'payment_method' => 'cash', 'payment_status' => 'unpaid', 'subtotal' => 20, 'discount' => 0, 'delivery_fee' => 0, 'service_fee' => 0, 'tax' => 0,
            'tip_percent' => 0, 'tip' => 0, 'total' => 20, 'placed_at' => now(),
        ])->refresh();
    }

    public function test_an_accept_can_be_undone_for_two_minutes_without_telling_the_customer(): void
    {
        Notification::fake();
        $order = $this->order();
        $this->actingAs($this->staff)->post("/staff/orders/{$order->number}/accept", ['prep_minutes' => 20])->assertSessionHasNoErrors();

        $this->travel(110)->seconds();
        $this->post("/staff/orders/{$order->number}/undo")->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(OrderStatus::Received, $order->status);
        $this->assertNull($order->preparing_at);
        $this->assertNull($order->prep_minutes);
        Notification::assertNothingSent();

        // Accepted again, then too late to undo.
        $this->post("/staff/orders/{$order->number}/accept", ['prep_minutes' => 15]);
        $this->travel(121)->seconds();
        $this->post("/staff/orders/{$order->number}/undo")->assertSessionHasErrors('board');
        $this->assertSame(OrderStatus::Preparing, $order->fresh()->status);
    }

    public function test_a_preparing_order_can_be_cancelled_from_the_board(): void
    {
        Notification::fake();
        $order = $this->order();
        $this->actingAs($this->staff)->post("/staff/orders/{$order->number}/accept", ['prep_minutes' => 20]);

        $this->post("/staff/orders/{$order->number}/cancel", ['reason' => 'Made up'])->assertSessionHasErrors('reason');
        $this->post("/staff/orders/{$order->number}/cancel", ['reason' => 'Item sold out'])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame('Item sold out', $order->rejection_reason);
        Notification::assertSentToTimes($order->user, OrderUpdate::class, 1);
    }

    public function test_ready_orders_and_new_orders_are_not_cancelled_or_undone_here(): void
    {
        $order = $this->order();
        $this->actingAs($this->staff)->post("/staff/orders/{$order->number}/undo")->assertSessionHasErrors('board');
        $this->post("/staff/orders/{$order->number}/cancel", ['reason' => 'Item sold out'])->assertSessionHasErrors('board');

        $order->moveTo(OrderStatus::Preparing);
        $order->moveTo(OrderStatus::Ready);
        $this->post("/staff/orders/{$order->number}/cancel", ['reason' => 'Item sold out'])->assertSessionHasErrors('board');
        $this->assertSame(OrderStatus::Ready, $order->fresh()->status);
    }

    public function test_kitchen_only_staff_cannot_use_them(): void
    {
        $order = $this->order();
        $order->moveTo(OrderStatus::Preparing);
        $kitchen = User::factory()->create()->assignRole('kitchen');

        $this->actingAs($kitchen)->post("/staff/orders/{$order->number}/undo")->assertForbidden();
        $this->post("/staff/orders/{$order->number}/cancel", ['reason' => 'Item sold out'])->assertForbidden();
        $this->assertSame(OrderStatus::Preparing, $order->fresh()->status);
    }

    public function test_the_board_says_how_long_undo_lasts(): void
    {
        $this->actingAs($this->staff)->get('/staff/orders')->assertInertia(fn ($p) => $p->where('undoSeconds', 120));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
