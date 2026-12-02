<?php

namespace Tests\Feature;

use App\Enums\DishStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Filament\Resources\Dishes\Pages\CreateDish;
use App\Filament\Resources\Dishes\Pages\EditDish;
use App\Filament\Resources\OptionGroups\Pages\CreateOptionGroup;
use App\Models\Category;
use App\Models\Dish;
use App\Models\OptionGroup;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $dish = Dish::query()->first();
        $group = OptionGroup::query()->first();

        foreach ([StaffRole::Owner, StaffRole::Manager] as $role) {
            $this->actingAs($this->staffMember($role));

            foreach (['/admin/dishes', '/admin/dishes/create', "/admin/dishes/{$dish->id}/edit",
                '/admin/categories', '/admin/option-groups', '/admin/option-groups/create',
                "/admin/option-groups/{$group->id}/edit"] as $url) {
                $this->get($url)->assertOk();
            }
        }
    }

    public function test_floor_and_kitchen_staff_cannot_edit_the_menu(): void
    {
        $dish = Dish::factory()->create();

        foreach ([StaffRole::Staff, StaffRole::Kitchen] as $role) {
            $this->actingAs($this->staffMember($role));

            $this->get('/admin/dishes')->assertForbidden();
            $this->get("/admin/dishes/{$dish->id}/edit")->assertForbidden();
            $this->get('/admin/categories')->assertForbidden();
            $this->get('/admin/option-groups')->assertForbidden();
        }
    }

    public function test_a_manager_can_create_a_dish_with_option_groups_in_order(): void
    {
        $this->actingAs($this->staffMember(StaffRole::Manager));
        $category = Category::factory()->create();
        $size = OptionGroup::factory()->create(['name' => 'Size']);
        $extras = OptionGroup::factory()->multiple()->create(['name' => 'Extras']);

        Livewire::test(CreateDish::class)
            ->fillForm([
                'name' => 'Smoky Margherita',
                'category_id' => $category->id,
                'price' => 14.5,
                'status' => DishStatus::Available->value,
                'optionGroups' => [$extras->id, $size->id],
                'allergens' => ['gluten', 'milk'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $dish = Dish::query()->where('name', 'Smoky Margherita')->firstOrFail();
        $this->assertSame('14.50', $dish->price);
        $this->assertSame(['Extras', 'Size'], $dish->optionGroups->pluck('name')->all());
        $this->assertCount(2, $dish->allergens);
    }

    public function test_a_dish_original_price_must_be_higher_than_its_price(): void
    {
        $this->actingAs($this->staffMember(StaffRole::Manager));

        Livewire::test(CreateDish::class)
            ->fillForm([
                'name' => 'Family Feast',
                'category_id' => Category::factory()->create()->id,
                'price' => 30,
                'compare_at_price' => 25,
                'status' => DishStatus::Available->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['compare_at_price']);
    }

    public function test_a_manager_can_mark_a_dish_sold_out(): void
    {
        $this->actingAs($this->staffMember(StaffRole::Manager));
        $dish = Dish::factory()->create();

        Livewire::test(EditDish::class, ['record' => $dish->getRouteKey()])
            ->fillForm(['status' => DishStatus::SoldOut->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(DishStatus::SoldOut, $dish->fresh()->status);
    }

    public function test_a_manager_can_create_an_option_group_with_its_choices(): void
    {
        $this->actingAs($this->staffMember(StaffRole::Manager));

        Livewire::test(CreateOptionGroup::class)
            ->fillForm([
                'name' => 'Burger doneness',
                'title' => 'How would you like it?',
                'selection' => 'single',
                'is_required' => true,
                'choices' => [
                    ['name' => 'Medium', 'price' => 0, 'is_default' => true, 'is_available' => true],
                    ['name' => 'Well done', 'price' => 0, 'is_default' => false, 'is_available' => true],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $group = OptionGroup::query()->where('name', 'Burger doneness')->firstOrFail();
        $this->assertSame(['Medium', 'Well done'], $group->choices->pluck('name')->all());
        $this->assertSame('Required · pick 1', $group->rule());
    }

    public function test_a_category_with_dishes_cannot_be_deleted(): void
    {
        $this->actingAs($this->staffMember(StaffRole::Manager));
        $full = Dish::factory()->create()->category;
        $empty = Category::factory()->create();

        Livewire::test(ManageCategories::class)
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($full))
            ->callAction(TestAction::make(DeleteAction::class)->table($empty));

        $this->assertModelExists($full);
        $this->assertModelMissing($empty);
    }
}
