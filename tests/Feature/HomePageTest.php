<?php

namespace Tests\Feature;

use App\Enums\DishStatus;
use App\Models\Category;
use App\Models\Dish;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_the_home_page_shows_the_live_menu(): void
    {
        $this->seed(MenuSeeder::class);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('home')
                ->where('special.name', 'Signature BBQ ribs')->where('special.label', 'Chef’s special')
                ->where('fromPrice', 9.99)
                ->has('featured', 9)
                ->has('deals', 3)
                ->where('deals.0.name', 'Family feast')
                ->where('deals.0.badge', 'Save $27')
                ->where('restaurant.phone', config('ember.phone')));
    }

    public function test_hidden_and_sold_out_dishes_are_not_promoted(): void
    {
        $category = Category::factory()->create();
        Dish::factory()->for($category)->create(['name' => 'Shown', 'image_path' => 'menu/a.jpg']);
        Dish::factory()->for($category)->soldOut()->create(['name' => 'Sold out', 'image_path' => 'menu/b.jpg', 'is_special' => true]);
        Dish::factory()->for($category)->create(['name' => 'Hidden', 'image_path' => 'menu/c.jpg', 'status' => DishStatus::Hidden]);
        Dish::factory()->for(Category::factory()->hidden())->create(['name' => 'In hidden category', 'image_path' => 'menu/d.jpg']);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('featured', 1)
            ->where('featured.0.name', 'Shown')
            // A sold-out special isn't shown; the header falls back to the top guest favourite.
            ->where('special.name', 'Shown')
            ->where('special.label', 'Guest favourite'));
    }

    public function test_the_home_page_works_with_an_empty_menu(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('featured', [])
            ->where('deals', [])
            ->where('fromPrice', null));
    }
}
