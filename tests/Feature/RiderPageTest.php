<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Resources\Team\Pages\ManageTeam;
use App\Filament\Resources\Team\TeamResource;
use App\Models\LoyaltySettings;
use App\Models\Order;
use App\Models\User;
use App\Operations\Operations;
use App\Team\TeamRoster;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

class RiderPageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $rider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->create()->assignRole('owner');
        $this->rider = app(TeamRoster::class)->addRider($this->owner, 'Carlos Ruiz', '555 0199', 'Bike');
        $this->rider->forceFill(['on_shift' => true])->save();
    }

    /** @param array<string, mixed> $overrides */
    private function order(array $overrides = []): Order
    {
        $order = User::factory()->create()->orders()->create([
            'status' => OrderStatus::OutForDelivery, 'fulfilment' => 'delivery', 'contact_name' => 'Ayesha Khan', 'contact_phone' => '555 0102', 'contact_email' => 'a@example.com',
            'address' => ['line1' => '12 Oak Avenue', 'line2' => null, 'city' => 'Springfield', 'postcode' => '62701'], 'rider_note' => 'Gate 4',
            'payment_method' => 'cash', 'payment_status' => 'unpaid', 'subtotal' => 30, 'discount' => 0, 'delivery_fee' => 0, 'service_fee' => 0, 'tax' => 0,
            'tip_percent' => 0, 'tip' => 0, 'total' => 30, 'placed_at' => now(), 'out_for_delivery_at' => now(), 'rider_id' => $this->rider->id,
            'latitude' => 31.5604, 'longitude' => 74.3587, ...$overrides,
        ])->refresh();
        $order->items()->create(['name' => 'Ember smash burger', 'unit_price' => 15, 'quantity' => 2, 'choices' => [], 'line_total' => 30]);

        return $order;
    }

    private function link(): string
    {
        return app(TeamRoster::class)->riderLink($this->owner, $this->rider);
    }

    public function test_the_rider_sees_their_deliveries_from_their_link_without_signing_in(): void
    {
        $mine = $this->order();
        $this->order(['rider_id' => User::factory()->create()->id]);
        $this->order(['status' => OrderStatus::Completed, 'completed_at' => now()]);

        $this->get($this->link())->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $p) => $p
                ->component('rider')
                ->where('rider.firstName', 'Carlos')
                ->where('rider.onShift', true)
                ->where('rider.doneToday', 1)
                ->has('deliveries', 1)
                ->where('deliveries.0.number', $mine->number)
                ->where('deliveries.0.phone', '555 0102')
                ->where('deliveries.0.address', '12 Oak Avenue, Springfield, 62701')
                ->where('deliveries.0.collect', '$30.00')
                ->where('deliveries.0.items', ['2× Ember smash burger'])
                ->where('deliveries.0.map', 'https://www.google.com/maps/dir/?api=1&travelmode=driving&destination=31.5604000%2C74.3587000'));
    }

    public function test_delivered_finishes_only_the_riders_own_orders(): void
    {
        $mine = $this->order();
        $theirs = $this->order(['rider_id' => User::factory()->create()->id]);
        $link = $this->link();

        $this->post("{$link}/orders/{$theirs->number}/delivered")->assertRedirect($link);
        $this->assertSame(OrderStatus::OutForDelivery, $theirs->fresh()->status);

        $this->post("{$link}/orders/{$mine->number}/delivered")->assertRedirect($link);
        $this->assertSame(OrderStatus::Completed, $mine->fresh()->status);
    }

    public function test_a_wrong_replaced_or_removed_link_shows_nothing(): void
    {
        $this->get('/r/not-a-real-link')->assertNotFound();

        $old = $this->link();
        $new = app(TeamRoster::class)->newRiderLink($this->owner, $this->rider);
        $this->assertNotSame($old, $new);
        $this->get($old)->assertNotFound();
        $this->get($new)->assertOk();

        app(TeamRoster::class)->remove($this->owner, $this->rider);
        $this->get($new)->assertNotFound();
    }

    public function test_owners_get_the_link_and_qr_code_from_the_team_page(): void
    {
        $this->actingAs($this->owner);

        Livewire::test(ManageTeam::class)
            ->assertActionVisible(TestAction::make('riderLink')->table($this->rider))
            ->assertActionVisible(TestAction::make('newRiderLink')->table($this->rider))
            ->assertActionHidden(TestAction::make('riderLink')->table($this->owner));

        $view = TeamResource::riderLinkView($this->link());
        $this->assertSame($this->link(), $view['url']);
        $this->assertStringContainsString('<svg', $view['qr']);

        $this->assertArrayNotHasKey('rider_token', $this->rider->fresh()->toArray());
    }

    public function test_the_birthday_treat_amount_follows_the_currency_sign(): void
    {
        $this->assertSame('$10 off', LoyaltySettings::named(['name' => '{amount} off', 'value' => 10.0])['name']);

        app(Operations::class)->save([...app(Operations::class)->all(), 'currency' => 'Rs']);
        $this->assertSame('Rs 10 off', LoyaltySettings::named(['name' => '{amount} off', 'value' => 10.0])['name']);
        $this->assertSame('Free dessert', LoyaltySettings::named(['name' => 'Free dessert', 'value' => 8.99])['name']);
    }
}
