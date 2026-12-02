<?php

namespace Tests\Feature;

use App\Enums\DishStatus;
use App\Models\Category;
use App\Models\Dish;
use App\Models\OptionGroup;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_guests_see_the_full_menu(): void
    {
        $this->seed(MenuSeeder::class);

        $this->get('/menu')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('menu')
                ->has('categories', 8)
                ->has('categories.0.dishes', 3)
                ->where('categories.0.name', 'Deals & combos')
                ->where('specialId', Dish::query()->where('slug', 'signature-bbq-ribs')->value('id'))
                ->where('favouriteIds', [])
                ->has('optionGroups')
                ->has('ordering.deliveryFee'));
    }

    public function test_hidden_dishes_and_categories_stay_off_the_menu_but_sold_out_dishes_show(): void
    {
        $category = Category::factory()->create(['name' => 'Grill']);
        Dish::factory()->for($category)->create(['name' => 'On the menu', 'position' => 1]);
        Dish::factory()->for($category)->soldOut()->create(['name' => 'All gone', 'position' => 2]);
        Dish::factory()->for($category)->hidden()->create(['name' => 'Secret', 'position' => 3]);
        Dish::factory()->for(Category::factory()->hidden())->create(['name' => 'In a hidden category']);

        $this->get('/menu')->assertInertia(fn (Assert $page) => $page
            ->has('categories', 1)
            ->has('categories.0.dishes', 2)
            ->where('categories.0.dishes.0.name', 'On the menu')
            ->where('categories.0.dishes.0.soldOut', false)
            ->where('categories.0.dishes.1.name', 'All gone')
            ->where('categories.0.dishes.1.soldOut', true));
    }

    public function test_dishes_carry_their_option_groups_in_order_with_choices(): void
    {
        $dish = Dish::factory()->create();
        $size = OptionGroup::factory()->create(['title' => 'Choose your size', 'is_required' => true]);
        $extras = OptionGroup::factory()->multiple()->create(['title' => 'Add extras', 'max_choices' => 3]);
        $size->choices()->create(['name' => 'Regular', 'price' => 0, 'is_default' => true, 'is_available' => true, 'position' => 1]);
        $size->choices()->create(['name' => 'Large', 'price' => 4, 'is_default' => false, 'is_available' => true, 'position' => 2]);
        $dish->optionGroups()->attach([$extras->id => ['position' => 1], $size->id => ['position' => 2]]);

        $this->get('/menu')->assertInertia(fn (Assert $page) => $page
            ->where('categories.0.dishes.0.optionGroupIds', [$extras->id, $size->id])
            ->where("optionGroups.{$size->id}.required", true)
            ->where("optionGroups.{$size->id}.multiple", false)
            ->where("optionGroups.{$size->id}.choices.1.name", 'Large')
            ->where("optionGroups.{$size->id}.choices.1.price", 4)
            ->where("optionGroups.{$extras->id}.max", 3));
    }

    public function test_serving_windows_and_times_use_the_restaurant_time_zone(): void
    {
        config(['ember.timezone' => 'Asia/Karachi']);
        Carbon::setTestNow(Carbon::parse('2026-12-02 06:30', 'UTC'));
        Dish::factory()->create(['available_from' => '17:00', 'available_until' => '22:00', 'available_days' => [1, 2]]);

        $this->get('/menu')->assertInertia(fn (Assert $page) => $page
            ->where('ordering.today', '2026-12-02')
            ->where('ordering.nowMinutes', 11 * 60 + 30)
            ->where('categories.0.dishes.0.window', ['from' => '17:00', 'until' => '22:00', 'days' => [1, 2]]));

        Carbon::setTestNow();
    }

    public function test_only_one_dish_is_the_chefs_special(): void
    {
        $ribs = Dish::factory()->create(['is_special' => true]);
        $brisket = Dish::factory()->create();

        $brisket->update(['is_special' => true]);

        $this->assertFalse($ribs->fresh()->is_special);
        $this->assertTrue($brisket->fresh()->is_special);
    }

    public function test_a_sold_out_special_is_not_featured(): void
    {
        Dish::factory()->create(['is_special' => true, 'status' => DishStatus::SoldOut]);

        $this->get('/menu')->assertInertia(fn (Assert $page) => $page->where('specialId', null));
    }

    public function test_customers_can_save_and_remove_favourites(): void
    {
        $user = User::factory()->create();
        $dish = Dish::factory()->create();

        $this->actingAs($user)->from('/menu')->post("/favourites/{$dish->slug}")->assertRedirect('/menu');
        $this->actingAs($user)->post("/favourites/{$dish->slug}");

        $this->assertSame([$dish->id], $user->favouriteDishes()->pluck('dishes.id')->all());
        $this->get('/menu')->assertInertia(fn (Assert $page) => $page->where('favouriteIds', [$dish->id]));

        $this->actingAs($user)->delete("/favourites/{$dish->slug}");

        $this->assertSame(0, $user->favouriteDishes()->count());
    }

    public function test_guests_are_sent_to_sign_in_to_save_favourites(): void
    {
        $dish = Dish::factory()->create();

        $this->post("/favourites/{$dish->slug}")->assertRedirect('/login');
        $this->assertDatabaseCount('favourites', 0);
    }
}
