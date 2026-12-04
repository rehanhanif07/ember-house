<?php

namespace Tests\Feature;

use App\Filament\Pages\HomePage;
use App\Models\Category;
use App\Models\Dish;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

class HomePageSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->manager = User::factory()->create()->assignRole('manager');
    }

    public function test_the_home_page_starts_with_the_original_wording(): void
    {
        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('hero.badge', 'Wood-fired kitchen · Springfield')
            ->where('hero.headline', ['Fire-kissed flavors, ', 'made fresh', ' every day'])
            ->where('hero.image', null)
            ->has('hero.stats', 3));
    }

    public function test_managers_change_the_wording_and_numbers(): void
    {
        Livewire::actingAs($this->manager)->test(HomePage::class)
            ->set('hero.badge', '')
            ->set('hero.headline', 'Lahore’s best charcoal grill')
            ->set('hero.highlight', 'nope')->call('save')->assertHasErrors('hero.highlight')
            ->set('hero.highlight', 'charcoal grill')
            ->set('hero.intro', 'Smoked low and slow.')
            ->set('hero.stats.1.value', '')->set('hero.stats.1.label', '')
            ->set('hero.stats.2.label', '')->call('save')->assertHasErrors('hero.stats.2.label')
            ->set('hero.stats.2.label', 'Halal')
            ->call('toggleFrom')
            ->call('save')->assertHasNoErrors()
            ->assertSee('Saved. This is what the website shows.');

        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('hero.badge', '')
            ->where('hero.headline', ['Lahore’s best ', 'charcoal grill', ''])
            ->where('hero.intro', 'Smoked low and slow.')
            ->where('hero.showFrom', false)
            ->where('hero.stats', [['value' => '12 hr', 'label' => 'Slow-smoked meats'], ['value' => '100%', 'label' => 'Halal']]));
    }

    public function test_an_uploaded_picture_replaces_the_dish_photo(): void
    {
        Dish::factory()->for(Category::factory())->create(['image_path' => 'menu/ribs.jpg', 'is_special' => true]);

        $page = Livewire::actingAs($this->manager)->test(HomePage::class)
            ->call('setImageMode', 'custom')->call('save')->assertHasErrors(['photo', 'hero.image_alt'])
            ->set('photo', UploadedFile::fake()->image('grill.jpg', 1000, 1200))
            ->set('hero.image_alt', 'Ribs on the grill')
            ->call('save')->assertHasNoErrors();

        $path = $page->get('hero.image_path');
        Storage::disk('public')->assertExists($path);
        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('hero.image', Storage::disk('public')->url($path))
            ->where('hero.imageAlt', 'Ribs on the grill')
            ->where('special.label', 'Chef’s special'));

        // Back to the dish photo; the uploaded picture stays for later.
        $page->call('setImageMode', 'special')->call('save')->assertHasNoErrors();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('hero.image', Storage::disk('public')->url('menu/ribs.jpg')));
    }

    public function test_the_small_dish_card_and_the_yellow_strip_can_be_changed(): void
    {
        $category = Category::factory()->create();
        Dish::factory()->for($category)->create(['name' => 'Ribs', 'image_path' => 'menu/ribs.jpg', 'is_special' => true]);
        $tikka = Dish::factory()->for($category)->create(['name' => 'Tikka', 'image_path' => 'menu/tikka.jpg']);
        $noPhoto = Dish::factory()->for($category)->create(['name' => 'No photo']);

        $page = Livewire::actingAs($this->manager)->test(HomePage::class)
            ->set('hero.card_dish', (string) $noPhoto->id)->call('save')->assertHasErrors('hero.card_dish')
            ->set('hero.card_dish', (string) $tikka->id)
            ->set('hero.card_label', 'Try it tonight')
            ->set('hero.banner_title', 'Dinner sorted.')
            ->set('hero.banner_text', 'Free delivery over {free}.')
            ->call('save')->assertHasNoErrors();

        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('special.name', 'Tikka')
            ->where('special.label', 'Try it tonight')
            ->where('hero.image', Storage::disk('public')->url('menu/tikka.jpg'))
            ->where('hero.bannerImage', Storage::disk('public')->url('menu/tikka.jpg'))
            ->where('hero.bannerTitle', 'Dinner sorted.')
            ->where('hero.bannerText', 'Free delivery over $35.00.'));

        $page->set('hero.card_dish', 'none')->call('save')->assertHasNoErrors();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('special', null)->where('hero.imageAlt', 'Ribs'));
    }

    public function test_only_people_allowed_to_edit_the_website_open_it(): void
    {
        $this->actingAs($this->manager)->get('/admin/home-page')->assertOk()->assertSee('Three numbers under the buttons');
        $this->actingAs(User::factory()->create()->assignRole('staff'))->get('/admin/home-page')->assertForbidden();
    }
}
