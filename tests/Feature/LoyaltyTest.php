<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\Loyalty;
use App\Models\Dish;
use App\Models\LoyaltySettings;
use App\Models\Order;
use App\Models\Reward;
use App\Models\User;
use App\Notifications\ClubMessage;
use App\Orders\CancelOrder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class LoyaltyTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Dish $ribs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['ember.timezone' => 'UTC', 'cashier.key' => null, 'cashier.secret' => null]);
        Notification::fake();
        // Monday 7 Dec 2026, 1 pm.
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        $this->customer = User::factory()->create(['phone' => null]);
        $this->ribs = Dish::factory()->create(['name' => 'Ribs', 'price' => 20.50]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function cart(?string $reward = null): array
    {
        return [
            'lines' => [['dishId' => $this->ribs->id, 'choiceIds' => [], 'qty' => 2, 'note' => null]],
            'fulfilment' => 'pickup', 'phone' => '5550102030', 'payment_method' => 'cash', 'reward' => $reward,
        ];
    }

    private function place(?string $reward = null): Order
    {
        $this->actingAs($this->customer)->post('/checkout', $this->cart($reward))->assertSessionHasNoErrors();

        return Order::query()->latest('id')->firstOrFail();
    }

    private function give(int $points): void
    {
        $this->customer->pointsEntries()->create(['points' => $points, 'reason' => 'Test']);
    }

    private function dessert(): string
    {
        return (string) Reward::query()->where('points', 300)->value('id');
    }

    public function test_a_completed_order_earns_points_on_food_once(): void
    {
        $order = $this->place();
        $this->assertSame(0, $this->customer->pointsBalance());

        $order->moveTo(OrderStatus::Completed);
        $order->moveTo(OrderStatus::Ready);
        $order->moveTo(OrderStatus::Completed);

        $this->assertSame(41, $this->customer->pointsBalance());
    }

    public function test_a_reward_takes_money_off_and_points_come_back_when_cancelled(): void
    {
        $this->give(320);

        $this->actingAs($this->customer)->postJson('/checkout/quote', $this->cart($this->dessert()))
            ->assertOk()
            ->assertJson(['rewardValue' => 8.99, 'tax' => 2.64, 'total' => 36.15, 'pointsEarned' => 32]);

        $order = $this->place($this->dessert());
        $this->assertSame(['8.99', '36.15', 'Free dessert'], [$order->reward_value, $order->total, $order->reward_name]);
        $this->assertSame(20, $this->customer->pointsBalance());

        app(CancelOrder::class)->handle($order);
        $this->assertSame(320, $this->customer->pointsBalance());
    }

    public function test_rewards_the_customer_cannot_afford_are_refused(): void
    {
        $this->give(299);

        $this->actingAs($this->customer)->post('/checkout', $this->cart($this->dessert()))->assertSessionHasErrors('reward');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_paused_club_neither_earns_nor_redeems(): void
    {
        LoyaltySettings::current()->fill(['is_on' => false])->save();
        $this->give(500);

        $this->place()->moveTo(OrderStatus::Completed);
        $this->assertSame(500, $this->customer->pointsBalance());
        $this->post('/checkout', $this->cart($this->dessert()))->assertSessionHasErrors('reward');
        $this->get('/account')->assertInertia(fn ($page) => $page->where('club', null));
    }

    public function test_welcome_points_come_once_after_verifying(): void
    {
        event(new Verified($this->customer));
        event(new Verified($this->customer));

        $this->assertSame(50, $this->customer->pointsBalance());
        $this->actingAs($this->customer)->get('/account')
            ->assertInertia(fn ($page) => $page->where('club.points', 50)->where('club.next.toGo', 250));
    }

    public function test_the_birthday_treat_works_once_and_not_if_the_date_was_just_entered(): void
    {
        $this->customer->forceFill(['birthday' => '12-05', 'birthday_saved_at' => now()])->save();
        $this->actingAs($this->customer)->post('/checkout', $this->cart('birthday'))->assertSessionHasErrors('reward');

        $this->customer->forceFill(['birthday_saved_at' => now()->subMonth()])->save();
        $this->assertSame('8.99', $this->place('birthday')->reward_value);
        $this->post('/checkout', $this->cart('birthday'))->assertSessionHasErrors('reward');
    }

    public function test_double_points_on_the_birthday_only(): void
    {
        LoyaltySettings::current()->fill(['birthday_treat' => 'double'])->save();
        $this->customer->forceFill(['birthday' => '12-07', 'birthday_saved_at' => now()->subMonth()])->save();

        $this->place()->moveTo(OrderStatus::Completed);
        $this->assertSame(82, $this->customer->pointsBalance());

        $this->travel(1)->days();
        $this->place()->moveTo(OrderStatus::Completed);
        $this->assertSame(123, $this->customer->pointsBalance());
    }

    public function test_birthday_is_saved_at_sign_up_and_changes_once_a_year(): void
    {
        $new = ['first_name' => 'Ayesha', 'last_name' => 'Khan', 'email' => 'a@example.com', 'phone' => '5550102030', 'password' => 'a-good-long-password', 'terms' => '1'];
        $this->post('/register', [...$new, 'birth_month' => '2', 'birth_day' => '30'])->assertSessionHasErrors('birthday');
        $this->post('/register', [...$new, 'birth_month' => '2', 'birth_day' => '29'])->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'a@example.com')->sole();
        $this->assertSame('02-29', $user->birthday);

        $profile = ['first_name' => 'Ayesha', 'last_name' => 'Khan', 'email' => 'a@example.com', 'phone' => null];
        $this->actingAs($user)->patch('/account/profile', [...$profile, 'birth_month' => 12, 'birth_day' => 8])->assertSessionHasErrors('birthday');
        $this->patch('/account/profile', [...$profile, 'birth_month' => '', 'birth_day' => ''])->assertSessionHasNoErrors();
        $this->patch('/account/profile', [...$profile, 'birth_month' => 12, 'birth_day' => 8])->assertSessionHasErrors('birthday');
        $this->assertNull($user->fresh()->birthday);
    }

    public function test_points_expire_only_after_a_months_notice(): void
    {
        $this->give(120);
        $this->travel(11)->months();
        $this->travel(5)->days();
        $this->artisan('ember:loyalty-daily');
        $this->artisan('ember:loyalty-daily');
        Notification::assertSentToTimes($this->customer, ClubMessage::class, 1);

        $this->travel(20)->days();
        $this->artisan('ember:loyalty-daily');
        $this->assertSame(120, $this->customer->pointsBalance());

        $this->travel(15)->days();
        $this->artisan('ember:loyalty-daily');
        $this->assertSame(0, $this->customer->pointsBalance());
    }

    public function test_unpaid_card_orders_give_the_reward_back_after_a_day(): void
    {
        $this->give(300);
        $order = $this->place($this->dessert());
        $order->forceFill(['status' => OrderStatus::AwaitingPayment])->save();

        $this->artisan('ember:loyalty-daily');
        $this->assertSame(0, $this->customer->pointsBalance());

        $this->travel(25)->hours();
        $this->artisan('ember:loyalty-daily');
        $this->assertSame(300, $this->customer->pointsBalance());
    }

    public function test_birthday_email_goes_once(): void
    {
        $this->customer->forceFill(['birthday' => '12-07', 'birthday_saved_at' => now()->subMonth()])->save();
        $this->artisan('ember:loyalty-daily');
        $this->artisan('ember:loyalty-daily');

        Notification::assertSentToTimes($this->customer, ClubMessage::class, 1);
    }

    public function test_the_admin_page_saves_valid_rules(): void
    {
        $manager = User::factory()->create()->assignRole('manager');
        $this->actingAs($manager)->get('/admin/loyalty')->assertOk()->assertSee('Free dessert')->assertDontSee('Unsaved changes');

        Livewire::test(Loyalty::class)
            ->set('rules.points_per_dollar', '20')->call('save')->assertHasErrors('rules.points_per_dollar')
            ->set('rules.points_per_dollar', '1.5')->assertSee('Unsaved changes')
            ->call('addReward')->set('rewards.3.name', 'Party tray')->set('rewards.3.value', '60')
            ->set('rewards.3.points', '900')->call('save')->assertHasErrors('rewards.3.points')
            ->set('rewards.3.points', '1500')->call('removeReward', 0)->call('save')
            ->assertHasNoErrors()->assertDontSee('Unsaved changes');

        $this->assertSame(1.5, LoyaltySettings::current()->points_per_dollar);
        $this->assertSame([500, 1000, 1500], Reward::query()->orderBy('points')->pluck('points')->all());
        $this->assertSame(1, LoyaltySettings::query()->count());
    }

    public function test_staff_cannot_open_or_change_loyalty(): void
    {
        $manager = User::factory()->create()->assignRole('manager');
        $page = Livewire::actingAs($manager)->test(Loyalty::class);
        $manager->syncRoles(['staff']);

        $page->call('save')->assertForbidden();
        $this->actingAs($manager->fresh())->get('/admin/loyalty')->assertForbidden();
    }
}
