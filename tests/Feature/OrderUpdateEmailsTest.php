<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderRefunded;
use App\Notifications\OrderUpdate;
use App\Orders\CancelOrder;
use App\Refunds\RefundException;
use App\Refunds\StripeRefunds;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use Stripe\Exception\InvalidRequestException;
use Stripe\Refund;
use Tests\TestCase;

class OrderUpdateEmailsTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->customer = User::factory()->create(['name' => 'Ayesha Khan']);
    }

    /** @param array<string, mixed> $overrides */
    private function order(array $overrides = []): Order
    {
        $order = $this->customer->orders()->create([
            'status' => OrderStatus::Received, 'fulfilment' => 'delivery', 'contact_name' => 'Ayesha Khan', 'contact_phone' => '555', 'contact_email' => $this->customer->email,
            'address' => ['line1' => '12 Oak Avenue', 'line2' => null, 'city' => 'Springfield', 'postcode' => '62701'],
            'payment_method' => 'cash', 'payment_status' => 'unpaid', 'subtotal' => 20, 'discount' => 0, 'delivery_fee' => 0, 'service_fee' => 0, 'tax' => 0,
            'tip_percent' => 0, 'tip' => 0, 'total' => 20, 'placed_at' => now(), ...$overrides,
        ])->refresh();
        $order->items()->create(['name' => 'Ribs', 'unit_price' => 20, 'quantity' => 1, 'choices' => [], 'line_total' => 20]);

        return $order;
    }

    private function text(Order $order, OrderStatus $status): string
    {
        $mail = (new OrderUpdate($order->fresh(), $status))->toMail($this->customer);

        return implode(' ', [$mail->subject, ...$mail->introLines, ...$mail->outroLines]);
    }

    public function test_deliveries_are_announced_when_they_leave_and_pickups_when_ready(): void
    {
        Notification::fake();
        $delivery = $this->order();
        $delivery->moveTo(OrderStatus::Preparing);
        $delivery->moveTo(OrderStatus::Ready);
        Notification::assertNothingSent();

        $delivery->rider_id = User::factory()->create(['name' => 'Carlos Ruiz'])->assignRole('rider')->id;
        $delivery->moveTo(OrderStatus::OutForDelivery);
        $delivery->moveTo(OrderStatus::Completed);
        Notification::assertSentToTimes($this->customer, OrderUpdate::class, 1);
        $text = $this->text($delivery, OrderStatus::OutForDelivery);
        $this->assertStringContainsString('Carlos has picked up', $text);
        $this->assertStringNotContainsString('Ruiz', $text);
        $this->assertStringContainsString('$20.00 ready in cash', $text);

        $this->order(['fulfilment' => 'pickup', 'address' => null])->moveTo(OrderStatus::Ready);
        Notification::assertSentToTimes($this->customer, OrderUpdate::class, 2);
    }

    public function test_the_same_step_on_two_tablets_sends_one_email(): void
    {
        Notification::fake();
        $one = $this->order(['status' => OrderStatus::Ready]);
        $two = $one->fresh();
        $one->moveTo(OrderStatus::OutForDelivery);
        $two->moveTo(OrderStatus::OutForDelivery);

        Notification::assertSentToTimes($this->customer, OrderUpdate::class, 1);
    }

    public function test_a_rejected_order_says_why(): void
    {
        Notification::fake();
        $order = $this->order();
        $this->actingAs(User::factory()->create()->assignRole('staff'))->post("/staff/orders/{$order->number}/reject", ['reason' => 'Kitchen too busy'])->assertSessionHasNoErrors();

        Notification::assertSentToTimes($this->customer, OrderUpdate::class, 1);
        $text = $this->text($order, OrderStatus::Cancelled);
        $this->assertStringContainsString('Reason: kitchen too busy.', $text);
        $this->assertStringContainsString('You haven’t been charged.', $text);
    }

    public function test_cancelling_by_the_customer_or_team_reads_differently(): void
    {
        Notification::fake();
        app(CancelOrder::class)->handle($mine = $this->order(), Order::CANCELLED_BY_CUSTOMER);
        app(CancelOrder::class)->handle($theirs = $this->order(), Order::CANCELLED_BY_TEAM);

        $this->assertStringContainsString('as you asked', $this->text($mine, OrderStatus::Cancelled));
        $this->assertStringContainsString('We’re sorry', $this->text($theirs, OrderStatus::Cancelled));
        $this->assertStringNotContainsString('by the team', $this->text($theirs, OrderStatus::Cancelled));
    }

    public function test_a_cancelled_card_order_gets_one_email_with_the_refund_in_it(): void
    {
        Notification::fake();
        config(['cashier.key' => 'pk_test_x', 'cashier.secret' => 'sk_test_x']);
        $this->mock(StripeRefunds::class, fn (MockInterface $m) => $m->shouldReceive('create')->once()->andReturn(Refund::constructFrom(['id' => 're_1', 'status' => 'succeeded'])));
        $order = $this->order(['payment_method' => 'card', 'payment_status' => 'paid', 'stripe_payment_intent' => 'pi_1']);
        app(CancelOrder::class)->handle($order, 'Item sold out');

        Notification::assertSentToTimes($this->customer, OrderUpdate::class, 1);
        Notification::assertNotSentTo($this->customer, OrderRefunded::class);
        $this->assertStringContainsString('refunded $20.00 to your card', $this->text($order, OrderStatus::Cancelled));
    }

    public function test_nothing_is_sent_when_the_refund_fails_or_the_order_was_never_paid(): void
    {
        Notification::fake();
        config(['cashier.key' => 'pk_test_x', 'cashier.secret' => 'sk_test_x']);
        $this->mock(StripeRefunds::class, fn (MockInterface $m) => $m->shouldReceive('create')->andThrow(new InvalidRequestException('No')));
        $order = $this->order(['payment_method' => 'card', 'payment_status' => 'paid', 'stripe_payment_intent' => 'pi_1']);
        $this->assertThrows(fn () => app(CancelOrder::class)->handle($order, 'Item sold out'), RefundException::class);

        $this->order(['status' => OrderStatus::AwaitingPayment, 'payment_method' => 'card'])->moveTo(OrderStatus::Cancelled);
        Notification::assertNothingSent();
    }

    public function test_the_status_still_changes_when_the_email_fails(): void
    {
        $this->mock(Dispatcher::class)->shouldReceive('send')->once()->andThrow(new \RuntimeException('Mail is down'));
        $order = $this->order(['status' => OrderStatus::Ready]);
        $order->moveTo(OrderStatus::OutForDelivery);

        $this->assertSame(OrderStatus::OutForDelivery, $order->fresh()->status);
    }
}
