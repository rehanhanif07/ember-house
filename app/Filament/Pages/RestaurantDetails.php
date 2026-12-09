<?php

namespace App\Filament\Pages;

use App\Enums\Ability;
use App\Site\RestaurantDetails as Details;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Address, phone, email, social links and Contact page notes. Used across the website, emails, receipts and the rider page. */
class RestaurantDetails extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Restaurant details';

    protected static ?string $title = 'Restaurant details';

    protected static ?string $slug = 'restaurant';

    protected ?string $subheading = 'Address and contact details used across the website, emails and receipts';

    protected string $view = 'filament.pages.restaurant-details';

    /** @var array<string, mixed> */
    public array $form = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::WebsiteEdit->value) ?? false;
    }

    /** canAccess only runs when the page opens; this covers every click after that. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(): void
    {
        $this->form = $this->current();
    }

    public function updated(string $property): void
    {
        $this->resetValidation($property);
    }

    public function save(): void
    {
        $url = ['nullable', 'url:https', 'max:255'];

        $data = $this->validate([
            'form.address' => ['required', 'string', 'max:120'],
            'form.city_line' => ['required', 'string', 'max:120'],
            'form.phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\-.\s]{7,30}$/'],
            'form.email' => ['required', 'email', 'max:255'],
            'form.founded' => ['nullable', 'integer', 'between:1800,'.now()->year],
            'form.social.Instagram' => $url,
            'form.social.Facebook' => $url,
            'form.social.TikTok' => $url,
            'form.getting_here.car' => ['nullable', 'string', 'max:200'],
            'form.getting_here.bus' => ['nullable', 'string', 'max:200'],
            'form.getting_here.access' => ['nullable', 'string', 'max:200'],
        ], [
            'form.address.required' => 'Enter the street address.',
            'form.city_line.required' => 'Enter the town and postcode.',
            'form.phone.*' => 'Enter a phone number using digits, spaces, + or brackets.',
            'form.email.*' => 'Enter an email address, like hello@yourrestaurant.co.uk.',
            'form.founded.*' => 'Use a year, like 2014, or leave it empty.',
            'form.social.*' => 'Paste the full link, starting with https://',
        ])['form'];

        $trim = fn (mixed $v) => trim((string) $v);

        Details::save([
            'address' => $trim($data['address']),
            'city_line' => $trim($data['city_line']),
            'phone' => $trim($data['phone']),
            'email' => strtolower($trim($data['email'])),
            'founded' => filled($data['founded'] ?? null) ? (int) $data['founded'] : null,
            'social' => collect(['Instagram', 'Facebook', 'TikTok'])->mapWithKeys(fn (string $k) => [$k => $trim($data['social'][$k] ?? '') ?: null])->all(),
            'getting_here' => collect(['car', 'bus', 'access'])->mapWithKeys(fn (string $k) => [$k => $trim($data['getting_here'][$k] ?? '')])->all(),
        ]);

        $this->form = $this->current();
        Notification::make()->title('Restaurant details saved. The website and emails use them now.')->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['dirty' => $this->form != $this->current()];
    }

    /** @return array<string, mixed> the form as the site uses it now */
    private function current(): array
    {
        $now = Details::current();

        return [
            'address' => (string) $now['address'],
            'city_line' => (string) $now['city_line'],
            'phone' => (string) $now['phone'],
            'email' => (string) $now['email'],
            'founded' => (string) ($now['founded'] ?? ''),
            'social' => collect(['Instagram', 'Facebook', 'TikTok'])->mapWithKeys(fn (string $k) => [$k => (string) ($now['social'][$k] ?? '')])->all(),
            'getting_here' => collect(['car', 'bus', 'access'])->mapWithKeys(fn (string $k) => [$k => (string) ($now['getting_here'][$k] ?? '')])->all(),
        ];
    }
}
