<?php

namespace App\Filament\Pages;

use App\Deals\DealBuilder;
use App\Enums\Ability;
use App\Enums\DishStatus;
use App\Models\Dish;
use App\Site\HomeHero;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** The top of the website's home page: wording, picture and the three numbers. Nothing changes until Save. */
class HomePage extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Home page';

    protected static ?string $title = 'Home page';

    protected static ?string $slug = 'home-page';

    protected ?string $subheading = 'The header customers see first on the website';

    protected string $view = 'filament.pages.home-page';

    /** @var array<string, mixed> */
    public array $hero = [];

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::WebsiteEdit->value) ?? false;
    }

    /** canAccess only runs when the page opens; this covers every click after that. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(HomeHero $home): void
    {
        $this->hero = $home->all();
    }

    public function updated(string $property): void
    {
        $this->resetValidation($property);

        // A new picture means using it.
        if ($property === 'photo') {
            $this->hero['image_mode'] = 'custom';
        }
    }

    public function setImageMode(string $mode): void
    {
        $this->hero['image_mode'] = $mode === 'custom' ? 'custom' : 'special';
    }

    public function toggleFrom(): void
    {
        $this->hero['show_from'] = ! $this->hero['show_from'];
    }

    /** Back to the wording the website started with. The picture is kept. */
    public function useDefaults(): void
    {
        $this->hero = [...config('ember.home_hero'), 'image_mode' => $this->hero['image_mode'], 'image_path' => $this->hero['image_path'], 'image_alt' => $this->hero['image_alt']];
        $this->resetValidation();
    }

    public function save(HomeHero $home): void
    {
        $custom = $this->hero['image_mode'] === 'custom';

        $data = $this->validate([
            'hero.badge' => ['nullable', 'string', 'max:60'],
            'hero.headline' => ['required', 'string', 'max:90'],
            'hero.highlight' => ['nullable', 'string', 'max:40'],
            'hero.intro' => ['nullable', 'string', 'max:240'],
            'hero.image_alt' => [$custom ? 'required' : 'nullable', 'string', 'max:120'],
            'hero.show_from' => ['boolean'],
            'hero.card_dish' => ['required', Rule::in(['auto', 'none', ...array_map('strval', array_keys($this->dishes()))])],
            'hero.card_label' => ['nullable', 'string', 'max:40'],
            'hero.banner_title' => ['required', 'string', 'max:80'],
            'hero.banner_text' => ['nullable', 'string', 'max:200'],
            'hero.stats' => ['array', 'size:3'],
            'hero.stats.*.value' => ['nullable', 'string', 'max:12', 'required_with:hero.stats.*.label'],
            'hero.stats.*.label' => ['nullable', 'string', 'max:30', 'required_with:hero.stats.*.value'],
            'photo' => [$custom && ! $this->hero['image_path'] ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
        ], [
            'hero.headline.required' => 'Write a headline.',
            'hero.banner_title.required' => 'Write a heading for the strip.',
            'hero.card_dish.in' => 'Choose a dish that’s on the menu and has a photo.',
            'hero.image_alt.required' => 'Describe the picture for people who can’t see it, e.g. “Ribs on the grill”.',
            'hero.stats.*.value.required_with' => 'Add the number too, or clear both.',
            'hero.stats.*.label.required_with' => 'Add what it means too, or clear both.',
            'photo.required' => 'Choose a picture, or use the chef’s special.',
            'photo.*' => 'Use a JPG, PNG or WebP picture up to 6 MB.',
        ])['hero'];

        $highlight = trim((string) ($data['highlight'] ?? ''));

        if ($highlight !== '' && mb_stripos($data['headline'], $highlight) === false) {
            $this->addError('hero.highlight', 'Use words that are in the headline, exactly as written there.');

            return;
        }

        $path = $this->photo ? $this->photo->store('home', 'public') : $this->hero['image_path'];

        $home->save([
            'badge' => trim((string) $data['badge']),
            'headline' => trim($data['headline']),
            'highlight' => $highlight,
            'intro' => trim((string) $data['intro']),
            'image_mode' => $custom ? 'custom' : 'special',
            'image_path' => $path,
            'image_alt' => trim((string) $data['image_alt']),
            'show_from' => (bool) $data['show_from'],
            'card_dish' => (string) $data['card_dish'],
            'card_label' => trim((string) $data['card_label']),
            'banner_title' => trim($data['banner_title']),
            'banner_text' => trim((string) $data['banner_text']),
            'stats' => array_map(fn (array $s) => ['value' => trim((string) $s['value']), 'label' => trim((string) $s['label'])], $data['stats']),
        ]);

        $this->photo = null;
        $this->hero = $home->all();
        Notification::make()->title('Home page saved. The website shows it now.')->success()->send();
    }

    /** @return array<int, string> dishes with a photo that are on the menu, id => name */
    private function dishes(): array
    {
        return Dish::query()->where('status', DishStatus::Available->value)->whereNotNull('image_path')
            ->whereNotIn('id', app(DealBuilder::class)->deals()->select('id'))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $h = $this->hero;
        $at = trim((string) $h['highlight']) !== '' ? mb_stripos((string) $h['headline'], trim((string) $h['highlight'])) : false;
        $len = mb_strlen(trim((string) $h['highlight']));

        return [
            'headline' => $at === false ? [(string) $h['headline'], '', ''] : [mb_substr($h['headline'], 0, $at), mb_substr($h['headline'], $at, $len), mb_substr($h['headline'], $at + $len)],
            'image' => match (true) {
                $this->photo && $this->photo->isPreviewable() => $this->photo->temporaryUrl(),
                $h['image_mode'] === 'custom' && $h['image_path'] => Storage::disk('public')->url($h['image_path']),
                default => null,
            },
            'dirty' => $this->photo !== null || $this->hero != app(HomeHero::class)->all(),
            'dishes' => $this->dishes(),
        ];
    }
}
