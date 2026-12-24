<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Operations\Operations;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['ember.timezone' => 'UTC', 'ember.country' => 'gb', 'ember.chatbot' => true]);
        // Monday 7 Dec 2026, 1 pm: open.
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $overrides */
    private function order(User $user, array $overrides = []): Order
    {
        return $user->orders()->create([
            'status' => OrderStatus::Completed, 'fulfilment' => 'pickup', 'contact_name' => $user->name, 'contact_phone' => '555', 'contact_email' => $user->email,
            'payment_method' => 'cash', 'payment_status' => 'paid', 'subtotal' => 20, 'discount' => 0, 'delivery_fee' => 0, 'service_fee' => 0, 'tax' => 0,
            'tip_percent' => 0, 'tip' => 0, 'total' => 20, 'placed_at' => now(), ...$overrides,
        ]);
    }

    public function test_it_greets_with_the_opening_status_and_first_name(): void
    {
        $this->getJson('/chat/start')->assertOk()->assertJsonPath('firstName', null)->assertJsonStructure(['status' => ['open', 'label'], 'phone']);

        $this->actingAs(User::factory()->create(['name' => 'Ayesha Khan']))
            ->getJson('/chat/start')->assertJsonPath('firstName', 'Ayesha');
    }

    public function test_it_gives_the_opening_hours(): void
    {
        $this->getJson('/chat/hours')->assertOk()->assertJsonStructure(['status' => ['open', 'label'], 'hours']);
    }

    public function test_it_checks_a_postcode_against_the_delivery_areas(): void
    {
        $operations = app(Operations::class);
        $operations->save([...$operations->all(), 'zips' => ['SE1'], 'bands' => [], 'lat' => null, 'lng' => null, 'delivery_fee' => 2.99, 'free_over' => 35, 'currency' => '£']);

        $this->postJson('/chat/delivery', ['postcode' => 'se1 7pb'])
            ->assertOk()
            ->assertJsonPath('delivers', true)
            ->assertJsonPath('message', 'Good news: we deliver to SE1 7PB. Delivery is £2.99, or free on orders over £35.00.');

        $this->postJson('/chat/delivery', ['postcode' => 'SW9 1AA'])->assertOk()->assertJsonPath('delivers', false);
        $this->postJson('/chat/delivery', ['postcode' => '<script>'])->assertStatus(422);
    }

    public function test_it_serves_the_menu_with_allergen_names(): void
    {
        $this->seed(MenuSeeder::class);

        $this->getJson('/chat/menu')
            ->assertOk()
            ->assertJsonStructure(['categories', 'optionGroups', 'ordering', 'tags', 'allergens'])
            ->assertJsonPath('allergens.0', 'Gluten');
    }

    public function test_orders_need_sign_in_and_show_only_your_own(): void
    {
        $this->getJson('/chat/orders')->assertUnauthorized();

        $me = User::factory()->create();
        $mine = $this->order($me);
        $theirs = $this->order(User::factory()->create());

        $this->actingAs($me)->getJson('/chat/orders')
            ->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.number', $mine->number)
            ->assertJsonMissing(['number' => $theirs->number]);
    }

    public function test_it_lists_bookable_days_and_free_times(): void
    {
        $data = $this->getJson('/chat/booking')->assertOk()->assertJsonStructure(['online', 'maxParty', 'dates', 'times'])->json();
        $this->assertSame('Today', $data['dates'][0]['label']);

        $this->getJson('/chat/booking?party=2&date='.$data['dates'][1]['date'])->assertOk()->assertJsonStructure(['times']);
    }

    public function test_it_can_be_turned_off(): void
    {
        config(['ember.chatbot' => false]);

        $this->get('/menu')->assertInertia(fn ($page) => $page->where('chatbot', false));
    }
}
