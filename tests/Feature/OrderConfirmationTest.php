<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Dish;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use App\Notifications\OrderConfirmed;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OrderConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ember.timezone' => 'UTC', 'cashier.key' => null, 'cashier.secret' => null]);
        // Monday 7 Dec 2026, 1 pm.
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        $this->customer = User::factory()->create(['name' => 'Ayesha Khan']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function place(): Order
    {
        $dish = Dish::factory()->create(['name' => 'Ribs', 'price' => 20]);
        PromoCode::factory()->create(['code' => 'EMBER10', 'value' => 10]);
        $this->actingAs($this->customer)->post('/checkout', [
            'lines' => [['dishId' => $dish->id, 'choiceIds' => [], 'qty' => 2, 'note' => 'No <b>nuts</b>']],
            'fulfilment' => 'delivery', 'phone' => '5550102030', 'payment_method' => 'cash', 'tip_percent' => 10, 'promo_code' => 'EMBER10',
            'address' => ['line1' => '12 Oak Avenue', 'line2' => null, 'city' => 'Springfield', 'postcode' => '62701'],
        ])->assertSessionHasNoErrors();

        return Order::query()->sole();
    }

    public function test_a_cash_order_is_confirmed_once(): void
    {
        Notification::fake();
        $order = $this->place();
        $order->sendConfirmation();

        Notification::assertSentToTimes($this->customer, OrderConfirmed::class, 1);
        $this->get("/orders/{$order->number}")->assertInertia(fn ($page) => $page->where('emailedTo', $this->customer->email));
    }

    public function test_a_card_order_is_confirmed_when_paid_not_before(): void
    {
        Notification::fake();
        $order = $this->place();
        Notification::fake();
        $order->forceFill(['status' => OrderStatus::AwaitingPayment, 'payment_method' => 'card', 'confirmation_sent_at' => null])->save();

        $order->sendConfirmation();
        Notification::assertNothingSent();

        // The return page and the webhook, each with its own copy of the order.
        $second = $order->fresh();
        $order->markPaid();
        $second->markPaid();
        Notification::assertSentToTimes($this->customer, OrderConfirmed::class, 1);
    }

    public function test_the_order_stands_when_the_email_fails(): void
    {
        $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new \RuntimeException('Mail is down'));
        $order = $this->place();

        $this->assertSame(OrderStatus::Received, $order->status);
        $this->assertNull($order->confirmation_sent_at);
        $this->get("/orders/{$order->number}")->assertInertia(fn ($page) => $page->where('emailedTo', null));
    }

    public function test_the_email_has_the_whole_receipt(): void
    {
        Notification::fake();
        $order = $this->place();
        $mail = (new OrderConfirmed($order))->toMail($this->customer);
        $html = view($mail->view[0], $mail->viewData)->render();
        $text = view($mail->view[1], $mail->viewData)->render();

        foreach (['Ayesha', $order->number, '2 × Ribs', '$40.00', 'EMBER10', '−$4.00', '12 Oak Avenue, Springfield, 62701', 'Cash on delivery', '$'.$order->total, route('orders.show', $order)] as $part) {
            $this->assertStringContainsString($part, $html);
            $this->assertStringContainsString($part, $text);
        }

        $this->assertStringNotContainsString('<b>nuts</b>', $html);
    }
}
