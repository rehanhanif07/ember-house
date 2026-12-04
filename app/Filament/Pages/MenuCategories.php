<?php

namespace App\Filament\Pages;

use App\Models\Category;
use App\Models\Dish;
use App\Support\Served;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menu → Categories: their order on the website, when they're served and whether they show.
 * Every change saves straight away. Deals & combos is arranged in Deals & promos.
 */
class MenuCategories extends Page
{
    protected static ?string $title = 'Menu categories';

    protected static ?string $slug = 'menu/categories';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.menu-categories';

    /** @var array<int, string> id => name, as typed */
    public array $names = [];

    /** @var array<int, string> id => Served key */
    public array $served = [];

    /** Asking "Delete?" for this one. */
    public ?int $deleting = null;

    public string $newName = '';

    public static function canAccess(): bool
    {
        return MenuProducts::canAccess();
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getHeader(): ?View
    {
        return view('filament.pages.menu-header', ['tab' => 'categories']);
    }

    public function mount(): void
    {
        $this->load();
    }

    /** A name is saved when its field is left. */
    public function updatedNames(mixed $value, int|string $id): void
    {
        $name = trim((string) $value);
        $category = $this->find((int) $id);

        if ($name === '' || mb_strlen($name) > 60) {
            $this->addError("names.{$id}", 'Use 1 to 60 characters.');

            return;
        }

        $this->resetValidation("names.{$id}");

        if ($name !== $category->name) {
            $category->update(['name' => $name]);
            Notification::make()->title("Renamed to {$name}")->success()->send();
        }
    }

    public function updatedServed(mixed $value, int|string $id): void
    {
        if (isset(Served::PRESETS[$value])) {
            $category = $this->find((int) $id);
            $category->update(Served::fields((string) $value));
            Notification::make()->title("{$category->name}: ".Served::PRESETS[$value]['label'])->success()->send();
        }
    }

    public function toggle(string $id): void
    {
        $category = $this->find((int) $id);
        $category->update(['is_visible' => ! $category->is_visible]);
        Notification::make()->title($category->name.($category->is_visible ? ' is on the website' : ' is hidden'))->success()->send();
    }

    /** Up (-1) or down (1) one place. */
    public function move(int $id, int $by): void
    {
        $order = $this->list()->pluck('id')->values();
        $from = $order->search($id);
        $to = $from === false ? false : $from + ($by < 0 ? -1 : 1);

        if ($from === false || $to < 0 || $to >= $order->count()) {
            return;
        }

        $ids = $order->all();
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];

        // Deals & combos keeps its own place; the rest follow it.
        $start = (int) Category::query()->where('slug', 'deals-combos')->value('position') + 1;
        DB::transaction(fn () => collect($ids)->each(fn (int $cid, int $i) => Category::query()->whereKey($cid)->update(['position' => $start + $i])));
    }

    public function askDelete(int $id): void
    {
        $this->deleting = $id;
    }

    public function keep(): void
    {
        $this->deleting = null;
    }

    public function delete(int $id): void
    {
        $category = $this->find($id);

        if ($category->dishes()->exists()) {
            Notification::make()->title('Move its dishes to another category first.')->danger()->send();

            return;
        }

        DB::transaction(function () use ($category) {
            // Dishes deleted earlier still point here. Past orders keep their own copy.
            Dish::onlyTrashed()->where('category_id', $category->id)->get()->each->forceDelete();
            $category->delete();
        });

        $this->deleting = null;
        $this->load();
        Notification::make()->title("{$category->name} deleted")->success()->send();
    }

    public function add(): void
    {
        $name = trim($this->newName);

        if ($name === '' || mb_strlen($name) > 60) {
            $this->addError('newName', 'Name the category, up to 60 characters.');

            return;
        }

        if (Category::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            $this->addError('newName', 'There’s already a category called that.');

            return;
        }

        Category::query()->create(['name' => $name, 'position' => (int) Category::query()->max('position') + 1, 'is_visible' => true]);
        $this->reset('newName');
        $this->resetValidation('newName');
        $this->load();
        Notification::make()->title("{$name} added. Add dishes to it from Products.")->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'rows' => $this->list()->map(fn (Category $c) => [
                'id' => $c->id,
                'count' => $c->dishes_count,
                'visible' => $c->is_visible,
                'custom' => Served::key($c->available_from, $c->available_until, $c->available_days) === 'custom'
                    ? Served::label($c->available_from, $c->available_until, $c->available_days)
                    : null,
            ]),
        ];
    }

    /** @return Collection<int, Category> */
    private function list(): Collection
    {
        return Category::query()->ordered()->where('slug', '!=', 'deals-combos')
            ->withCount(['dishes' => fn (Builder $q) => $q])
            ->get();
    }

    private function load(): void
    {
        $list = $this->list();
        $this->names = $list->pluck('name', 'id')->all();
        $this->served = $list->mapWithKeys(fn (Category $c) => [$c->id => Served::key($c->available_from, $c->available_until, $c->available_days)])->all();
    }

    private function find(int $id): Category
    {
        return Category::query()->where('slug', '!=', 'deals-combos')->findOrFail($id);
    }
}
