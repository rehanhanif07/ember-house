<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\Orders;
use App\Loyalty\EmberClub;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\User;
use App\Notifications\OrderRefunded;
use App\Orders\CancelOrder;
use App\Refunds\RefundException;
use App\Refunds\RefundOrder;
use App\Refunds\StripeRefunds;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Refund;
use Tests\TestCase;

class RefundsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['cashier.key' => 'pk_test_x', 'cashier.secret' => 'sk_test_x']);
        Notification::fake();
        $this->manager = User::factory()->create()->assignRole('manager');
        $this->customer = User::factory()->create(['name' => 'Ayesha Khan']);
    }

    /** $40 of food less $10 promo, $3 tax, $4 delivery, $1.50 service, $5 tip: $43.50. */
    private function order(string $method = 'card', OrderStatus $status = OrderStatus::Completed): Order
    {
        $order = $this->customer->orders()->create([
            'status' => $status, 'fulfilment' => 'delivery', 'contact_name' => 'Ayesha Khan', 'contact_phone' => '555', 'contact_email' => $this->customer->email,
            'payment_method' => $method, 'payment_status' => $method === 'card' ? 'paid' : 'unpaid', 'stripe_payment_intent' => $method === 'card' ? 'pi_1' : null,
            'subtotal' => 40, 'discount' => 10, 'delivery_fee' => 4, 'service_fee' => 1.5, 'tax' => 3, 'tip_percent' => 10, 'tip' => 5, 'total' => 43.5, 'placed_at' => now(),
        ])->refresh();
        $order->items()->create(['name' => 'Ribs', 'unit_price' => 30, 'quantity' => 1, 'choices' => [], 'line_total' => 30]);
        $order->items()->create(['name' => 'Lassi', 'unit_price' => 5, 'quantity' => 2, 'choices' => [], 'line_total' => 10]);

        return $order;
    }

    private function key(Order $order, string $name): string
    {
        return 'item-'.$order->items()->where('name', $name)->value('id');
    }

    private function stripe(callable $expect): void
    {
        $this->mock(StripeRefunds::class, $expect);
    }

    private function made(string $id = 're_1', string $status = 'succeeded'): Refund
    {
        return Refund::constructFrom(['id' => $id, 'status' => $status]);
    }

    public function test_a_dish_is_refunded_for_what_was_paid_for_it(): void
    {
        $order = $this->order();
        $refunds = app(RefundOrder::class);

        // Ribs: 30/40 of $30 food and $3 tax. One lassi of two: 5/40.
        $this->assertSame(24.75, $refunds->quote($order, [$this->key($order, 'Ribs') => 1])['amount']);
        $this->assertSame(4.13, $refunds->quote($order, [$this->key($order, 'Lassi') => 1])['amount']);
        $this->assertSame(43.5, $refunds->quote($order, $refunds->parts($order)->map(fn ($p) => $p['quantity'])->all())['amount']);
    }

    public function test_a_card_order_is_refunded_in_parts_and_never_more_than_paid(): void
    {
        $order = $this->order();
        $this->stripe(fn (MockInterface $m) => $m->shouldReceive('create')->twice()->andReturn($this->made('re_1'), $this->made('re_2')));
        $refunds = app(RefundOrder::class);
        $lassi = $this->key($order, 'Lassi');

        $refunds->handle($order, [$lassi => 1], 'Missing item', $this->manager);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(1, $refunds->parts($order)->get($lassi)['quantity']);

        try {
            $refunds->handle($order, [$lassi => 2], 'Missing item', $this->manager);
            $this->fail('Two lassis were refunded when one was left.');
        } catch (RefundException) {
        }

        $refunds->rest($order, 'Quality issue', $this->manager);
        $this->assertSame(43.5, (float) OrderRefund::query()->sum('amount'));
        $this->assertSame(PaymentStatus::Refunded, $order->fresh()->payment_status);
        $this->assertNull($refunds->rest($order->fresh(), 'Again', $this->manager));
        Notification::assertSentToTimes($this->customer, OrderRefunded::class, 2);
    }

    public function test_a_refusal_from_stripe_leaves_the_order_refundable(): void
    {
        $order = $this->order();
        $this->stripe(fn (MockInterface $m) => $m->shouldReceive('create')->andThrow(new InvalidRequestException('Too old')));

        $this->assertThrows(fn () => app(RefundOrder::class)->rest($order, 'Missing item', $this->manager), RefundException::class);
        $this->assertSame(43.5, app(RefundOrder::class)->remaining($order));
        Notification::assertNothingSent();
    }

    public function test_no_answer_from_stripe_blocks_a_second_refund_until_checked(): void
    {
        $order = $this->order();
        $this->stripe(function (MockInterface $m) {
            $m->shouldReceive('create')->once()->andThrow(new ApiConnectionException('Timeout'));
            $m->shouldReceive('find')->once()->andReturn($this->made());
        });
        $refunds = app(RefundOrder::class);

        $this->assertThrows(fn () => $refunds->rest($order, 'Missing item', $this->manager), RefundException::class);
        $this->assertSame(0.0, $refunds->remaining($order));

        Livewire::actingAs($this->manager)->test(Orders::class)->call('open', $order->id)->assertSee('Check again')
            ->call('checkAgain', OrderRefund::query()->sole()->id);
        $this->assertSame(OrderRefund::DONE, OrderRefund::query()->sole()->status);
        $this->assertSame(PaymentStatus::Refunded, $order->fresh()->payment_status);
    }

    public function test_cash_is_recorded_once_the_order_is_finished(): void
    {
        $this->stripe(fn (MockInterface $m) => $m->shouldNotReceive('create'));
        $refunds = app(RefundOrder::class);

        $this->assertSame(0.0, $refunds->remaining($this->order('cash', OrderStatus::Preparing)));
        $refunds->rest($done = $this->order('cash'), 'Quality issue', $this->manager);
        $this->assertSame(PaymentStatus::Refunded, $done->fresh()->payment_status);
    }

    public function test_cancelling_after_a_part_refund_sends_back_only_the_rest(): void
    {
        $order = $this->order('card', OrderStatus::Preparing);
        $this->stripe(fn (MockInterface $m) => $m->shouldReceive('create')->twice()->andReturn($this->made('re_1'), $this->made('re_2')));
        app(RefundOrder::class)->handle($order, ['delivery_fee' => 1], 'Late delivery', $this->manager);

        app(CancelOrder::class)->handle($order->fresh(), 'Cancelled by the team');

        $this->assertSame(['4.00', '39.50'], OrderRefund::query()->orderBy('id')->pluck('amount')->all());
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Refunded, $order->fresh()->payment_status);
    }

    public function test_a_late_payment_message_does_not_undo_a_refund(): void
    {
        $order = $this->order();
        $this->stripe(fn (MockInterface $m) => $m->shouldReceive('create')->andReturn($this->made()));
        app(RefundOrder::class)->rest($order, 'Missing item', $this->manager);

        $order->fresh()->markPaid();
        $this->assertSame(PaymentStatus::Refunded, $order->fresh()->payment_status);
    }

    public function test_points_earned_on_refunded_food_are_taken_back(): void
    {
        $order = $this->order('cash');
        app(EmberClub::class)->orderCompleted($order);
        $this->assertSame(30, $this->customer->pointsBalance());

        app(RefundOrder::class)->handle($order, [$this->key($order, 'Ribs') => 1], 'Missing item', $this->manager);
        $this->assertSame(8, $this->customer->pointsBalance());
        app(RefundOrder::class)->rest($order->fresh(), 'Quality issue', $this->manager);
        $this->assertSame(0, $this->customer->pointsBalance());
    }

    public function test_the_screen_refunds_only_the_amount_that_was_confirmed(): void
    {
        $order = $this->order('cash');
        $ribs = $this->key($order, 'Ribs');
        $page = Livewire::actingAs($this->manager)->test(Orders::class)->call('open', $order->id)
            ->call('togglePart', $ribs)->assertSee('Refund $24.75')
            ->call('askRefund')->assertSet('confirming', '24.75');

        // Someone else refunds it first.
        app(RefundOrder::class)->handle($order, [$ribs => 1], 'Missing item', $this->manager);
        $page->call('refund');
        $this->assertSame(1, OrderRefund::query()->count());

        $page->call('togglePart', 'tip')->call('askRefund')->set('confirming', '500.00')->call('refund');
        $this->assertSame(1, OrderRefund::query()->count());
    }

    public function test_staff_see_orders_but_cannot_refund_unless_allowed(): void
    {
        $order = $this->order('cash');
        $staff = User::factory()->create()->assignRole('staff');

        $this->actingAs($staff)->get('/admin/orders')->assertOk()->assertSee($order->number);
        Livewire::test(Orders::class)->call('open', $order->id)->assertDontSee('Select items to refund')->call('askRefund')->assertForbidden();

        $staff->givePermissionTo('refunds.issue');
        Livewire::actingAs($staff->fresh())->test(Orders::class)->call('open', $order->id)->assertSee('Select items to refund');
    }

    public function test_a_reported_problem_needs_review_until_dealt_with(): void
    {
        $order = $this->order('cash');
        $message = ['topic' => 'feedback', 'name' => 'Ayesha', 'email' => 'a@example.com', 'order_number' => strtolower($order->number), 'message' => 'The lassi was missing.'];

        // Somebody else typing this order number changes nothing.
        ContactMessage::query()->create([...$message, 'message' => 'Not my order at all.']);
        $this->actingAs($this->customer)->get("/contact?order={$order->number}")->assertInertia(fn ($page) => $page->where('order', $order->number));
        $this->post('/contact', $message)->assertSessionHasNoErrors();

        Livewire::actingAs($this->manager)->test(Orders::class)->call('pickFilter', 'review')->assertSee($order->number)
            ->call('open', $order->id)->assertSee('The lassi was missing.')->assertDontSee('Not my order')
            ->call('dismissProblem')->assertDontSee('The lassi was missing.');
        $this->assertSame(0, $order->problems()->count());
    }

    public function test_the_customer_sees_the_refund(): void
    {
        $order = $this->order('cash');
        app(RefundOrder::class)->handle($order, ['tip' => 1], 'Late delivery', $this->manager);

        $this->actingAs($this->customer)->get("/orders/{$order->number}")->assertInertia(fn ($page) => $page->where('order.refunded', 5));
    }
}
