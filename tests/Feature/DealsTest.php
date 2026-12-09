<?php

namespace Tests\Feature;

use App\Deals\DealBuilder;
use App\Enums\Allergen;
use App\Enums\DishStatus;
use App\Enums\DishTag;
use App\Enums\OrderStatus;
use App\Filament\Pages\Deals;
use App\Models\Category;
use App\Models\Dish;
use App\Models\OptionGroup;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class DealsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Dish $ribs;

    private Category $drinks;

    private Dish $cola;

    private Dish $lassi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['ember.timezone' => 'UTC', 'cashier.key' => null, 'cashier.secret' => null]);
        // Monday 7 Dec 2026, 1 pm.
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        $this->manager = User::factory()->create()->assignRole('manager');
        $this->ribs = Dish::factory()->create(['name' => 'Ribs', 'price' => 28, 'allergens' => [Allergen::Milk]]);
        $this->drinks = Category::factory()->create(['name' => 'Drinks', 'is_visible' => true]);
        $this->cola = Dish::factory()->create(['name' => 'Cola', 'price' => 2.50, 'category_id' => $this->drinks->id, 'position' => 1]);
        $this->lassi = Dish::factory()->create(['name' => 'Lassi', 'price' => 6, 'category_id' => $this->drinks->id, 'position' => 2, 'allergens' => [Allergen::TreeNuts]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Ribs and any 2 drinks, worth $33. */
    private function deal(array $form = []): Dish
    {
        Livewire::actingAs($this->manager)->test(Deals::class)
            ->call('create')
            ->set('form', ['name' => 'Rib night', 'description' => 'For one hungry person', 'pricing' => 'fixed', 'price' => '25', 'percent' => 10, 'schedule' => 'always', 'show_on_home' => true, 'show_on_menu' => true, 'image' => null, ...$form])
            ->set('items', [['id' => null, 'pick' => "dish:{$this->ribs->id}", 'quantity' => 1], ['id' => null, 'pick' => "category:{$this->drinks->id}", 'quantity' => 2]])
            ->call('save')->assertHasNoErrors()->assertSet('editing', null);

        return Dish::query()->where('name', 'Rib night')->sole();
    }

    /** @return array<int, int> one choice per drink group */
    private function pick(Dish $deal, Dish ...$drinks): array
    {
        return $deal->optionGroups()->with('choices')->get()->values()
            ->map(fn (OptionGroup $g, int $i) => $g->choices->firstWhere('dish_id', $drinks[$i]->id)->id)->all();
    }

    private function quote(Dish $deal, array $choices, array $more = [])
    {
        return $this->actingAs($this->manager)->postJson('/checkout/quote', [
            'lines' => [['dishId' => $deal->id, 'choiceIds' => $choices, 'qty' => 1, 'note' => null]], 'fulfilment' => 'pickup', ...$more,
        ])->assertOk();
    }

    public function test_only_people_who_manage_promotions_get_in(): void
    {
        $this->actingAs($this->manager)->get('/admin/deals')->assertOk();
        $page = Livewire::test(Deals::class)->call('create');
        $this->manager->syncRoles(['staff']);
        $page->call('save')->assertForbidden();
        $this->actingAs($this->manager->fresh())->get('/admin/deals')->assertForbidden();
    }

    public function test_a_deal_is_priced_and_gets_its_choices(): void
    {
        $deal = $this->deal();

        $this->assertSame(['25.00', '33.00'], [$deal->price, $deal->compare_at_price]);
        $this->assertTrue($deal->hasTag(DishTag::Deal));
        // Whatever they pick: milk from the ribs, nuts from the lassi.
        $this->assertEqualsCanonicalizing([Allergen::Milk, Allergen::TreeNuts], $deal->allergens->all());
        $this->assertSame(['Choose your drink (1 of 2)', 'Choose your drink (2 of 2)'], $deal->optionGroups->pluck('title')->all());
    }

    public function test_the_editor_checks_the_items_and_price(): void
    {
        Livewire::actingAs($this->manager)->test(Deals::class)->call('create')
            ->set('form.name', 'X')->call('save')->assertHasErrors(['form.name', 'form.price'])
            ->set('form.name', 'Solo')->set('form.price', '5')->call('save')->assertHasErrors('items')
            ->set('items', [['id' => null, 'pick' => "dish:{$this->cola->id}", 'quantity' => 2]])->call('save')->assertHasErrors('form.price')
            ->set('items.0.pick', 'dish:99999')->call('save')->assertHasErrors('items.0.pick');
        $this->assertSame(3, Dish::query()->count());
    }

    public function test_customers_order_it_and_the_kitchen_sees_everything_in_it(): void
    {
        $deal = $this->deal();
        $choices = $this->pick($deal, $this->cola, $this->lassi);

        // The dearer drink costs nothing extra.
        $this->quote($deal, $choices)->assertJson(['subtotal' => 25, 'errors' => []]);
        $this->assertNotEmpty($this->quote($deal, [$choices[0]])->json('errors'));

        $this->post('/checkout', ['lines' => [['dishId' => $deal->id, 'choiceIds' => $choices, 'qty' => 1, 'note' => null]], 'fulfilment' => 'pickup', 'phone' => '5550102030', 'payment_method' => 'cash'])->assertSessionHasNoErrors();
        Order::query()->sole()->moveTo(OrderStatus::Preparing);
        $this->get('/staff/kitchen')->assertInertia(fn ($page) => $page->where('tickets.0.items.0.mods', ['1× Ribs', 'Cola', 'Lassi']));

        $this->get('/account')->assertInertia(fn ($page) => $page->has('liveOrder'));
        Order::query()->sole()->moveTo(OrderStatus::Completed);
        $this->get('/account')->assertInertia(fn ($page) => $page->where('pastOrders.0.reorder.0.choiceIds', $choices));
    }

    public function test_the_account_page_checks_every_past_order_in_the_same_few_queries(): void
    {
        $deal = $this->deal();
        $choices = $this->pick($deal, $this->cola, $this->lassi);
        $place = function () use ($deal, $choices) {
            $this->post('/checkout', ['lines' => [['dishId' => $deal->id, 'choiceIds' => $choices, 'qty' => 1, 'note' => null]], 'fulfilment' => 'pickup', 'phone' => '5550102030', 'payment_method' => 'cash'])->assertSessionHasNoErrors();
            Order::query()->latest('id')->first()->moveTo(OrderStatus::Completed);
        };
        $queries = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/account')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $place();
        $one = $queries();
        $place();
        $place();

        // "Order again" loads the dishes once for all past orders, not once per order.
        $this->assertSame($one, $queries());
        $this->get('/account')->assertInertia(fn ($page) => $page->has('pastOrders', 3)->where('pastOrders.2.reorder.0.choiceIds', $choices));
    }

    public function test_it_cannot_be_ordered_when_something_inside_is_gone(): void
    {
        $deal = $this->deal();
        $choices = $this->pick($deal, $this->cola, $this->lassi);

        $this->lassi->update(['status' => DishStatus::SoldOut]);
        $this->assertStringContainsString('Lassi', $this->quote($deal, $choices)->json('errors')['lines.0']);
        $this->assertSame([], $this->quote($deal, $this->pick($deal, $this->cola, $this->cola))->json('errors'));

        $this->ribs->update(['status' => DishStatus::SoldOut]);
        $this->assertStringContainsString('Ribs', $this->quote($deal, $this->pick($deal, $this->cola, $this->cola))->json('errors')['lines.0']);
        $this->get('/menu')->assertInertia(function ($page) {
            $this->assertTrue(collect($page->toArray()['props']['categories'])->flatMap(fn ($c) => $c['dishes'])->firstWhere('name', 'Rib night')['soldOut']);
        });
    }

    public function test_percent_deals_follow_dish_prices_and_choices_follow_the_menu(): void
    {
        $deal = $this->deal(['pricing' => 'percent', 'percent' => 20, 'price' => '']);
        $this->assertSame('26.40', $deal->price);
        $first = $this->pick($deal, $this->cola, $this->cola);

        $this->ribs->update(['price' => 38]);
        Dish::factory()->create(['name' => 'Tea', 'price' => 3, 'category_id' => $this->drinks->id, 'position' => 3]);
        $this->lassi->update(['status' => DishStatus::Hidden]);

        $deal->refresh();
        $this->assertSame(['34.40', '43.00'], [$deal->price, $deal->compare_at_price]);
        $this->assertSame(['Cola', 'Tea'], $deal->optionGroups()->first()->choices->pluck('name')->all());
        $this->assertSame($first, $this->pick($deal, $this->cola, $this->cola));
    }

    public function test_pausing_and_where_it_shows(): void
    {
        $deal = $this->deal(['show_on_menu' => false]);
        $onMenu = fn () => collect($this->get('/menu')->viewData('page')['props']['categories'])->flatMap(fn ($c) => $c['dishes'])->firstWhere('name', 'Rib night');
        $onHome = fn () => collect($this->get('/')->viewData('page')['props']['deals'])->pluck('name')->contains('Rib night');

        // Homepage only: the link from there still has to open it.
        $this->assertFalse($onMenu()['listed']);
        $this->assertTrue($onHome());

        Livewire::actingAs($this->manager)->test(Deals::class)->call('toggle', (string) $deal->id);
        $this->assertNull($onMenu());
        $this->assertFalse($onHome());
    }

    public function test_editing_keeps_other_option_groups_and_the_dish_form_keeps_the_deals(): void
    {
        $deal = $this->deal();
        $spice = OptionGroup::factory()->create();
        $deal->syncOptionGroups([$spice->id]);
        $this->assertSame(3, $deal->optionGroups()->count());

        Livewire::actingAs($this->manager)->test(Deals::class)->call('edit', $deal->id)
            ->assertSet('extraGroups', [(string) $spice->id])
            ->call('changeQuantity', 1, -1)->call('save')->assertHasNoErrors();
        $this->assertSame(2, $deal->optionGroups()->count());
        $this->actingAs($this->manager)->get('/admin/menu/options')->assertOk()->assertDontSee('Deal item');
    }

    public function test_ordinary_dishes_cannot_be_changed_from_here(): void
    {
        Livewire::actingAs($this->manager)->test(Deals::class)->call('toggle', (string) $this->ribs->id)->assertNotFound();
        $this->assertSame(DishStatus::Available, $this->ribs->fresh()->status);
        $this->assertFalse(app(DealBuilder::class)->parts()->whereKey($this->deal()->id)->exists());
    }
}
