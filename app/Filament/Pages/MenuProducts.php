<?php

namespace App\Filament\Pages;

use App\Deals\DealBuilder;
use App\Enums\Ability;
use App\Enums\Allergen;
use App\Enums\DishStatus;
use App\Enums\DishTag;
use App\Enums\SelectionType;
use App\Models\Category;
use App\Models\Dish;
use App\Models\OptionChoice;
use App\Models\OptionGroup;
use App\Support\Money;
use App\Support\Served;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Menu → Products: every dish, with a drawer to add or edit one. Deals live in Deals & promos. */
class MenuProducts extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Menu';

    protected static ?string $title = 'Menu';

    protected static ?string $slug = 'menu';

    protected string $view = 'filament.pages.menu-products';

    public string $search = '';

    /** A category id, or "all". */
    public string $category = 'all';

    /** The dish being edited; 0 for a new one, null when the drawer is closed. */
    public ?int $editing = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, int> option groups on the dish, in order */
    public array $groups = [];

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::MenuEdit->value) ?? false;
    }

    /** The Menu item stays lit on its Categories and Options tabs. */
    public static function getNavigationItemActiveRoutePattern(): string|array
    {
        return [static::getRouteName(), MenuCategories::getRouteName(), MenuOptions::getRouteName()];
    }

    /** canAccess only runs when the page opens; this covers every click after that. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getHeader(): ?View
    {
        return view('filament.pages.menu-header', ['tab' => 'products', 'action' => ['label' => '+ Add dish', 'click' => 'create']]);
    }

    public function mount(): void
    {
        // "Edit" links from elsewhere open the dish straight away.
        if ($id = (int) request()->query('dish')) {
            $this->edit($id);
        }
    }

    public function updated(string $property): void
    {
        $this->resetValidation($property);
    }

    public function create(): void
    {
        $this->open(0, [
            'name' => '', 'description' => '', 'price' => '', 'category_id' => (string) ($this->category !== 'all' ? $this->category : (self::categories()->keys()->first() ?? '')),
            'served' => 'all', 'status' => DishStatus::Available->value, 'image' => null, 'allergens' => [], 'tags' => [],
            'is_special' => false, 'prep_minutes' => '', 'allergen_note' => '',
        ], []);
    }

    public function edit(int $id): void
    {
        $dish = $this->dish($id);

        $this->open($dish->id, [
            'name' => $dish->name,
            'description' => (string) $dish->description,
            'price' => number_format((float) $dish->price, 2, '.', ''),
            'category_id' => (string) $dish->category_id,
            'served' => Served::key($dish->available_from, $dish->available_until, $dish->available_days),
            'status' => $dish->status->value,
            'image' => $dish->image_url,
            'allergens' => $dish->allergens?->map(fn (Allergen $a) => $a->value)->values()->all() ?? [],
            'tags' => $dish->tags?->map(fn (DishTag $t) => $t->value)->reject(fn (string $t) => $t === DishTag::Deal->value)->values()->all() ?? [],
            'is_special' => (bool) $dish->is_special,
            'prep_minutes' => (string) ($dish->prep_minutes ?? ''),
            'allergen_note' => (string) $dish->allergen_note,
        ], $dish->optionGroups()->whereNull('option_groups.deal_item_id')->pluck('option_groups.id')->all());
    }

    public function close(): void
    {
        $this->reset('editing', 'form', 'groups', 'photo');
        $this->resetValidation();
    }

    public function setStatus(string $status): void
    {
        if (DishStatus::tryFrom($status)) {
            $this->form['status'] = $status;
        }
    }

    /** On or off the dish; a new one goes last. */
    public function toggleGroup(int $id): void
    {
        $this->groups = in_array($id, $this->groups, true)
            ? array_values(array_diff($this->groups, [$id]))
            : [...$this->groups, $id];
    }

    /** "allergens" or "tags". */
    public function toggleIn(string $list, string $value): void
    {
        if (! in_array($list, ['allergens', 'tags'], true)) {
            return;
        }

        $this->form[$list] = in_array($value, $this->form[$list], true)
            ? array_values(array_diff($this->form[$list], [$value]))
            : [...$this->form[$list], $value];
    }

    public function save(): void
    {
        $dealCategory = Category::query()->where('slug', 'deals-combos')->value('id');

        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:80'],
            'form.description' => ['nullable', 'string', 'max:400'],
            'form.price' => ['required', 'numeric', 'decimal:0,2', 'between:0,10000'],
            'form.category_id' => ['required', Rule::exists('categories', 'id')->whereNot('id', $dealCategory ?? 0)],
            'form.served' => ['required', Rule::in([...array_keys(Served::PRESETS), 'custom'])],
            'form.status' => ['required', Rule::enum(DishStatus::class)],
            'form.allergens' => ['array'],
            'form.allergens.*' => [Rule::enum(Allergen::class)],
            'form.tags' => ['array'],
            'form.tags.*' => [Rule::enum(DishTag::class)->except([DishTag::Deal])],
            'form.is_special' => ['boolean'],
            'form.prep_minutes' => ['nullable', 'integer', 'between:1,240'],
            'form.allergen_note' => ['nullable', 'string', 'max:255'],
            'groups' => ['array', 'max:20'],
            'groups.*' => ['integer', Rule::exists('option_groups', 'id')->whereNull('deal_item_id')],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'form.name.required' => 'Name the dish.',
            'form.price.*' => 'Use a price from 0 to 10,000.',
            'form.category_id.*' => 'Choose a category.',
            'form.prep_minutes.*' => 'Use 1 to 240 minutes, or leave it empty.',
            'photo.*' => 'Use a JPG, PNG or WebP photo up to 4 MB.',
        ]);
        $f = $data['form'];
        $dish = $this->editing ? $this->dish($this->editing) : new Dish(['position' => (int) Dish::query()->where('category_id', $f['category_id'])->max('position') + 1]);

        $dish->fill([
            'name' => trim($f['name']),
            'description' => trim((string) $f['description']) ?: null,
            'price' => $f['price'],
            'category_id' => (int) $f['category_id'],
            'status' => $f['status'],
            'allergens' => $f['allergens'],
            // A deal tag stays only on deals, which aren't edited here.
            'tags' => array_values($f['tags']),
            'is_special' => (bool) $f['is_special'],
            'prep_minutes' => $f['prep_minutes'] === '' || $f['prep_minutes'] === null ? null : (int) $f['prep_minutes'],
            'allergen_note' => trim((string) $f['allergen_note']) ?: null,
            'image_path' => $this->photo ? $this->photo->store('menu', 'public') : $dish->image_path,
            // Hours set some other way are kept until a choice is made here.
            ...($f['served'] === 'custom' ? [] : [...Served::fields($f['served']), 'availability_label' => Served::PRESETS[$f['served']]['menu']]),
        ])->save();

        $dish->syncOptionGroups($data['groups'] ?? []);

        Notification::make()->title($this->editing ? "{$dish->name} saved" : "{$dish->name} added to the menu")->success()->send();
        $this->close();
    }

    /** Off the menu for good. Past orders keep their copy. */
    public function delete(): void
    {
        if (! $this->editing) {
            return;
        }

        $dish = $this->dish($this->editing);
        $dish->delete();
        Notification::make()->title("{$dish->name} deleted")->success()->send();
        $this->close();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $dishes = $this->menu()
            ->with(['category', 'optionGroups' => fn ($q) => $q->whereNull('option_groups.deal_item_id')->with('choices')])
            ->when($this->category !== 'all', fn (Builder $q) => $q->where('category_id', (int) $this->category))
            ->when(trim($this->search) !== '', fn (Builder $q) => $q->where('name', 'ilike', '%'.trim($this->search).'%'))
            ->get()
            ->sortBy(fn (Dish $d) => [$d->category->position, $d->position, $d->id])
            ->values();

        return [
            'categories' => self::categories(),
            'rows' => $dishes->map(fn (Dish $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'category' => $d->category->name,
                'image' => $d->image_url,
                'price' => ($d->optionGroups->contains(fn (OptionGroup $g) => $g->choices->contains(fn (OptionChoice $c) => (float) $c->price > 0)) ? 'from ' : '').Money::format((float) $d->price),
                'served' => Served::label($d->available_from, $d->available_until, $d->available_days),
                'options' => $d->optionGroups->pluck('name')->join(', ') ?: '—',
                'status' => $d->status,
            ]),
            'editor' => $this->editing === null ? null : $this->editor(),
        ];
    }

    /** @return array<string, mixed> */
    private function editor(): array
    {
        $all = OptionGroup::query()->whereNull('deal_item_id')->with('choices')->orderBy('name')->get()->keyBy('id');
        // The dish's own groups first, in their order, then the rest.
        $groups = collect($this->groups)->map(fn (int $id) => $all->get($id))->filter()->concat($all->except($this->groups)->values());
        $on = $all->only($this->groups);

        return [
            'title' => $this->editing ? 'Edit dish' : 'Add a dish',
            'categories' => self::categories(),
            'groups' => $groups->map(fn (OptionGroup $g) => [
                'id' => $g->id,
                'name' => $g->name,
                'rule' => $g->rule(),
                'on' => in_array($g->id, $this->groups, true),
                'choices' => $g->choices->map(fn (OptionChoice $c) => $c->name.((float) $c->price > 0 && ! $g->is_free ? ' +'.Money::format((float) $c->price) : ''))->join(', '),
            ]),
            'range' => is_numeric($this->form['price']) ? self::range((float) $this->form['price'], $on) : null,
            'allergens' => Allergen::options(),
            'tags' => collect(DishTag::options())->except(DishTag::Deal->value)->all(),
        ];
    }

    /**
     * "Customers see from $14.99 up to $24.49": the cheapest a customer can order it for,
     * and the most, with every choice they can add.
     *
     * @param  Collection<int, OptionGroup>  $groups
     */
    private static function range(float $price, Collection $groups): ?string
    {
        $low = $price;
        $high = $price;

        foreach ($groups as $g) {
            $prices = $g->is_free ? collect([0.0]) : $g->choices->map(fn (OptionChoice $c) => (float) $c->price)->sortDesc()->values();

            if ($prices->isEmpty()) {
                continue;
            }

            if ($g->is_required) {
                $low += $prices->min();
            }

            $high += $g->selection === SelectionType::Single ? $prices->max() : $prices->take($g->max_choices ?: $prices->count())->sum();
        }

        return $high > $low ? 'Customers see from '.Money::format($low).' up to '.Money::format($high).' depending on the options chosen.' : null;
    }

    /** @return Builder<Dish> every dish but the deals */
    private function menu(): Builder
    {
        return Dish::query()->whereNotIn('id', app(DealBuilder::class)->deals()->select('id'));
    }

    private function dish(int $id): Dish
    {
        return $this->menu()->findOrFail($id);
    }

    /** @return Collection<int, string> id => name, in menu order, without Deals & combos */
    private static function categories(): Collection
    {
        return Category::query()->ordered()->where('slug', '!=', 'deals-combos')->pluck('name', 'id');
    }

    /** @param  array<string, mixed>  $form  @param  array<int, int>  $groups */
    private function open(int $id, array $form, array $groups): void
    {
        $this->resetValidation();
        $this->photo = null;
        $this->editing = $id;
        $this->form = $form;
        $this->groups = array_map('intval', $groups);
    }
}
