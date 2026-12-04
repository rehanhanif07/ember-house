<?php

namespace Tests\Feature;

use App\Models\User;
use App\Payments\SavedCards;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class SavedCardsTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = User::factory()->create(['stripe_id' => 'cus_1', 'pm_type' => 'visa', 'pm_last_four' => '4242']);
    }

    private function stripeOn(): void
    {
        config(['cashier.key' => 'pk_test_x', 'cashier.secret' => 'sk_test_x']);
    }

    public function test_without_card_payments_the_tab_and_tile_are_hidden(): void
    {
        config(['cashier.key' => null, 'cashier.secret' => null]);

        $this->actingAs($this->customer)->get('/account?tab=payments')->assertInertia(fn (Assert $p) => $p
            ->where('tab', 'overview')
            ->where('cardsEnabled', false)
            ->where('defaultCard', null));
        $this->post('/account/cards/pm_1/default')->assertNotFound();
    }

    public function test_the_overview_shows_the_default_card_without_asking_stripe(): void
    {
        $this->stripeOn();
        $this->mock(SavedCards::class, fn (MockInterface $m) => $m->shouldNotReceive('list'));

        $this->actingAs($this->customer)->get('/account')->assertInertia(fn (Assert $p) => $p
            ->where('cardsEnabled', true)
            ->where('defaultCard', 'Visa •••• 4242')
            ->where('cards', []));
    }

    public function test_the_payment_methods_tab_lists_the_cards(): void
    {
        $this->stripeOn();
        $cards = [
            ['id' => 'pm_1', 'brand' => 'Visa', 'last4' => '4242', 'expires' => '12/28', 'default' => true],
            ['id' => 'pm_2', 'brand' => 'Mastercard', 'last4' => '8210', 'expires' => '06/27', 'default' => false],
        ];
        $this->mock(SavedCards::class, fn (MockInterface $m) => $m->shouldReceive('list')->once()->andReturn($cards));

        $this->actingAs($this->customer)->get('/account?tab=payments')->assertInertia(fn (Assert $p) => $p
            ->where('tab', 'payments')
            ->where('cards', $cards));
    }

    public function test_stripe_not_answering_shows_a_message_instead_of_an_error_page(): void
    {
        $this->stripeOn();
        $this->mock(SavedCards::class, function (MockInterface $m) {
            $m->shouldReceive('list')->andThrow(new RuntimeException('Stripe is down'));
            $m->shouldReceive('remove')->andThrow(new RuntimeException('Stripe is down'));
        });

        $this->actingAs($this->customer)->get('/account?tab=payments')->assertOk()->assertInertia(fn (Assert $p) => $p->where('cards', null));
        $this->from('/account?tab=payments')->delete('/account/cards/pm_1')->assertRedirect('/account?tab=payments')->assertSessionHasErrors('cards');
    }

    public function test_customers_make_a_card_default_or_remove_it(): void
    {
        $this->stripeOn();
        $this->mock(SavedCards::class, function (MockInterface $m) {
            $m->shouldReceive('makeDefault')->once()->withArgs(fn (User $u, string $id) => $u->is($this->customer) && $id === 'pm_2');
            $m->shouldReceive('remove')->once()->withArgs(fn (User $u, string $id) => $u->is($this->customer) && $id === 'pm_1');
        });

        $this->actingAs($this->customer)->from('/account?tab=payments')->post('/account/cards/pm_2/default')->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->from('/account?tab=payments')->delete('/account/cards/pm_1')->assertSessionHasNoErrors();
    }

    public function test_someone_elses_card_is_not_found(): void
    {
        $this->stripeOn();
        $this->mock(SavedCards::class, fn (MockInterface $m) => $m->shouldReceive('remove')->andThrow(new NotFoundHttpException));

        $this->actingAs($this->customer)->delete('/account/cards/pm_other')->assertNotFound();
    }

    public function test_card_brands_read_naturally(): void
    {
        $this->assertSame('Visa', SavedCards::brand('visa'));
        $this->assertSame('American Express', SavedCards::brand('amex'));
    }
}
