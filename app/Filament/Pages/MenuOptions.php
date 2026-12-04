<?php

namespace App\Filament\Pages;

use App\Enums\SelectionType;
use App\Models\Dish;
use App\Models\OptionChoice;
use App\Models\OptionGroup;
use App\Support\Money;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Menu → Options & sizes: the choices customers make in the dish popup, such as sizes,
 * sides and extras. One group can be on many dishes. Groups the deals builder makes are
 * managed with their deal, so they aren't listed.
 */
class MenuOptions extends Page
{
    private const MAX_CHOICES = 30;

    protected static ?string $title = 'Options and sizes';

    protected static ?string $slug = 'menu/options';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.menu-options';

    /** The group being edited; 0 for a new one, null when there are none. */
    public ?int $selected = null;

    /** @var array<string, mixed> */
    public array $group = [];

    /** @var array<int, array{id: int|null, name: string, price: string, note: string, is_default: bool, is_available: bool}> */
    public array $choices = [];

    /** @var array<string, mixed> what was last saved, to show "Unsaved changes" */
    public array $saved = [];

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
        return view('filament.pages.menu-header', ['tab' => 'options', 'action' => ['label' => '+ New option group', 'click' => 'newGroup']]);
    }

    public function mount(): void
    {
        $id = (int) request()->query('group') ?: $this->groups()->value('id');
        $id ? $this->select($id) : $this->newGroup();
    }

    public function updated(string $property): void
    {
        $this->resetValidation($property);
    }

    public function select(int $id): void
    {
        $g = $this->groups()->with('choices')->findOrFail($id);
        $this->resetValidation();
        $this->selected = $g->id;
        $this->group = [
            'name' => $g->name, 'title' => $g->title, 'hint' => (string) $g->hint, 'is_required' => $g->is_required,
            'selection' => $g->selection->value, 'max_choices' => $g->max_choices, 'is_free' => $g->is_free,
        ];
        $this->choices = $g->choices->map(fn (OptionChoice $c) => [
            'id' => $c->id, 'name' => $c->name, 'price' => number_format((float) $c->price, 2, '.', ''), 'note' => (string) $c->note,
            'is_default' => $c->is_default, 'is_available' => $c->is_available,
        ])->all();
        $this->saved = [$this->group, $this->choices];
    }

    public function newGroup(): void
    {
        $this->resetValidation();
        $this->selected = 0;
        $this->group = ['name' => '', 'title' => '', 'hint' => '', 'is_required' => true, 'selection' => SelectionType::Single->value, 'max_choices' => null, 'is_free' => false];
        $this->choices = [self::blank(true), self::blank(false)];
        $this->saved = [];
    }

    public function toggleRequired(): void
    {
        $this->group['is_required'] = ! $this->group['is_required'];
    }

    public function setSelection(string $selection): void
    {
        if (! SelectionType::tryFrom($selection)) {
            return;
        }

        $this->group['selection'] = $selection;

        // Picking one means one choice ready-picked at most.
        if ($selection === SelectionType::Single->value) {
            $first = collect($this->choices)->search(fn (array $c) => $c['is_default']);
            $this->choices = collect($this->choices)->map(fn (array $c, int $i) => [...$c, 'is_default' => $i === $first])->all();
        }
    }

    /** "Up to" for groups where customers pick several. Empty means any number. */
    public function changeMax(int $by): void
    {
        $max = (int) ($this->group['max_choices'] ?? 0) + ($by > 0 ? 1 : -1);
        $this->group['max_choices'] = $max < 1 ? null : min($max, self::MAX_CHOICES);
    }

    public function toggleFree(): void
    {
        $this->group['is_free'] = ! $this->group['is_free'];
    }

    public function addChoice(): void
    {
        if (count($this->choices) < self::MAX_CHOICES) {
            $this->choices[] = self::blank(false);
        }
    }

    public function removeChoice(int $index): void
    {
        unset($this->choices[$index]);
        $this->choices = array_values($this->choices);
        $this->resetValidation();
    }

    public function moveUp(int $index): void
    {
        if ($index > 0 && isset($this->choices[$index])) {
            [$this->choices[$index - 1], $this->choices[$index]] = [$this->choices[$index], $this->choices[$index - 1]];
        }
    }

    /** Ready-picked when the popup opens. Picking one: only one. Picking several: any. */
    public function makeDefault(int $index): void
    {
        if (! isset($this->choices[$index])) {
            return;
        }

        $single = $this->group['selection'] === SelectionType::Single->value;
        $now = ! $this->choices[$index]['is_default'];

        foreach ($this->choices as $i => $c) {
            $this->choices[$i]['is_default'] = $i === $index ? $now : ($single ? false : $c['is_default']);
        }
    }

    public function toggleAvailable(int $index): void
    {
        if (isset($this->choices[$index])) {
            $this->choices[$index]['is_available'] = ! $this->choices[$index]['is_available'];
        }
    }

    public function save(): void
    {
        $data = $this->validate([
            'group.name' => ['required', 'string', 'max:60', Rule::unique('option_groups', 'name')->ignore($this->selected ?: null)],
            'group.title' => ['nullable', 'string', 'max:60'],
            'group.hint' => ['nullable', 'string', 'max:80'],
            'group.is_required' => ['boolean'],
            'group.selection' => ['required', Rule::enum(SelectionType::class)],
            'group.max_choices' => ['nullable', 'integer', 'between:1,'.self::MAX_CHOICES],
            'group.is_free' => ['boolean'],
            'choices' => ['required', 'array', 'min:1', 'max:'.self::MAX_CHOICES],
            'choices.*.name' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'choices.*.price' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,1000'],
            'choices.*.note' => ['nullable', 'string', 'max:60'],
        ], [
            'group.name.required' => 'Name the group.',
            'group.name.unique' => 'There’s already a group called that.',
            'choices.required' => 'Add at least one choice.',
            'choices.min' => 'Add at least one choice.',
            'choices.*.name.required' => 'Name the choice.',
            'choices.*.name.distinct' => 'Each choice needs a different name.',
            'choices.*.price.*' => 'Use 0 to 1,000.',
        ]);
        $g = $data['group'];
        $single = $g['selection'] === SelectionType::Single->value;

        $group = DB::transaction(function () use ($g, $single) {
            $group = $this->selected ? $this->groups()->findOrFail($this->selected) : new OptionGroup;
            $group->fill([
                'name' => trim($g['name']),
                'title' => trim((string) $g['title']) ?: trim($g['name']),
                'hint' => trim((string) $g['hint']) ?: null,
                'is_required' => (bool) $g['is_required'],
                'selection' => $g['selection'],
                'max_choices' => $single ? null : $g['max_choices'],
                'is_free' => (bool) $g['is_free'],
            ])->save();

            $keep = [];

            foreach ($this->choices as $i => $c) {
                $choice = $c['id'] ? $group->choices()->find($c['id']) : null;
                $choice ??= $group->choices()->make();
                $choice->fill([
                    'name' => trim($c['name']),
                    'price' => $g['is_free'] ? 0 : (float) ($c['price'] ?: 0),
                    'note' => trim((string) $c['note']) ?: null,
                    'is_default' => (bool) $c['is_default'],
                    'is_available' => (bool) $c['is_available'],
                    'position' => $i + 1,
                ])->save();
                $keep[] = $choice->id;
            }

            // Past orders keep their own copy of what was chosen.
            $group->choices()->whereNotIn('id', $keep)->delete();

            return $group;
        });

        Notification::make()->title("{$group->name} saved")->success()->send();
        $this->select($group->id);
    }

    public function deleteGroup(): void
    {
        $group = $this->groups()->withCount('dishes')->findOrFail($this->selected);

        if ($group->dishes_count > 0) {
            Notification::make()->title('Take it off its dishes first, from each dish’s editor.')->danger()->send();

            return;
        }

        $group->delete();
        Notification::make()->title("{$group->name} deleted")->success()->send();
        $this->mount();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $single = ($this->group['selection'] ?? 'single') === SelectionType::Single->value;
        $used = $this->selected
            ? Dish::query()->whereHas('optionGroups', fn (Builder $q) => $q->whereKey($this->selected))->orderBy('name')->pluck('name')
            : collect();
        $max = $this->group['max_choices'] ?? null;

        return [
            'list' => $this->groups()->withCount(['choices', 'dishes'])->orderBy('name')->get()->map(fn (OptionGroup $g) => [
                'id' => $g->id,
                'name' => $g->name,
                'rule' => $g->rule().' · '.$g->choices_count.' '.str('choice')->plural($g->choices_count),
                'used' => 'Used by '.$g->dishes_count.' '.str('dish')->plural($g->dishes_count),
            ]),
            'single' => $single,
            'used' => $used,
            'dirty' => $this->saved !== [] && $this->saved !== [$this->group, $this->choices],
            'preview' => [
                'title' => trim((string) ($this->group['title'] ?? '')) ?: (trim((string) ($this->group['name'] ?? '')) ?: 'Group name'),
                'rule' => $single ? 'Choose 1' : ($max ? "Choose up to {$max}" : 'Choose any'),
                'hint' => trim((string) ($this->group['hint'] ?? '')),
                'choices' => collect($this->choices)->filter(fn (array $c) => trim($c['name']) !== '')->map(fn (array $c) => [
                    'name' => $c['name'],
                    'on' => $c['is_default'],
                    'off' => ! $c['is_available'],
                    'price' => ! $c['is_available'] ? 'Sold out' : (($this->group['is_free'] ?? false) || ! is_numeric($c['price']) || (float) $c['price'] <= 0 ? ($single ? 'Included' : '') : '+'.Money::format((float) $c['price'])),
                ])->values(),
            ],
        ];
    }

    /** @return Builder<OptionGroup> */
    private function groups(): Builder
    {
        return OptionGroup::query()->whereNull('deal_item_id');
    }

    /** @return array{id: null, name: string, price: string, note: string, is_default: bool, is_available: bool} */
    private static function blank(bool $default): array
    {
        return ['id' => null, 'name' => '', 'price' => '0.00', 'note' => '', 'is_default' => $default, 'is_available' => true];
    }
}
