<?php

namespace Tests\Feature;

use App\Enums\DishStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Listeners\MarkOrderPaidFromStripe;
use App\Models\Address;
use App\Models\Dish;
use App\Models\OptionGroup;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Cashier\Events\WebhookReceived;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Dish $burger;

    private OptionGroup $size;

    private int $regular;

    private int $double;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        config(['ember.timezone' => 'UTC', 'cashier.key' => null, 'cashier.secret' => null]);
        // Monday 7 Dec 2026, 1 pm.
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));

        $this->customer = User::factory()->create(['phone' => null]);
        $this->burger = Dish::factory()->create(['name' => 'Smash burger', 'price' => 14.99]);
        $this->size = OptionGroup::factory()->create(['title' => 'Choose your size', 'is_required' => true]);
        $this->regular = $this->size->choices()->create(['name' => 'Single', 'price' => 0, 'is_default' => true, 'is_available' => true, 'position' => 1])->id;
        $this->double = $this->size->choices()->create(['name' => 'Double', 'price' => 4, 'is_default' => false, 'is_available' => true, 'position' => 2])->id;
        $this->burger->optionGroups()->attach($this->size->id, ['position' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function order(array $overrides = []): array
    {
        return array_replace([
            'lines' => [['dishId' => $this->burger->id, 'choiceIds' => [$this->double], 'qty' => 2, 'note' => null]],
            'fulfilment' => 'delivery',
            'tip_percent' => 15,
            'phone' => '(555) 010-2030',
            'sms_updates' => true,
            'address' => ['line1' => '12 Market Street', 'line2' => null, 'city' => 'Springfield', 'postcode' => '62701'],
            'save_address' => true,
            'rider_note' => 'Ring twice',
            'payment_method' => 'cash',
        ], $overrides);
    }

    public function test_guests_must_sign_in_to_check_out(): void
    {
        $this->get('/checkout')->assertRedirect('/login');
        $this->post('/checkout', $this->order())->assertRedirect('/login');
        $this->postJson('/checkout/quote', $this->order())->assertUnauthorized();
    }

    public function test_the_checkout_page_has_the_customers_details_and_saved_addresses(): void
    {
        Address::factory()->for($this->customer)->create(['line1' => '9 Elm Road', 'is_default' => true]);

        $this->actingAs($this->customer)->get('/checkout')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('checkout')
                ->where('contact.email', $this->customer->email)
                ->has('addresses', 1)
                ->where('addresses.0.line', '9 Elm Road, Springfield, 62701')
                ->where('checkout.cardEnabled', false));
    }

    public function test_the_quote_prices_everything_on_the_server(): void
    {
        PromoCode::factory()->create(['code' => 'EMBER10', 'value' => 10]);

        $this->actingAs($this->customer)
            ->postJson('/checkout/quote', $this->order(['promo_code' => 'ember10']))
            ->assertOk()
            ->assertJson([
                'subtotal' => 37.98,          // (14.99 + 4) × 2
                'discount' => 3.80,
                'deliveryFee' => 0,           // free over $35
                'serviceFee' => 1.5,
                'tax' => 2.82,                // (37.98 − 3.80) × 8.25%
                'tip' => 5.70,                // 15% of the subtotal
                'total' => 44.20,
                'promo' => ['code' => 'EMBER10', 'summary' => '10% off'],
                'errors' => [],
            ]);
    }

    public function test_small_delivery_orders_pay_the_delivery_fee_and_pickup_never_does(): void
    {
        $small = $this->order(['lines' => [['dishId' => $this->burger->id, 'choiceIds' => [$this->regular], 'qty' => 1]]]);

        $this->actingAs($this->customer)->postJson('/checkout/quote', $small)->assertJson(['deliveryFee' => 3.99, 'tip' => 2.25]);
        $this->actingAs($this->customer)->postJson('/checkout/quote', [...$small, 'fulfilment' => 'pickup'])->assertJson(['deliveryFee' => 0, 'tip' => 0, 'tipPercent' => 0]);
    }

    public function test_problems_with_dishes_and_choices_are_reported_per_line(): void
    {
        $soldOut = Dish::factory()->create(['status' => DishStatus::SoldOut]);
        $hidden = Dish::factory()->create(['status' => DishStatus::Hidden]);
        $stranger = OptionGroup::factory()->create();
        $foreignChoice = $stranger->choices()->create(['name' => 'Foreign', 'price' => 0, 'is_default' => false, 'is_available' => true, 'position' => 1]);

        $errors = $this->actingAs($this->customer)
            ->postJson('/checkout/quote', $this->order(['lines' => [
                ['dishId' => $soldOut->id, 'choiceIds' => [], 'qty' => 1],
                ['dishId' => $hidden->id, 'choiceIds' => [], 'qty' => 1],
                ['dishId' => $this->burger->id, 'choiceIds' => [], 'qty' => 1],
                ['dishId' => $this->burger->id, 'choiceIds' => [$this->regular, $foreignChoice->id], 'qty' => 1],
                ['dishId' => $this->burger->id, 'choiceIds' => [$this->regular, $this->double], 'qty' => 1],
            ]]))
            ->assertOk()
            ->json('errors');

        $this->assertSame([
            'lines.0' => "{$soldOut->name} is sold out today. Please remove it.",
            'lines.1' => 'This dish is no longer on the menu. Please remove it.',
            'lines.2' => 'Smash burger: choose your size is missing.',
            'lines.3' => 'Smash burger: one of your choices is no longer offered. Please remove it and add it again.',
            'lines.4' => 'Smash burger: please choose just one for choose your size.',
        ], $errors);
    }

    public function test_a_cash_order_is_placed_with_a_snapshot_of_what_was_ordered(): void
    {
        $response = $this->actingAs($this->customer)->post('/checkout', $this->order());

        $order = Order::query()->with('items')->sole();
        $response->assertRedirect("/orders/{$order->number}");

        $this->assertSame('EH-'.(10000 + $order->id), $order->number);
        $this->assertSame(OrderStatus::Received, $order->status);
        $this->assertSame(PaymentStatus::Unpaid, $order->payment_status);
        // 37.98 + 1.50 service + 3.13 tax + 5.70 tip; free delivery over $35.
        $this->assertSame('48.31', $order->total);
        $this->assertSame(['line1' => '12 Market Street', 'line2' => null, 'city' => 'Springfield', 'postcode' => '62701'], $order->address);
        $this->assertSame('Ring twice', $order->rider_note);
        $this->assertNotNull($order->placed_at);

        $item = $order->items->sole();
        $this->assertSame('Smash burger', $item->name);
        $this->assertSame('18.99', $item->unit_price);
        $this->assertSame(2, $item->quantity);
        $this->assertSame([['id' => $this->double, 'group' => 'Choose your size', 'name' => 'Double', 'price' => 4]], $item->choices);

        $this->assertSame('(555) 010-2030', $this->customer->fresh()->phone);
        $this->assertSame(1, $this->customer->addresses()->count());

        // Menu changes later don't touch the order.
        $this->burger->update(['name' => 'Renamed', 'price' => 99]);
        $this->assertSame('Smash burger', $order->items()->first()->name);
    }

    public function test_customers_can_use_a_saved_address_but_not_someone_elses(): void
    {
        $mine = Address::factory()->for($this->customer)->create(['line1' => '9 Elm Road']);
        $theirs = Address::factory()->create();

        $this->actingAs($this->customer)->post('/checkout', $this->order(['address_id' => $theirs->id, 'address' => null]))
            ->assertSessionHasErrors('address_id');

        $this->actingAs($this->customer)->post('/checkout', $this->order(['address_id' => $mine->id, 'address' => null]))
            ->assertSessionHasNoErrors();

        $this->assertSame('9 Elm Road', Order::query()->sole()->address['line1']);
    }

    public function test_card_payments_are_refused_until_stripe_is_set_up(): void
    {
        $this->actingAs($this->customer)->post('/checkout', $this->order(['payment_method' => 'card']))
            ->assertSessionHasErrors('payment_method');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_cash_on_delivery_works_for_orders_over_fifty_dollars(): void
    {
        $this->actingAs($this->customer)
            ->post('/checkout', $this->order(['lines' => [['dishId' => $this->burger->id, 'choiceIds' => [$this->double], 'qty' => 3]]]))
            ->assertSessionHasNoErrors();

        $this->assertGreaterThan(50, (float) Order::query()->sole()->total);
    }

    public function test_promo_codes_are_checked_again_when_the_order_is_placed(): void
    {
        PromoCode::factory()->create(['code' => 'ONCE', 'max_uses_per_customer' => 1]);
        PromoCode::factory()->create(['code' => 'OLD', 'ends_at' => now()->subDay()]);
        PromoCode::factory()->create(['code' => 'BIGSPEND', 'min_subtotal' => 100]);

        $this->actingAs($this->customer)->post('/checkout', $this->order(['promo_code' => 'NOPE']))->assertSessionHasErrors(['promo_code' => 'We don’t recognise that code.']);
        $this->actingAs($this->customer)->post('/checkout', $this->order(['promo_code' => 'OLD']))->assertSessionHasErrors(['promo_code' => 'That code has expired.']);
        $this->actingAs($this->customer)->post('/checkout', $this->order(['promo_code' => 'BIGSPEND']))->assertSessionHasErrors(['promo_code' => 'Spend $100.00 or more to use this code.']);

        $this->actingAs($this->customer)->post('/checkout', $this->order(['promo_code' => 'ONCE']))->assertSessionHasNoErrors();
        $this->actingAs($this->customer)->post('/checkout', $this->order(['promo_code' => 'ONCE']))->assertSessionHasErrors(['promo_code' => 'You’ve already used this code.']);
    }

    public function test_scheduled_orders_must_use_an_open_slot_far_enough_ahead(): void
    {
        $at = fn (string $date, int $minutes) => $this->order(['scheduled_date' => $date, 'scheduled_minutes' => $minutes]);

        $this->actingAs($this->customer)->post('/checkout', $at('2026-12-07', 13 * 60 + 15))->assertSessionHasErrors('scheduled_minutes'); // too soon
        $this->actingAs($this->customer)->post('/checkout', $at('2026-12-07', 23 * 60))->assertSessionHasErrors('scheduled_minutes');     // closed
        $this->actingAs($this->customer)->post('/checkout', $at('2026-12-07', 19 * 60 + 7))->assertSessionHasErrors('scheduled_minutes'); // not a slot
        $this->actingAs($this->customer)->post('/checkout', $at('2026-12-20', 19 * 60))->assertSessionHasErrors('scheduled_minutes');     // too far ahead

        $this->actingAs($this->customer)->post('/checkout', $at('2026-12-08', 19 * 60))->assertSessionHasNoErrors();
        $this->assertSame('2026-12-08 19:00:00', Order::query()->sole()->scheduled_for->format('Y-m-d H:i:s'));
    }

    public function test_dishes_must_be_served_at_the_chosen_time(): void
    {
        $this->burger->update(['available_from' => '12:00', 'available_until' => '16:00', 'availability_label' => 'Lunch only']);

        $this->actingAs($this->customer)
            ->post('/checkout', $this->order(['scheduled_date' => '2026-12-08', 'scheduled_minutes' => 19 * 60]))
            ->assertSessionHasErrors(['lines.0' => 'Smash burger isn’t served at the time you chose (Lunch only).']);
    }

    public function test_large_orders_need_a_days_notice(): void
    {
        $big = ['lines' => [['dishId' => $this->burger->id, 'choiceIds' => [$this->double], 'qty' => 8]], 'payment_method' => 'cash', 'fulfilment' => 'pickup'];

        $this->actingAs($this->customer)->post('/checkout', $this->order($big))->assertSessionHasErrors('scheduled_minutes');
        $this->actingAs($this->customer)->post('/checkout', $this->order([...$big, 'scheduled_date' => '2026-12-08', 'scheduled_minutes' => 12 * 60]))->assertSessionHasErrors('scheduled_minutes');
        $this->actingAs($this->customer)->post('/checkout', $this->order([...$big, 'scheduled_date' => '2026-12-08', 'scheduled_minutes' => 13 * 60]))->assertSessionHasNoErrors();
    }

    public function test_customers_only_see_their_own_orders(): void
    {
        $this->actingAs($this->customer)->post('/checkout', $this->order());
        $order = Order::query()->sole();

        $this->actingAs($this->customer)->get("/orders/{$order->number}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('orders/show')
                ->where('order.number', $order->number)
                ->where('order.payment', 'Cash on delivery')
                ->where('order.items.0.choices', 'Double'));

        $this->actingAs(User::factory()->create())->get("/orders/{$order->number}")->assertForbidden();
    }

    public function test_price_updates_do_not_use_up_the_limit_on_placing_orders(): void
    {
        $this->actingAs($this->customer);

        foreach (range(1, 15) as $i) {
            $this->postJson('/checkout/quote', $this->order())->assertOk();
        }

        $this->post('/checkout', $this->order())->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, Order::query()->count());

        // Placing orders still has its own limit.
        foreach (range(2, 10) as $i) {
            $this->post('/checkout', $this->order());
        }

        $this->post('/checkout', $this->order())->assertTooManyRequests();
    }

    public function test_the_stripe_webhook_marks_card_orders_as_paid(): void
    {
        $this->actingAs($this->customer)->post('/checkout', $this->order());
        $order = Order::query()->sole();
        $order->forceFill(['status' => OrderStatus::AwaitingPayment, 'payment_method' => 'card', 'stripe_payment_intent' => 'pi_123', 'placed_at' => null])->save();

        (new MarkOrderPaidFromStripe)->handle(new WebhookReceived(['type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => 'pi_123']]]));

        $order->refresh();
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Received, $order->status);
        $this->assertNotNull($order->placed_at);
    }

    public function test_only_owners_and_managers_manage_promo_codes(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        PromoCode::factory()->create(['code' => 'EMBER10']);

        $this->actingAs(User::factory()->create()->assignRole('manager'))->get('/admin/promo-codes')->assertOk()->assertSee('EMBER10');
        $this->actingAs(User::factory()->create()->assignRole('staff'))->get('/admin/promo-codes')->assertForbidden();
    }

    public function test_promo_codes_are_stored_in_capitals(): void
    {
        $promo = PromoCode::factory()->create(['code' => ' summer5 ']);

        $this->assertSame('SUMMER5', $promo->code);
    }
}
