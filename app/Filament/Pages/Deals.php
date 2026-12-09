<?php

namespace App\Filament\Pages;

use App\Deals\DealBuilder;
use App\Enums\Ability;
use App\Enums\DishStatus;
use App\Models\Category;
use App\Models\DealItem;
use App\Models\Dish;
use App\Models\OptionGroup;
use App\Support\Money;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Combo deals: what's in them, what they cost, when they run and where they show. */
class Deals extends Page
{
    use WithFileUploads;

    public const PERCENTS = [10, 15, 20, 25];

    private const MAX_ITEMS = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Deals & promos';

    protected static ?string $title = 'Deals & combos';

    protected string $view = 'filament.pages.deals';

    /** The deal being edited; 0 for a new one, null when the editor is closed. */
    public ?int $editing = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, array{id: int|null, pick: string, quantity: int}> pick is "dish:12" or "category:3" */
    public array $items = [];

    /** @var array<int, string> */
    public array $extraGroups = [];

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::PromotionsManage->value) ?? false;
    }

    /** The Deals & promos item stays lit on the Promo codes tab. */
    public static function getNavigationItemActiveRoutePattern(): string|array
    {
        return [static::getRouteName(), PromoCodes::getRouteName()];
    }

    /** canAccess only runs when the page opens; this covers every click after that. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getHeader(): ?View
    {
        return view('filament.pages.menu-header', ['section' => 'deals', 'tab' => 'deals', 'action' => ['label' => '+ Create deal', 'click' => 'create']]);
    }

    /** Editing a field clears its error. */
    public function updated(string $property): void
    {
        $this->resetValidation($property);
    }

    public function create(): void
    {
        $this->open(0, [
            'name' => '', 'description' => '', 'pricing' => 'fixed', 'price' => '', 'percent' => 10,
            'schedule' => 'always', 'show_on_home' => false, 'show_on_menu' => true, 'image' => null,
        ]);
        $this->addItem();
    }

    public function edit(int $id): void
    {
        $deal = $this->deal($id);

        $this->open($deal->id, [
            'name' => $deal->name,
            'description' => (string) $deal->description,
            'pricing' => $deal->deal_pricing ?? 'fixed',
            'price' => (string) (float) $deal->price,
            'percent' => $deal->deal_percent ?: 10,
            'schedule' => $this->schedule($deal),
            'show_on_home' => $deal->show_on_home,
            'show_on_menu' => $deal->show_on_menu,
            'image' => $deal->image_url,
        ]);
        $this->items = $deal->dealItems->map(fn (DealItem $i) => [
            'id' => $i->id,
            'pick' => $i->dish_id ? "dish:{$i->dish_id}" : "category:{$i->category_id}",
            'quantity' => $i->quantity,
        ])->all();
        $this->extraGroups = $deal->optionGroups->whereNull('deal_item_id')->pluck('id')->map(fn (int $id) => (string) $id)->values()->all();
    }

    public function close(): void
    {
        $this->reset('editing', 'form', 'items', 'extraGroups', 'photo');
        $this->resetValidation();
    }

    /** Pause a deal, or put it back. */
    public function toggle(string $id): void
    {
        $deal = $this->deal((int) $id);
        $paused = $deal->status === DishStatus::Hidden;
        $deal->update(['status' => $paused ? DishStatus::Available : DishStatus::Hidden]);
        Notification::make()->title($deal->name.($paused ? ' is live' : ' is paused'))->success()->send();
    }

    public function addItem(): void
    {
        $first = app(DealBuilder::class)->parts()->orderBy('name')->value('id');

        if ($first && count($this->items) < self::MAX_ITEMS) {
            $this->items[] = ['id' => null, 'pick' => "dish:{$first}", 'quantity' => 1];
        }
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        $this->resetValidation();
    }

    public function changeQuantity(int $index, int $by): void
    {
        if (isset($this->items[$index])) {
            $this->items[$index]['quantity'] = max(1, min(10, (int) $this->items[$index]['quantity'] + ($by > 0 ? 1 : -1)));
        }
    }

    public function choose(string $key, string $value): void
    {
        $allowed = ['pricing' => ['fixed', 'percent'], 'percent' => self::PERCENTS, 'schedule' => array_keys(DealBuilder::SCHEDULES)];

        if (in_array($value, array_map('strval', $allowed[$key] ?? []), true)) {
            $this->form[$key] = $key === 'percent' ? (int) $value : $value;
            $this->resetValidation('form.price');
        }
    }

    public function save(DealBuilder $builder): void
    {
        $deal = $this->editing ? $this->deal($this->editing) : null;
        $picks = [
            ...$builder->parts()->pluck('id')->map(fn (int $id) => "dish:{$id}"),
            ...$this->categories($builder)->map(fn (Category $c) => "category:{$c->id}"),
        ];

        $this->validate([
            'form.name' => ['required', 'string', 'min:3', 'max:80'],
            'form.description' => ['nullable', 'string', 'max:400'],
            'form.pricing' => ['required', 'in:fixed,percent'],
            'form.price' => ['exclude_unless:form.pricing,fixed', 'required', 'numeric', 'decimal:0,2', 'between:0.01,10000'],
            'form.percent' => ['required', 'integer', 'in:'.implode(',', self::PERCENTS)],
            'form.schedule' => ['required', Rule::in(['custom', ...array_keys(DealBuilder::SCHEDULES)])],
            'form.show_on_home' => ['required', 'boolean'],
            'form.show_on_menu' => ['required', 'boolean'],
            'items' => ['array', 'max:'.self::MAX_ITEMS],
            'items.*.pick' => ['required', Rule::in($picks)],
            'items.*.quantity' => ['required', 'integer', 'between:1,10'],
            'extraGroups' => ['array'],
            'extraGroups.*' => [Rule::exists('option_groups', 'id')->whereNull('deal_item_id')],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'form.name.*' => 'Give the deal a name.',
            'form.description.*' => 'Keep it under 400 characters.',
            'form.price.*' => 'Enter a deal price.',
            'items.*.pick.*' => 'This isn’t on the menu any more. Pick something else.',
            'photo.*' => 'Use a JPG, PNG or WebP photo up to 4 MB.',
        ]);

        $items = $this->rows();

        if (collect($items)->sum('quantity') < 2) {
            $this->addError('items', 'Add at least 2 items.');

            return;
        }

        $worth = $builder->worth($items);

        if ($this->form['pricing'] === 'fixed' && (float) $this->form['price'] >= $worth) {
            $this->addError('form.price', 'The deal price should be lower than '.Money::format($worth).'.');

            return;
        }

        $saved = $builder->save($deal, [
            'name' => trim($this->form['name']),
            'description' => trim((string) $this->form['description']) ?: null,
            'pricing' => $this->form['pricing'],
            'price' => (float) $this->form['price'],
            'percent' => (int) $this->form['percent'],
            'schedule' => $this->form['schedule'],
            'show_on_home' => (bool) $this->form['show_on_home'],
            'show_on_menu' => (bool) $this->form['show_on_menu'],
            'image_path' => $this->photo ? $this->photo->store('menu', 'public') : $deal?->image_path,
        ], $items, array_map('intval', $this->extraGroups));

        $where = array_keys(array_filter(['homepage' => $saved->show_on_home, 'menu' => $saved->show_on_menu]));
        $this->close();
        Notification::make()
            ->title("{$saved->name} saved.".($where && $saved->status !== DishStatus::Hidden ? ' Showing on the '.implode(' and ', $where).'.' : ''))
            ->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $builder = app(DealBuilder::class);

        return [
            'deals' => $builder->deals()->with(['dealItems.dish.category', 'dealItems.category'])->orderBy('position')->orderBy('id')->get()->map(fn (Dish $d) => $this->card($d)),
            'editor' => $this->editing === null ? null : $this->editor($builder),
        ];
    }

    /** @return array<string, mixed> */
    private function card(Dish $deal): array
    {
        $saving = $deal->dealSaving();

        return [
            'id' => $deal->id,
            'name' => $deal->name,
            'image' => $deal->image_url,
            'on' => $deal->status !== DishStatus::Hidden,
            'status' => match (true) {
                $deal->status === DishStatus::Hidden => 'Paused',
                $deal->status === DishStatus::SoldOut => 'Sold out',
                $deal->missingDealItem() !== null => $deal->missingDealItem().' unavailable',
                default => 'Live',
            },
            'items' => $deal->dealItems->isEmpty() ? $deal->description : $deal->dealItems->map(fn (DealItem $i) => $i->label())->join(' · '),
            'price' => Money::format((float) $deal->price),
            'regular' => $saving ? Money::format((float) $deal->compare_at_price) : null,
            'saving' => $saving ? 'Save '.Money::format($saving).' ('.round($saving / (float) $deal->compare_at_price * 100).'%)' : 'No saving yet',
            'schedule' => DealBuilder::SCHEDULES[$this->schedule($deal)]['label'] ?? ($deal->availability_label ?: 'Own hours'),
            'where' => implode(' + ', array_keys(array_filter(['Homepage' => $deal->show_on_home, 'Menu' => $deal->show_on_menu]))) ?: 'Not shown',
        ];
    }

    /** @return array<string, mixed> */
    private function editor(DealBuilder $builder): array
    {
        $items = $this->rows();
        $worth = $builder->worth($items);
        $dearest = $builder->worth($items, dearest: true);
        $price = $builder->price($this->form['pricing'], (float) $this->form['price'], (int) $this->form['percent'], $worth);
        $saves = $price > 0 && $worth > $price;
        $money = fn (float $amount) => Money::format($amount);
        $extra = OptionGroup::query()
            ->whereNull('deal_item_id')
            ->when($this->editing, fn ($query) => $query->whereHas('dishes', fn ($dishes) => $dishes->whereKey($this->editing)), fn ($query) => $query->whereRaw('false'))
            ->orderBy('name')
            ->get();

        return [
            'title' => $this->editing ? 'Edit deal' : 'Create a deal',
            'dishes' => $builder->parts()->orderBy('name')->get()->mapWithKeys(fn (Dish $d) => ["dish:{$d->id}" => "{$d->name} ({$money((float) $d->price)})"]),
            'categories' => $this->categories($builder)->mapWithKeys(fn (Category $c) => ["category:{$c->id}" => 'Customer’s choice: '.lcfirst($c->name)]),
            'regular' => $money($worth),
            'price' => $money($price),
            'saving' => $saves
                ? 'Customers save '.$money($worth - $price).' ('.round(($worth - $price) / $worth * 100).'%)'
                : "Set a price below {$money($worth)} to show a saving",
            'dearest' => $dearest > $worth ? "If they pick the dearest choices, it’s worth {$money($dearest)}. Choices cost customers nothing extra." : null,
            'extra' => $extra->mapWithKeys(fn (OptionGroup $g) => [$g->id => $g->title.' ('.lcfirst($g->rule()).')']),
            'isOld' => $this->editing && $this->deal($this->editing)->dealItems->isEmpty(),
        ];
    }

    /** @return array<int, array{id: int|null, dish_id: int|null, category_id: int|null, quantity: int}> */
    private function rows(): array
    {
        return array_map(function (array $item) {
            [$type, $id] = array_pad(explode(':', (string) $item['pick']), 2, 0);

            return [
                'id' => $item['id'],
                'dish_id' => $type === 'dish' ? (int) $id : null,
                'category_id' => $type === 'category' ? (int) $id : null,
                'quantity' => max(1, (int) $item['quantity']),
            ];
        }, array_values($this->items));
    }

    private function categories(DealBuilder $builder)
    {
        return Category::query()->visible()->ordered()->whereIn('id', $builder->parts()->select('category_id'))->get();
    }

    private function deal(int $id): Dish
    {
        return app(DealBuilder::class)->deals()->with(['dealItems', 'optionGroups'])->findOrFail($id);
    }

    /** Which button matches the deal's hours, or "custom" when they were set in Menu. */
    private function schedule(Dish $deal): string
    {
        $time = fn (?string $value) => $value ? substr($value, 0, 5) : null;

        foreach (DealBuilder::SCHEDULES as $key => $s) {
            if ($time($deal->available_from) === $s['from'] && $time($deal->available_until) === $s['until']
                && array_map('intval', $deal->available_days ?? []) === ($s['days'] ?? [])) {
                return $key;
            }
        }

        return 'custom';
    }

    /** @param  array<string, mixed>  $form */
    private function open(int $id, array $form): void
    {
        $this->close();
        $this->editing = $id;
        $this->form = $form;
    }
}
