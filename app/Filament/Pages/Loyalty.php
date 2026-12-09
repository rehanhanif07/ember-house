<?php

namespace App\Filament\Pages;

use App\Enums\Ability;
use App\Enums\OrderStatus;
use App\Models\LoyaltySettings;
use App\Models\Order;
use App\Models\PointsEntry;
use App\Models\Reward;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/** Ember Club settings: earning, rewards and the birthday treat. Nothing changes until Save. */
class Loyalty extends Page
{
    public const MAX_REWARDS = 5;

    public const EXPIRY = [
        0 => 'Never expire',
        6 => 'After 6 months without an order',
        12 => 'After 12 months without an order',
        24 => 'After 24 months without an order',
    ];

    /** The balance in the customer preview. */
    private const PREVIEW_POINTS = 340;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?int $navigationSort = 6;

    protected ?string $subheading = 'Ember Club points, rewards and birthday treats';

    protected string $view = 'filament.pages.loyalty';

    /** @var array<string, mixed> */
    public array $rules = [];

    /** @var array<int, array{id: int|null, points: string, name: string, value: string}> */
    public array $rewards = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::LoyaltyManage->value) ?? false;
    }

    /** canAccess only runs when the page opens; this covers every click after that. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(): void
    {
        [$this->rules, $this->rewards] = $this->saved();
    }

    /** Editing a field clears its error. */
    public function updated(string $property): void
    {
        $this->resetValidation($property);
    }

    public function toggle(string $switch): void
    {
        if (in_array($switch, ['is_on', 'food_only', 'birthday_on'], true)) {
            $this->rules[$switch] = ! ($this->rules[$switch] ?? false);
        }
    }

    public function addReward(): void
    {
        if (count($this->rewards) < self::MAX_REWARDS) {
            $last = (int) (end($this->rewards)['points'] ?? 0);
            $this->rewards[] = ['id' => null, 'points' => (string) ($last + 500), 'name' => '', 'value' => ''];
        }
    }

    public function removeReward(int $index): void
    {
        if (count($this->rewards) > 1) {
            unset($this->rewards[$index]);
            $this->rewards = array_values($this->rewards);
            $this->resetValidation();
        }
    }

    public function save(): void
    {
        $this->validate([
            'rules.is_on' => ['required', 'boolean'],
            'rules.points_per_dollar' => ['required', 'numeric', 'decimal:0,2', 'between:0.5,10'],
            'rules.welcome_points' => ['required', 'integer', 'between:0,1000'],
            'rules.food_only' => ['required', 'boolean'],
            'rules.expiry_months' => ['required', 'in:'.implode(',', array_keys(self::EXPIRY))],
            'rules.birthday_on' => ['required', 'boolean'],
            'rules.birthday_treat' => ['required', 'in:'.implode(',', array_keys(config('ember.loyalty.birthday_treats')))],
            'rewards' => ['required', 'array', 'min:1', 'max:'.self::MAX_REWARDS],
            'rewards.*.name' => ['required', 'string', 'max:60'],
            'rewards.*.points' => ['required', 'integer', 'between:1,100000'],
            'rewards.*.value' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,1000'],
        ], [
            'rules.points_per_dollar.*' => 'Use a number from 0.5 to 10.',
            'rules.welcome_points.*' => 'Use 0 to 1,000 points.',
            'rewards.*.name.*' => 'Name this reward, in 60 letters or fewer.',
            'rewards.*.points.*' => 'Enter the points needed.',
            'rewards.*.value.*' => 'Enter what it is worth.',
        ]);

        foreach ($this->rewards as $i => $reward) {
            if ($i > 0 && (int) $reward['points'] <= (int) $this->rewards[$i - 1]['points']) {
                $this->addError("rewards.{$i}.points", 'Must need more points than the reward above.');

                return;
            }
        }

        DB::transaction(function () {
            $settings = LoyaltySettings::current();
            $settings->fill($this->rules)->save();

            $kept = [];

            foreach ($this->rewards as $reward) {
                // The id comes from the browser, so an unknown one just makes a new reward.
                $row = Reward::query()->find($reward['id'] ?? 0) ?? new Reward;
                $row->fill(['points' => (int) $reward['points'], 'name' => trim($reward['name']), 'value' => $reward['value']])->save();
                $kept[] = $row->id;
            }

            Reward::query()->whereKeyNot($kept)->delete();
        });

        [$this->rules, $this->rewards] = $this->saved();
        Notification::make()->title('Loyalty settings saved. Sign-up, accounts and checkout now show the new rules.')->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $earn = (float) ($this->rules['points_per_dollar'] ?? 0);
        $valid = collect($this->rewards)->filter(fn (array $r) => (int) $r['points'] > 0 && (float) $r['value'] > 0);
        // The best deal a customer can get for one point, in dollars.
        $best = (float) $valid->max(fn (array $r) => (float) $r['value'] / (int) $r['points']);
        $next = $valid->first(fn (array $r) => (int) $r['points'] > self::PREVIEW_POINTS);
        $earnText = $this->plain($earn).' '.($earn === 1.0 ? 'point' : 'points').' per '.Money::sign().'1';
        $on = (bool) $this->rules['is_on'];
        [$rules, $rewards] = $this->saved();

        return [
            'treats' => collect(config('ember.loyalty.birthday_treats'))->map(fn (array $t) => LoyaltySettings::named($t)['name'].($t['value'] && ! str_contains($t['name'], '{amount}') ? ' (up to '.Money::format($t['value']).' off)' : '')),
            'cost' => $best > 0 ? 'Customers get back up to '.number_format($best * $earn * 100, 1).'% of what they spend' : 'Add a reward to see the cost',
            'members' => number_format(User::query()->customers()->count()),
            'used' => number_format(Order::query()->whereNotNull('reward_key')->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::AwaitingPayment->value])
                ->where('created_at', '>=', now(config('ember.timezone'))->startOfMonth()->utc())->count()),
            'unspent' => Money::format(max(0, (int) PointsEntry::query()->sum('points')) * $best, 0),
            'preview' => [
                'points' => self::PREVIEW_POINTS,
                'next' => $next ? ((int) $next['points'] - self::PREVIEW_POINTS).' more points for '.($next['name'] ?: 'this reward') : 'Enough points for every reward',
                'percent' => $next ? (int) round(self::PREVIEW_POINTS / (int) $next['points'] * 100) : 100,
                'earn' => 'Earn '.$earnText.($this->rules['food_only'] ? ' on food' : '').' · +'.(int) $this->rules['welcome_points'].' points when you join',
            ],
            'summary' => $on
                ? $earnText.', '.(int) $this->rules['welcome_points'].' welcome points, '.count($this->rewards).' '.str('reward')->plural(count($this->rewards)).($this->rules['birthday_on'] ? ', birthday treat on' : '').'.'
                : 'Loyalty program is paused.',
            'dirty' => $rules != $this->rules || $rewards != $this->rewards,
        ];
    }

    /** @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>} */
    private function saved(): array
    {
        $s = LoyaltySettings::current();

        return [
            [
                'is_on' => $s->is_on,
                'points_per_dollar' => $this->plain($s->points_per_dollar),
                'welcome_points' => (string) $s->welcome_points,
                'food_only' => $s->food_only,
                'expiry_months' => (string) $s->expiry_months,
                'birthday_on' => $s->birthday_on,
                'birthday_treat' => $s->birthday_treat,
            ],
            Reward::query()->orderBy('points')->get()->map(fn (Reward $r) => [
                'id' => $r->id, 'points' => (string) $r->points, 'name' => $r->name, 'value' => $this->plain((float) $r->value),
            ])->all(),
        ];
    }

    /** 1 and 8.99, not 1.00. */
    private function plain(float $number): string
    {
        return (string) round($number, 2);
    }
}
