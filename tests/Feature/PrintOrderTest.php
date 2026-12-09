<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrintOrderTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $customer = User::factory()->create(['allergy_note' => 'Peanuts']);
        $this->order = $customer->orders()->create([
            'status' => OrderStatus::Preparing, 'fulfilment' => 'delivery', 'contact_name' => 'Ayesha Khan', 'contact_phone' => '555 0102', 'contact_email' => 'a@example.com',
            'address' => ['line1' => '12 Oak Avenue', 'line2' => null, 'city' => 'Springfield', 'postcode' => '62701'], 'rider_note' => 'Gate 4',
            'payment_method' => 'cash', 'payment_status' => 'unpaid', 'subtotal' => 30, 'discount' => 3, 'promo_code' => 'EMBER10', 'delivery_fee' => 3.99, 'service_fee' => 1.5, 'tax' => 2.23,
            'tip_percent' => 0, 'tip' => 0, 'total' => 34.72, 'placed_at' => now(), 'preparing_at' => now(), 'prep_minutes' => 20,
        ])->refresh();
        $this->order->items()->create(['name' => 'Ember smash burger', 'unit_price' => 15, 'quantity' => 2, 'choices' => [['id' => 1, 'name' => 'Double patty']], 'note' => 'No onions', 'line_total' => 30]);
    }

    public function test_the_receipt_has_prices_contact_details_and_what_to_collect(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('staff'))
            ->get("/staff/orders/{$this->order->number}/print/receipt")
            ->assertOk()
            ->assertSeeInOrder(['Ember House', $this->order->number, 'Delivery', 'Ayesha Khan', '555 0102', '12 Oak Avenue, Springfield, 62701', 'Gate 4'])
            ->assertSeeInOrder(['2 × Ember smash burger', '$30.00', 'Double patty', 'No onions'])
            ->assertSeeInOrder(['Promo EMBER10', '-$3.00', 'Delivery', '$3.99', 'Total', '$34.72', 'Cash due on delivery: $34.72'])
            ->assertSee('Allergy: Peanuts')
            ->assertDontSee('Rider tip')
            ->assertDontSee('Kitchen ticket" ', false);
    }

    public function test_the_kitchen_ticket_has_no_prices_and_the_kitchen_can_print_it(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('kitchen'))
            ->get("/staff/orders/{$this->order->number}/print/ticket")
            ->assertOk()
            ->assertSeeInOrder([$this->order->number, 'Delivery · Ayesha', 'Ready by', 'Allergy: Peanuts', '2 × Ember smash burger', 'Double patty', 'No onions'])
            ->assertDontSee('$30.00')
            ->assertDontSee('555 0102');
    }

    public function test_both_print_together_and_only_the_floor_team_prints_receipts(): void
    {
        $kitchen = User::factory()->create()->assignRole('kitchen');
        $this->actingAs($kitchen)->get("/staff/orders/{$this->order->number}/print/receipt")->assertForbidden();
        $this->actingAs($kitchen)->get("/staff/orders/{$this->order->number}/print/both")->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('manager'))
            ->get("/staff/orders/{$this->order->number}/print/both")
            ->assertOk()->assertSee('aria-label="Receipt"', false)->assertSee('aria-label="Kitchen ticket"', false);

        $this->get("/staff/orders/{$this->order->number}/print/menu")->assertNotFound();
        $this->actingAs(User::factory()->create())->get("/staff/orders/{$this->order->number}/print/ticket")->assertForbidden();
    }

    public function test_cancelled_orders_say_so_and_unpaid_card_orders_cannot_be_printed(): void
    {
        $this->order->moveTo(OrderStatus::Cancelled);
        $this->actingAs(User::factory()->create()->assignRole('staff'))
            ->get("/staff/orders/{$this->order->number}/print/ticket")->assertSee('CANCELLED · DO NOT COOK');

        $this->order->forceFill(['status' => OrderStatus::AwaitingPayment])->save();
        $this->get("/staff/orders/{$this->order->number}/print/receipt")->assertNotFound();
    }
}
