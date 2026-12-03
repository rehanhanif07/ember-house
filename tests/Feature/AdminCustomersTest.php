<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\Customers;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AdminCustomersTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['cashier.key' => null, 'cashier.secret' => null]);
        $this->manager = User::factory()->create(['name' => 'Maya Brooks'])->assignRole('manager');
        $this->customer = User::factory()->create(['name' => 'Ayesha Khan', 'email' => 'ayesha@example.com', 'phone' => '(555) 010-2030']);
    }

    private function order(OrderStatus $status = OrderStatus::Completed): Order
    {
        $order = $this->customer->orders()->create([
            'status' => $status, 'fulfilment' => 'delivery',
            'contact_name' => 'Ayesha Khan', 'contact_phone' => '5550102030', 'contact_email' => 'ayesha@example.com',
            'address' => ['line1' => '12 Oak Avenue', 'line2' => null, 'city' => 'Springfield', 'postcode' => '62701'],
            'rider_note' => 'Blue door', 'payment_method' => 'cash', 'payment_status' => 'unpaid',
            'subtotal' => 40, 'discount' => 0, 'delivery_fee' => 0, 'service_fee' => 0, 'tax' => 0,
            'tip_percent' => 0, 'tip' => 0, 'total' => 40, 'placed_at' => now(),
        ]);
        $order->items()->create(['name' => 'Ribs', 'unit_price' => 40, 'quantity' => 1, 'choices' => [], 'note' => 'nut allergy', 'line_total' => 40]);

        return $order;
    }

    private function page()
    {
        return Livewire::actingAs($this->manager)->test(Customers::class);
    }

    public function test_only_people_who_manage_customers_get_in(): void
    {
        $this->actingAs($this->manager)->get('/admin/customers')->assertOk()->assertSee('Ayesha Khan')->assertDontSee('maya');

        foreach (['staff', 'kitchen'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role))->get('/admin/customers')->assertForbidden();
        }
    }

    public function test_access_is_checked_again_on_every_click(): void
    {
        $page = $this->page()->call('open', $this->customer->id);
        $this->manager->syncRoles(['staff']);

        $page->call('block')->assertForbidden();
        $this->assertNull($this->customer->fresh()->blocked_at);
    }

    public function test_search_filters_and_numbers(): void
    {
        User::factory()->create(['name' => 'Tom Hill', 'created_at' => now()->subMonths(3)]);
        $this->order();
        $this->order(OrderStatus::Cancelled);

        $this->page()
            ->set('search', '555010')->assertSee('Ayesha Khan')->assertDontSee('Tom Hill')
            ->set('search', 'tom')->assertSee('Tom Hill')->assertDontSee('Ayesha Khan')
            ->set('search', '%')->assertDontSee('Tom Hill')
            ->set('search', '')->call('pickFilter', 'fresh')->assertSee('Ayesha Khan')->assertDontSee('Tom Hill')
            ->call('open', $this->customer->id)->assertSee('$40.00')->assertDontSee('$80');
    }

    public function test_team_accounts_cannot_be_opened_or_changed_here(): void
    {
        $owner = User::factory()->create()->assignRole('owner');

        $this->page()->call('open', $owner->id)->assertNotFound();
        $this->page()->set('selected', $owner->id)->call('block')->assertNotFound();
        $this->assertNull($owner->fresh()->blocked_at);
    }

    public function test_allergies_reach_the_kitchen(): void
    {
        $this->order(OrderStatus::Preparing)->items()->update(['note' => null]);
        $this->page()->call('open', $this->customer->id)->set('allergy', 'Tree nuts')->set('note', 'Regular')->call('saveNotes')->assertHasNoErrors();

        $this->actingAs($this->manager)->get('/staff/kitchen')->assertInertia(fn ($page) => $page->where('tickets.0.allergy', 'Tree nuts'));
        $this->get('/staff/orders')->assertInertia(fn ($page) => $page->where('columns.preparing.0.allergy', 'Tree nuts'));
    }

    public function test_points_keep_a_history_and_never_go_below_zero(): void
    {
        $this->page()->call('open', $this->customer->id)
            ->set('points', 'abc')->call('updatePoints')->assertHasErrors('points')
            ->set('points', '50')->call('updatePoints')->assertHasNoErrors()->assertSee('+50 points')->assertSee('(Maya)')
            ->set('points', '-80')->call('updatePoints')->assertHasErrors('points')
            ->set('points', '-20')->call('updatePoints')->assertHasNoErrors();

        $this->assertSame(30, $this->customer->pointsBalance());
    }

    public function test_blocked_customers_cannot_order_or_book(): void
    {
        $this->page()->call('open', $this->customer->id)->call('block');
        $blocked = $this->customer->fresh();

        $this->actingAs($blocked)->get('/checkout')->assertOk();
        $this->travelTo(now(config('ember.timezone'))->addDay()->setTime(13, 0));
        $this->post('/checkout', [
            'lines' => [['dishId' => 1, 'choiceIds' => [], 'qty' => 1, 'note' => null]],
            'fulfilment' => 'pickup', 'when' => 'asap', 'phone' => '5550102030', 'payment_method' => 'cash', 'tip_percent' => 0,
        ])->assertSessionHasErrors(['payment_method' => 'We can’t take online orders from this account. Please call us.']);
        $this->post('/reservations', [
            'date' => now(config('ember.timezone'))->addDays(2)->toDateString(), 'minutes' => 1080, 'party_size' => 2, 'seating' => 'any',
            'contact_name' => 'Ayesha', 'contact_phone' => '5550102030', 'contact_email' => 'ayesha@example.com',
        ])->assertSessionHasErrors(['minutes' => 'We can’t take online bookings from this account. Please call us.']);

        $this->assertSame(0, $blocked->orders()->count() + $blocked->reservations()->count());
    }

    public function test_deleting_erases_personal_details_but_keeps_the_order(): void
    {
        $order = $this->order();
        $this->customer->addresses()->create(['line1' => '12 Oak Avenue', 'city' => 'Springfield', 'postcode' => '62701']);
        $this->customer->pointsEntries()->create(['points' => 10, 'reason' => 'Test']);

        $this->page()->call('open', $this->customer->id)->call('erase')->assertSet('selected', null)->assertDontSee('ayesha@example.com');

        $user = $this->customer->fresh();
        $this->assertSame(['Deleted customer', null, null], [$user->name, $user->email, $user->phone]);
        $this->assertSame(['Deleted customer', '', null, null], [$order->fresh()->contact_name, $order->fresh()->contact_email, $order->fresh()->address, $order->fresh()->rider_note]);
        $this->assertSame('40.00', $order->fresh()->total);
        $this->assertNull($order->items()->first()->note);
        $this->assertSame(0, DB::table('addresses')->count() + DB::table('points_entries')->count());
    }

    public function test_an_open_order_has_to_finish_first(): void
    {
        $this->order(OrderStatus::Preparing);
        $this->page()->call('open', $this->customer->id)->call('erase');

        $this->assertSame('ayesha@example.com', $this->customer->fresh()->email);
    }

    public function test_customers_with_orders_can_delete_themselves_and_team_members_cannot(): void
    {
        $this->order();
        $this->actingAs($this->customer)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertGuest();
        $this->assertNull($this->customer->fresh()->email);

        $owner = User::factory()->create()->assignRole('owner');
        $this->actingAs($owner)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasErrors('password');
        $this->assertModelExists($owner);
    }
}
