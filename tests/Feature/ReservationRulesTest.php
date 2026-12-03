<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Filament\Pages\Reservations;
use App\Models\ContactMessage;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\NoShowFeeCharged;
use App\Reservations\BookingRules;
use App\Reservations\CardHold;
use App\Reservations\NoShowPayments;
use App\Reservations\TableAvailability;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\CardException;
use Tests\TestCase;

class ReservationRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private BookingRules $rules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['ember.timezone' => 'UTC', 'cashier.key' => null, 'cashier.secret' => null]);
        // Monday 7 Dec 2026, 1 pm.
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        Notification::fake();
        $this->manager = User::factory()->create()->assignRole('manager');
        $this->rules = app(BookingRules::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $overrides */
    private function booking(array $overrides = []): Reservation
    {
        return Reservation::query()->create([
            'user_id' => User::factory()->create()->id, 'party_size' => 6, 'starts_at' => '2026-12-07 18:00', 'status' => ReservationStatus::Confirmed,
            'seating' => 'any', 'contact_name' => 'Ayesha Khan', 'contact_phone' => '555', 'contact_email' => 'a@example.com',
            'card_hold' => 'held', 'stripe_payment_method' => 'pm_1', 'card_label' => 'Visa ending 4242', 'no_show_fee' => 10, ...$overrides,
        ])->refresh();
    }

    private function problem(int $minutes = 1080, int $party = 2, string $date = '2026-12-08'): ?string
    {
        return app(TableAvailability::class)->problem($date, $minutes, $party);
    }

    public function test_rules_save_and_need_the_right_permission(): void
    {
        $this->actingAs($this->manager)->get('/admin/reservations')->assertOk()->assertSee('60 seats in total')->assertDontSee('Unsaved changes');

        $page = Livewire::test(Reservations::class)
            ->set('rules.no_show_fee_per_guest', 'x')->call('save')->assertHasErrors('rules.no_show_fee_per_guest')
            ->set('rules.no_show_fee_per_guest', '15')->set('rules.max_party', '12')->set('rules.per_slot', 8)->call('save')->assertHasErrors('rules.per_slot')
            ->call('changePerSlot', 1)->call('changePerSlot', 1)->call('changeTable', 0, -1)->assertSee('Unsaved changes')
            ->call('save')->assertHasNoErrors()->assertDontSee('Unsaved changes');
        $this->assertSame([12, 12, 58, 15], [$this->rules->get('max_party'), $this->rules->get('per_slot'), $this->rules->seats(), (int) $this->rules->get('no_show_fee_per_guest')]);

        // Staff see bookings but not the rules.
        $this->manager->syncRoles(['staff']);
        $page->call('save')->assertForbidden();
        $this->actingAs($this->manager->fresh())->get('/admin/reservations')->assertOk()->assertDontSee('Booking rules');
        $this->actingAs(User::factory()->create()->assignRole('kitchen'))->get('/admin/reservations')->assertForbidden();
    }

    public function test_the_website_follows_the_rules(): void
    {
        $this->assertNull($this->problem());
        $this->assertNotNull($this->problem(1095));

        $this->rules->save(['slot_minutes' => 15, 'book_days_ahead' => 7]);
        $this->assertNull($this->problem(1095));
        $this->assertNotNull($this->problem(date: '2026-12-16'));

        $this->rules->save(['blocked' => [['date' => '2026-12-08', 'reason' => 'Private event']]]);
        $this->assertStringContainsString('call us', $this->problem());
        $this->assertNull($this->problem(date: '2026-12-09'));

        $this->rules->save(['online' => false]);
        $this->assertNotNull($this->problem(date: '2026-12-09'));
        $this->get('/reservations')->assertInertia(fn ($page) => $page->where('rules.online', false));
    }

    public function test_a_slot_stops_at_its_limit_even_with_seats_left(): void
    {
        $this->rules->save(['per_slot' => 8]);
        $this->booking(['starts_at' => '2026-12-08 18:00']);

        $this->assertNull($this->problem(1080, 2));
        $this->assertNotNull($this->problem(1080, 3));
        $this->assertNull($this->problem(1110, 8));
    }

    public function test_card_holds_follow_the_switch_and_size(): void
    {
        config(['cashier.key' => 'pk_test_x', 'cashier.secret' => 'sk_test_x']);
        $this->assertTrue(CardHold::requiredFor(6));
        $this->rules->save(['card_hold_from' => 8]);
        $this->assertFalse(CardHold::requiredFor(6));
        $this->rules->save(['card_hold' => false]);
        $this->assertFalse(CardHold::requiredFor(8));
    }

    public function test_a_no_show_fee_is_charged_once(): void
    {
        config(['cashier.key' => 'pk_test_x', 'cashier.secret' => 'sk_test_x']);
        $r = $this->booking(['status' => ReservationStatus::NoShow, 'starts_at' => '2026-12-07 12:00']);
        $this->mock(NoShowPayments::class, fn (MockInterface $m) => $m->shouldReceive('charge')->once()->andReturn('pi_1'));
        $stale = $r->fresh();

        Livewire::actingAs($this->manager)->test(Reservations::class)->assertSee('No-show fee due')->call('charge', $r->id)->assertSee('Fee charged');
        $this->assertThrows(fn () => app(CardHold::class)->chargeNoShow($stale), \RuntimeException::class);
        $this->assertSame('pi_1', $r->fresh()->no_show_charge_id);
        Notification::assertSentToTimes($r->user, NoShowFeeCharged::class, 1);
    }

    public function test_a_declined_fee_can_be_tried_again_but_an_unclear_one_cannot(): void
    {
        config(['cashier.key' => 'pk_test_x', 'cashier.secret' => 'sk_test_x']);
        $r = $this->booking(['status' => ReservationStatus::NoShow, 'starts_at' => '2026-12-07 12:00']);
        $this->mock(NoShowPayments::class, fn (MockInterface $m) => $m->shouldReceive('charge')->twice()->andThrowExceptions([new CardException('Declined'), new ApiConnectionException('Timeout')]));
        $hold = app(CardHold::class);

        $this->assertThrows(fn () => $hold->chargeNoShow($r), \RuntimeException::class);
        $this->assertTrue($r->fresh()->canChargeNoShowFee());
        $this->assertThrows(fn () => $hold->chargeNoShow($r->fresh()), \RuntimeException::class);
        $this->assertFalse($r->fresh()->canChargeNoShowFee());
        Livewire::actingAs($this->manager)->test(Reservations::class)->assertSee('Check this charge in Stripe');
    }

    public function test_a_hold_can_be_released_and_then_never_charged(): void
    {
        config(['cashier.key' => 'pk_test_x', 'cashier.secret' => 'sk_test_x']);
        $this->mock(NoShowPayments::class, function (MockInterface $m) {
            $m->shouldReceive('forget')->once();
            $m->shouldNotReceive('charge');
        });
        $r = $this->booking(['status' => ReservationStatus::NoShow, 'starts_at' => '2026-12-07 12:00']);

        Livewire::actingAs($this->manager)->test(Reservations::class)->call('release', $r->id)->assertSee('Fee waived')->call('charge', $r->id);
        $this->assertNull($r->fresh()->stripe_payment_method);
        $this->assertNull($r->fresh()->no_show_charged_at);

        $staff = User::factory()->create()->assignRole('staff');
        Livewire::actingAs($staff)->test(Reservations::class)->call('charge', $r->id)->assertForbidden();
    }

    public function test_staff_can_seat_guests_from_the_list(): void
    {
        $r = $this->booking();
        $staff = User::factory()->create()->assignRole('staff');

        Livewire::actingAs($staff)->test(Reservations::class)->assertSee('Ayesha Khan')
            ->call('move', $r->id, 'seated')->call('move', $r->id, 'completed')->call('cancelBooking', $r->id)->assertForbidden();
        $this->assertSame(ReservationStatus::Completed, $r->fresh()->status);
    }

    public function test_blocking_a_day_with_bookings_warns(): void
    {
        $this->booking(['starts_at' => '2026-12-09 18:00']);

        Livewire::actingAs($this->manager)->test(Reservations::class)
            ->set('block.date', '2026-12-01')->set('block.reason', 'Event')->call('addBlock')->assertHasErrors('block.date')
            ->set('block.date', '2026-12-09')->call('addBlock')->assertHasNoErrors()
            ->call('save')->assertNotified('Some blocked dates already have bookings');
    }

    public function test_private_dining_enquiries_arrive_from_the_contact_page(): void
    {
        $this->get('/contact?topic=events')->assertInertia(fn ($page) => $page->where('topic', 'events'));
        $send = ['topic' => 'events', 'name' => 'Sofia Marin', 'email' => 's@example.com', 'message' => 'Company holiday dinner', 'guests' => 24];
        $this->post('/contact', [...$send, 'event_date' => '2026-12-01'])->assertSessionHasErrors('event_date');
        $this->post('/contact', [...$send, 'event_date' => '2026-12-18'])->assertSessionHasNoErrors();

        Livewire::actingAs($this->manager)->test(Reservations::class)->assertSee('Sofia Marin')->assertSee('24 guests')->assertSee('1 new')
            ->call('markReplied', ContactMessage::query()->sole()->id)->assertDontSee('1 new');
    }
}
