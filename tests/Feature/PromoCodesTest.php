<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PromoType;
use App\Filament\Pages\PromoCodes;
use App\Models\Dish;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PromoCodesTest extends TestCase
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
        // Monday 7 Dec 2026, 1 pm: open.
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        $this->manager = User::factory()->create()->assignRole('manager');
        $this->customer = User::factory()->create();
        $this->dish = Dish::factory()->create(['price' => 20]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $overrides */
    private function order(array $overrides = []): Order
    {
        return $this->customer->orders()->create([
            'status' => OrderStatus::Received, 'fulfilment' => 'pickup', 'contact_name' => 'Ayesha Khan', 'contact_phone' => '555', 'contact_email' => $this->customer->email,
            'payment_method' => 'cash', 'payment_status' => 'unpaid', 'subtotal' => 20, 'discount' => 0, 'delivery_fee' => 0, 'service_fee' => 0, 'tax' => 0,
            'tip_percent' => 0, 'tip' => 0, 'total' => 20, 'placed_at' => now(), ...$overrides,
        ]);
    }

    public function test_the_list_counts_uses_like_the_code_does(): void
    {
        $promo = PromoCode::factory()->create(['code' => 'EMBER10']);
        $this->order(['promo_code_id' => $promo->id]);
        $this->order(['promo_code_id' => $promo->id]);
        $this->order(['promo_code_id' => $promo->id, 'status' => OrderStatus::Cancelled]);

        // One query for the whole list: same answer as counting one code.
        $this->assertSame(2, PromoCode::query()->withUses()->findOrFail($promo->id)->uses());
        $this->assertSame(2, $promo->fresh()->uses());
    }

    /** @param array<string, mixed> $overrides */
    private function quote(string $code, array $overrides = [])
    {
        return $this->actingAs($this->customer)->postJson('/checkout/quote', [
            'lines' => [['dishId' => $this->dish->id, 'choiceIds' => [], 'qty' => 1, 'note' => null]],
            'fulfilment' => 'delivery', 'tip_percent' => 0, 'promo_code' => $code,
            ...$overrides,
        ])->assertOk();
    }

    public function test_managers_create_each_kind_of_code(): void
    {
        $page = Livewire::actingAs($this->manager)->test(PromoCodes::class)
            ->set('form.code', 'weekend15')->set('form.value', '15')->set('form.ends_on', '2026-12-31')
            ->call('save')->assertHasNoErrors()
            ->set('form.code', 'WELCOME5')->call('setType', 'fixed')->set('form.value', '5')->set('form.min_subtotal', '25')->set('form.first_order_only', true)
            ->assertSee('WELCOME5 · $5.00 off your order over $25.00, on their first order')
            ->call('save')->assertHasNoErrors()
            ->set('form.code', 'FREEDEL')->call('setType', 'free_delivery')->set('form.max_uses', '100')
            ->call('save')->assertHasNoErrors()
            ->set('form.code', 'WEEKEND15')->call('save')->assertHasErrors(['form.code' => 'That code already exists.'])
            ->set('form.code', 'BAD CODE!')->call('save')->assertHasErrors('form.code');

        $weekend = PromoCode::findByCode('WEEKEND15');
        $this->assertSame(PromoType::Percent, $weekend->type);
        $this->assertSame('2026-12-31 23:59:59', $weekend->ends_at->format('Y-m-d H:i:s'));
        $this->assertTrue(PromoCode::findByCode('WELCOME5')->first_order_only);
        $this->assertSame(100, PromoCode::findByCode('FREEDEL')->max_uses);

        $page->assertSee('$5.00 off · min $25 · first order only')->assertSee('0 / 100 used · No end date');
    }

    public function test_new_codes_work_once_per_customer_unless_the_limit_is_cleared(): void
    {
        Livewire::actingAs($this->manager)->test(PromoCodes::class)
            ->assertSet('form.max_uses_per_customer', '1')
            ->set('form.code', 'ONCE10')->set('form.value', '10')
            ->assertSee('ONCE10 · 10% off your order, once per customer')
            ->call('save')->assertHasNoErrors()
            ->set('form.code', 'TUESDAY')->set('form.value', '10')->set('form.max_uses_per_customer', '')
            ->call('save')->assertHasNoErrors()
            ->set('form.code', 'BAD')->set('form.max_uses_per_customer', '0')
            ->call('save')->assertHasErrors('form.max_uses_per_customer');

        $once = PromoCode::findByCode('ONCE10');
        $this->assertSame(1, $once->max_uses_per_customer);
        $this->assertNull(PromoCode::findByCode('TUESDAY')->max_uses_per_customer);

        $this->quote('ONCE10')->assertJson(['promoError' => null]);
        // A cancelled order gives the use back; a real one uses it up.
        $this->order(['promo_code_id' => $once->id, 'status' => OrderStatus::Cancelled]);
        $this->quote('ONCE10')->assertJson(['promoError' => null]);
        $this->order(['promo_code_id' => $once->id]);
        $this->quote('ONCE10')->assertJson(['promoError' => 'You’ve already used this code.']);

        // No limit: the same customer can use it again.
        $this->order(['promo_code_id' => PromoCode::findByCode('TUESDAY')->id]);
        $this->quote('TUESDAY')->assertJson(['promoError' => null]);
    }

    public function test_first_order_codes_only_work_on_the_first_order(): void
    {
        PromoCode::factory()->create(['code' => 'WELCOME5', 'type' => PromoType::Fixed, 'value' => 5, 'first_order_only' => true]);

        $this->quote('WELCOME5')->assertJson(['promoError' => null, 'discount' => 5]);

        $this->order(['status' => OrderStatus::Cancelled]);
        $this->quote('WELCOME5')->assertJson(['promoError' => null]);

        $this->order(['status' => OrderStatus::Completed]);
        $this->quote('WELCOME5')->assertJson(['promoError' => 'This code is for your first order only.']);
    }

    public function test_free_delivery_codes_take_off_the_delivery_fee_only(): void
    {
        PromoCode::factory()->create(['code' => 'FREEDEL', 'type' => PromoType::FreeDelivery, 'value' => 0]);

        $this->quote('FREEDEL')->assertJson(['promoError' => null, 'discount' => 0, 'deliveryFee' => 0, 'promoSaving' => 3.99, 'freeDelivery' => true, 'promo' => ['summary' => 'Free delivery']]);
        $this->quote('FREEDEL', ['fulfilment' => 'pickup'])->assertJson(['promoError' => 'This code gives free delivery, so it works on delivery orders.']);
    }

    public function test_codes_are_edited_paused_and_deleted_only_when_unused(): void
    {
        $used = PromoCode::factory()->create(['code' => 'EMBER10']);
        $this->order(['promo_code_id' => $used->id, 'promo_code' => 'EMBER10']);
        $spare = PromoCode::factory()->create(['code' => 'SPARE']);

        $page = Livewire::actingAs($this->manager)->test(PromoCodes::class)
            ->call('toggle', (string) $used->id)
            ->assertSee('Paused')
            ->call('edit', $used->id)->set('form.value', '12')->call('save')->assertHasNoErrors()
            ->call('edit', $used->id)->call('delete');
        $page->call('edit', $spare->id)->call('delete');

        $this->assertFalse($used->fresh()->is_active);
        $this->assertSame('12.00', $used->fresh()->value);
        $this->assertModelExists($used);
        $this->assertModelMissing($spare);
    }

    public function test_only_promotion_managers_open_it(): void
    {
        $this->actingAs($this->manager)->get('/admin/promo-codes')->assertOk()->assertSee('Create a promo code');
        $this->actingAs(User::factory()->create()->assignRole('staff'))->get('/admin/promo-codes')->assertForbidden();
    }
}
