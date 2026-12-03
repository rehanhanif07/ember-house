<?php

namespace Tests\Feature;

use App\Customers\EraseCustomer;
use App\Enums\Allergen;
use App\Filament\Resources\Messages\Pages\ManageMessages;
use App\Models\ContactMessage;
use App\Models\Dish;
use App\Models\User;
use App\Operations\Operations;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class SitePagesTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = ['topic' => 'feedback', 'name' => 'Ayesha Khan', 'email' => 'a@example.com', 'phone' => '', 'order_number' => 'EH-10001', 'message' => 'The ribs were great, thank you!'];

    public function test_contact_messages_are_saved_and_checked(): void
    {
        $this->get('/contact')->assertOk()->assertInertia(fn ($page) => $page->component('contact')->has('week', 7)->has('status.label'));

        $this->post('/contact', [...self::MESSAGE, 'email' => 'nope', 'message' => 'short'])->assertSessionHasErrors(['email', 'message']);
        $this->post('/contact', [...self::MESSAGE, 'website' => 'spam.example'])->assertSessionHasNoErrors();
        $this->assertSame(0, ContactMessage::query()->count());

        $this->post('/contact', self::MESSAGE)->assertSessionHasNoErrors();
        $this->assertSame('EH-10001', ContactMessage::query()->sole()->order_number);
    }

    public function test_a_mail_failure_does_not_lose_the_message(): void
    {
        Mail::shouldReceive('raw')->andThrow(new \RuntimeException('Mail is down'));

        $this->post('/contact', self::MESSAGE)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, ContactMessage::query()->count());
    }

    public function test_contact_is_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/contact', self::MESSAGE)->assertRedirect();
        }

        $this->post('/contact', self::MESSAGE)->assertTooManyRequests();
    }

    public function test_messages_in_the_admin_need_the_customers_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $message = ContactMessage::query()->create(self::MESSAGE);
        $manager = User::factory()->create()->assignRole('manager');

        $this->actingAs($manager)->get('/admin/messages')->assertOk()->assertSee('Ayesha Khan');
        $this->get('/admin')->assertSee('1 message to answer');
        Livewire::test(ManageMessages::class)->callTableAction('done', $message);
        $this->assertNotNull($message->fresh()->handled_at);

        $this->actingAs(User::factory()->create()->assignRole('staff'))->get('/admin/messages')->assertForbidden();
    }

    public function test_deleting_an_account_deletes_its_messages(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/contact', self::MESSAGE);
        ContactMessage::query()->create([...self::MESSAGE, 'email' => $user->email]);

        app(EraseCustomer::class)->handle($user);
        // Only the one sent while signed in: anyone can type an email address.
        $this->assertSame(1, ContactMessage::query()->count());
    }

    public function test_open_and_closed_follow_the_settings(): void
    {
        config(['ember.timezone' => 'UTC']);
        $status = fn (string $at) => app(Operations::class)->status(CarbonImmutable::parse($at, 'UTC'));

        // Monday 7 Dec 2026 is 12 pm – 11 pm; Friday closes at 1 am on Saturday.
        $this->assertSame(['open' => true, 'label' => 'Open now · closes 11 pm'], $status('2026-12-07 13:00'));
        $this->assertSame(['open' => false, 'label' => 'Closed · opens at 12 pm'], $status('2026-12-07 09:00'));
        $this->assertSame(['open' => false, 'label' => 'Closed · opens tomorrow at 12 pm'], $status('2026-12-07 23:30'));
        $this->assertSame(['open' => true, 'label' => 'Open now · closes 1 am'], $status('2026-12-12 00:30'));
    }

    public function test_policies_show_the_current_rules(): void
    {
        $this->get('/policies')->assertRedirect('/policies/privacy');

        foreach (['privacy', 'terms', 'refunds'] as $policy) {
            $this->get("/policies/{$policy}")->assertOk()->assertInertia(fn ($page) => $page->component('policies')->where('isDraft', true));
        }

        $operations = app(Operations::class);
        $operations->save([...$operations->all(), 'large_hours' => 48]);
        $this->get('/policies/terms')->assertSee('48 hours');
        $this->get('/policies/nope')->assertNotFound();
    }

    public function test_the_allergen_guide_comes_from_the_menu(): void
    {
        Dish::factory()->create(['name' => 'Ribs', 'allergens' => [Allergen::Milk], 'allergen_note' => 'May contain nuts.']);
        Dish::factory()->create(['name' => 'Mystery', 'allergens' => null]);

        $this->get('/policies/allergens')->assertInertia(function ($page) {
            $dishes = collect($page->toArray()['props']['dishes'])->keyBy('name');
            $this->assertSame(['milk'], $dishes['Ribs']['allergens']);
            $this->assertSame('May contain nuts.', $dishes['Ribs']['note']);
            $this->assertNull($dishes['Mystery']['allergens']);
        });
    }

    public function test_unknown_pages_get_the_designed_404(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertInertia(fn ($page) => $page->component('not-found')->where('path', '/no-such-page'));
        $this->actingAs(User::factory()->create())->get('/orders/EH-999')->assertNotFound()->assertInertia(fn ($page) => $page->component('not-found'));
        $this->getJson('/no-such-page')->assertNotFound()->assertJsonStructure(['message']);
        $this->assertStringNotContainsString('not-found', $this->get('/images/none.jpg')->assertNotFound()->getContent());
        $this->assertStringNotContainsString('not-found', $this->get('/admin/nothing')->getContent());

        $this->post('/broken-link', ['path' => '/no-such-page'])->assertRedirect();
        $this->post('/broken-link', ['path' => '/no-such-page'])->assertRedirect();
        $this->assertSame('/no-such-page', ContactMessage::query()->sole()->message);
    }
}
