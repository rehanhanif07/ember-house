<?php

namespace Tests\Feature;

use App\Enums\DishStatus;
use App\Enums\StaffRole;
use App\Filament\Pages\Deals;
use App\Filament\Pages\MenuCategories;
use App\Filament\Pages\MenuOptions;
use App\Filament\Pages\MenuProducts;
use App\Models\Category;
use App\Models\Dish;
use App\Models\OptionChoice;
use App\Models\OptionGroup;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function staffMember(StaffRole $role): User
    {
        return User::factory()->create()->assignRole($role->value);
    }

    public function test_the_menu_seeder_builds_the_designed_menu_and_is_safe_to_rerun(): void
    {
        $this->seed(MenuSeeder::class);
        $counts = [Category::count(), Dish::count(), OptionGroup::count()];

        $this->seed(MenuSeeder::class);

        $this->assertSame([8, 29, 29], $counts);
        $this->assertSame($counts, [Category::count(), Dish::count(), OptionGroup::count()]);
        $this->assertTrue(Dish::query()->whereNotNull('image_path')->exists());
        Storage::disk('public')->assertExists(Dish::query()->whereNotNull('image_path')->value('image_path'));
    }

    public function test_slugs_are_unique(): void
    {
        $a = Dish::factory()->create(['name' => 'Ember Burger']);
        $b = Dish::factory()->create(['name' => 'Ember Burger']);

        $this->assertSame('ember-burger', $a->slug);
        $this->assertNotSame($a->slug, $b->slug);
    }

    public function test_deal_saving_is_the_difference_to_the_original_price(): void
    {
        $this->assertSame(6.5, Dish::factory()->make(['price' => 24, 'compare_at_price' => 30.5])->dealSaving());
        $this->assertNull(Dish::factory()->make(['price' => 24, 'compare_at_price' => null])->dealSaving());
        $this->assertNull(Dish::factory()->make(['price' => 24, 'compare_at_price' => 20])->dealSaving());
    }

    public function test_a_dish_is_orderable_only_inside_its_own_and_its_categorys_serving_window(): void
    {
        $brunch = Category::factory()->create(['available_days' => [6, 7]]);
        $dish = Dish::factory()->for($brunch)->create(['available_from' => '17:00', 'available_until' => '22:00']);

        $saturdayEvening = Carbon::parse('2026-12-05 18:30');
        $saturdayNoon = Carbon::parse('2026-12-05 12:00');
        $mondayEvening = Carbon::parse('2026-12-07 18:30');

        $this->assertTrue($dish->isOrderableAt($saturdayEvening));
        $this->assertFalse($dish->isOrderableAt($saturdayNoon));
        $this->assertFalse($dish->isOrderableAt($mondayEvening));

        $dish->update(['status' => DishStatus::SoldOut]);
        $this->assertFalse($dish->isOrderableAt($saturdayEvening));
    }

    public function test_hidden_categories_hide_their_dishes(): void
    {
        $dish = Dish::factory()->for(Category::factory()->hidden())->create();

        $this->assertFalse($dish->isOrderableAt(now()));
    }

    public function test_menu_editors_can_open_every_menu_screen(): void
    {
        $this->seed(MenuSeeder::class);
        $dish = Dish::query()->whereDoesntHave('dealItems')->first();
        $group = OptionGroup::query()->whereNull('deal_item_id')->first();

        foreach ([StaffRole::Owner, StaffRole::Manager] as $role) {
            $this->actingAs($this->staffMember($role));

            $this->get('/admin/menu')->assertOk()->assertSee($dish->name);
            $this->get("/admin/menu?dish={$dish->id}")->assertOk()->assertSee('Edit dish');
            $this->get('/admin/menu/categories')->assertOk()->assertSee('Add a category');
            $this->get("/admin/menu/options?group={$group->id}")->assertOk()->assertSee($group->name);
        }
    }

    public function test_floor_and_kitchen_staff_cannot_edit_the_menu(): void
    {
        foreach ([StaffRole::Staff, StaffRole::Kitchen] as $role) {
            $this->actingAs($this->staffMember($role));

            foreach (['/admin/menu', '/admin/menu/categories', '/admin/menu/options'] as $url) {
                $this->get($url)->assertForbidden();
            }
        }
    }

    public function test_a_manager_can_add_a_dish_with_option_groups_in_order(): void
    {
        $category = Category::factory()->create();
        $size = OptionGroup::factory()->create(['name' => 'Size', 'is_required' => true]);
        $size->choices()->createMany([['name' => 'Small', 'price' => 0, 'position' => 1], ['name' => 'Large', 'price' => 4, 'position' => 2]]);
        $extras = OptionGroup::factory()->multiple()->create(['name' => 'Extras', 'is_required' => false, 'max_choices' => null]);
        $extras->choices()->createMany([['name' => 'Cheese', 'price' => 1.5, 'position' => 1], ['name' => 'Bacon', 'price' => 2.5, 'position' => 2]]);

        Livewire::actingAs($this->staffMember(StaffRole::Manager))->test(MenuProducts::class)
            ->call('create')
            ->set('form.name', 'Smoky Margherita')
            ->set('form.category_id', (string) $category->id)
            ->set('form.price', '14.50')
            ->set('form.served', 'lunch')
            ->call('toggleGroup', $extras->id)->call('toggleGroup', $size->id)
            ->assertSee('Customers see from $14.50 up to $22.50 depending on the options chosen.')
            ->call('toggleIn', 'allergens', 'gluten')->call('toggleIn', 'allergens', 'milk')
            ->set('photo', UploadedFile::fake()->image('pizza.jpg', 1200, 1200))
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editing', null);

        $dish = Dish::query()->where('name', 'Smoky Margherita')->firstOrFail();
        $this->assertSame('14.50', $dish->price);
        $this->assertSame(['Extras', 'Size'], $dish->optionGroups->pluck('name')->all());
        $this->assertCount(2, $dish->allergens);
        $this->assertSame('12:00:00', $dish->available_from);
        $this->assertSame('Lunch only · 12–4 pm', $dish->availability_label);
        Storage::disk('public')->assertExists($dish->image_path);
    }

    public function test_editing_keeps_custom_hours_and_can_mark_a_dish_sold_out(): void
    {
        $dish = Dish::factory()->create(['available_from' => '18:30', 'available_until' => '22:00', 'availability_label' => 'Late menu']);

        Livewire::actingAs($this->staffMember(StaffRole::Manager))->test(MenuProducts::class)
            ->call('edit', $dish->id)
            ->assertSet('form.served', 'custom')
            ->call('setStatus', DishStatus::SoldOut->value)
            ->call('save')
            ->assertHasNoErrors();

        $dish->refresh();
        $this->assertSame(DishStatus::SoldOut, $dish->status);
        $this->assertSame('Late menu', $dish->availability_label);
        $this->assertSame('18:30:00', $dish->available_from);
    }

    public function test_the_dish_list_filters_and_leaves_deals_out(): void
    {
        $this->seed(MenuSeeder::class);
        $deal = Dish::query()->whereHas('dealItems')->first() ?? Dish::query()->whereJsonContains('tags', 'deal')->firstOrFail();
        $ribs = Dish::query()->where('name', 'like', '%ribs%')->whereDoesntHave('dealItems')->firstOrFail();

        $page = Livewire::actingAs($this->staffMember(StaffRole::Manager))->test(MenuProducts::class)
            ->assertSee($ribs->name)->assertDontSee($deal->name)
            ->set('search', 'zzz')->assertDontSee($ribs->name)
            ->set('search', '')->set('category', (string) $ribs->category_id)->assertSee($ribs->name);

        $page->call('edit', $deal->id)->assertNotFound();
    }

    public function test_a_manager_can_make_and_change_an_option_group(): void
    {
        $page = Livewire::actingAs($this->staffMember(StaffRole::Manager))->test(MenuOptions::class)
            ->call('newGroup')
            ->set('group.name', 'Burger doneness')
            ->set('choices.0.name', 'Medium')
            ->set('choices.1.name', 'Well done')
            ->call('addChoice')->set('choices.2.name', 'Rare')->set('choices.2.price', '1')
            ->call('makeDefault', 1)
            ->call('save')
            ->assertHasNoErrors();

        $group = OptionGroup::query()->where('name', 'Burger doneness')->firstOrFail();
        $this->assertSame(['Medium', 'Well done', 'Rare'], $group->choices->pluck('name')->all());
        // Picking one: only one ready-picked.
        $this->assertSame(['Well done'], $group->choices->where('is_default', true)->pluck('name')->values()->all());
        $this->assertSame('Burger doneness', $group->title);
        $this->assertSame('Required · pick 1', $group->rule());

        $page->call('moveUp', 2)->call('removeChoice', 0)->call('save')->assertHasNoErrors();
        $this->assertSame(['Rare', 'Well done'], $group->fresh()->choices->pluck('name')->all());
        $this->assertSame(2, OptionChoice::query()->where('option_group_id', $group->id)->count());

        $page->set('choices.1.name', 'rare')->call('save')->assertHasErrors('choices.1.name');
    }

    public function test_option_groups_on_dishes_cannot_be_deleted(): void
    {
        $dish = Dish::factory()->create();
        $used = OptionGroup::factory()->create();
        $dish->syncOptionGroups([$used->id]);
        $spare = OptionGroup::factory()->create();

        $page = Livewire::actingAs($this->staffMember(StaffRole::Manager))->test(MenuOptions::class);
        $page->call('select', $used->id)->call('deleteGroup');
        $page->call('select', $spare->id)->call('deleteGroup');

        $this->assertModelExists($used);
        $this->assertModelMissing($spare);
    }

    public function test_categories_are_renamed_reordered_hidden_and_served_in_place(): void
    {
        $a = Category::factory()->create(['name' => 'Starters', 'position' => 1]);
        $b = Category::factory()->create(['name' => 'Mains', 'position' => 2]);

        Livewire::actingAs($this->staffMember(StaffRole::Manager))->test(MenuCategories::class)
            ->set("names.{$a->id}", 'Small plates')
            ->call('move', $b->id, -1)
            ->call('toggle', (string) $a->id)
            ->set("served.{$b->id}", 'weekday_lunch')
            ->set('newName', 'mains')->call('add')->assertHasErrors('newName')
            ->set('newName', 'Breakfast')->call('add')->assertHasNoErrors();

        $this->assertSame('Small plates', $a->fresh()->name);
        $this->assertFalse($a->fresh()->is_visible);
        $this->assertSame(['Mains', 'Small plates', 'Breakfast'], Category::query()->ordered()->pluck('name')->all());
        $this->assertSame([1, 2, 3, 4, 5], $b->fresh()->available_days);
    }

    public function test_a_category_with_dishes_cannot_be_deleted(): void
    {
        $full = Dish::factory()->create()->category;
        $empty = Category::factory()->create();
        $gone = Dish::factory()->create(['category_id' => $empty->id]);
        $gone->delete();

        $page = Livewire::actingAs($this->staffMember(StaffRole::Manager))->test(MenuCategories::class);
        $page->call('delete', $full->id);
        $page->call('askDelete', $empty->id)->assertSee('Keep')->call('delete', $empty->id);

        $this->assertModelExists($full);
        $this->assertModelMissing($empty);
    }

    public function test_the_menu_and_deals_tabs_link_to_each_other(): void
    {
        $this->actingAs($this->staffMember(StaffRole::Manager));

        $this->get('/admin/menu/options')->assertSee(MenuCategories::getUrl())->assertSee(MenuProducts::getUrl());
        $this->get('/admin/deals')->assertSee('/admin/promo-codes')->assertSee('Deals &amp; promotions', false);
        $this->assertContains(MenuOptions::getRouteName(), (array) MenuProducts::getNavigationItemActiveRoutePattern());
        $this->assertContains('filament.admin.pages.promo-codes', (array) Deals::getNavigationItemActiveRoutePattern());
    }
}
