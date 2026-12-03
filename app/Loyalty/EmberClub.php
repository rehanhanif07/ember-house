<?php

namespace App\Loyalty;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\LoyaltySettings;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\Reward;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Ember Club rules: earning points, spending them at checkout, welcome points and birthdays.
 * Points are earned when an order is completed and spent when it's placed.
 */
class EmberClub
{
    public const BIRTHDAY = 'birthday';

    public const TREAT_DAYS = 7;

    /** A birthday can change, and a treat be used, about once a year. */
    public const YEARLY_DAYS = 300;

    /** Points an order earns. Promos and rewards come off first. */
    public function pointsFor(float $food, float $total, User $user, ?CarbonInterface $placedAt = null): int
    {
        $settings = LoyaltySettings::current();

        if (! $settings->is_on) {
            return 0;
        }

        $points = (int) floor(round(($settings->food_only ? $food : $total) * $settings->points_per_dollar, 2));

        return $this->isDoubleDay($user, $settings, $placedAt) ? $points * 2 : $points;
    }

    /**
     * What this customer could use right now: their birthday treat, then the rewards they have points for.
     *
     * @return array<int, array{key: string, name: string, points: int, value: float}>
     */
    public function rewardsFor(User $user): array
    {
        $settings = LoyaltySettings::current();

        if (! $settings->is_on) {
            return [];
        }

        $treat = $this->birthdayTreat($user, $settings);
        $rewards = Reward::query()->where('points', '<=', $user->pointsBalance())->orderBy('points')->get()
            ->map(fn (Reward $r) => ['key' => (string) $r->id, 'name' => $r->name, 'points' => $r->points, 'value' => (float) $r->value]);

        return $rewards->when($treat, fn ($all) => $all->prepend($treat))->values()->all();
    }

    /** @return array{key: string, name: string, points: int, value: float}|null */
    public function find(User $user, string $key): ?array
    {
        return collect($this->rewardsFor($user))->firstWhere('key', $key);
    }

    /** Takes the points for an order's reward. Call inside the order's transaction, with the customer locked. */
    public function redeem(Order $order): void
    {
        if ($order->reward_points > 0) {
            $order->user->pointsEntries()->create([
                'order_id' => $order->id, 'kind' => 'redeem', 'points' => -$order->reward_points, 'reason' => "Redeemed {$order->reward_name}",
            ]);
        }
    }

    public function orderCompleted(Order $order): void
    {
        // Anything refunded before it was finished earns nothing.
        $refunds = $order->refunds()->where('status', OrderRefund::DONE)->get();
        $food = max(0, $this->food($order) - (float) $refunds->sum('food_amount'));
        $points = $order->user->erased_at ? 0 : $this->pointsFor($food, max(0, (float) $order->total - (float) $refunds->sum('amount')), $order->user, $order->placed_at);

        if ($points > 0) {
            $order->user->pointsEntries()->firstOrCreate(
                ['order_id' => $order->id, 'kind' => 'earn'],
                ['points' => $points, 'reason' => "From order {$order->number}"],
            );
        }
    }

    /** Points earned on refunded food come off. A full refund also gives back any points spent. */
    public function orderRefunded(Order $order, OrderRefund $refund): void
    {
        $entries = $order->user->pointsEntries()->where('order_id', $order->id);
        $earned = (int) (clone $entries)->where('kind', 'earn')->sum('points');
        $taken = -(int) (clone $entries)->where('kind', 'like', 'refund-%')->sum('points');
        $full = $order->payment_status === PaymentStatus::Refunded;
        $food = $this->food($order);

        $points = $full ? $earned - $taken : ($food > 0 ? (int) floor(round($earned * (float) $refund->food_amount / $food, 4)) : 0);
        // Never below zero, if they've already spent them.
        $points = min($points, $earned - $taken, max(0, $order->user->pointsBalance()));

        if ($points > 0) {
            $order->user->pointsEntries()->firstOrCreate(
                ['order_id' => $order->id, 'kind' => "refund-{$refund->id}"],
                ['points' => -$points, 'reason' => "Refund on order {$order->number}"],
            );
        }

        if ($full) {
            $this->orderCancelled($order);
        }
    }

    private function food(Order $order): float
    {
        return max(0, (float) $order->subtotal - (float) $order->discount - (float) $order->reward_value);
    }

    /** Points spent on a cancelled order go back, even while the club is paused. */
    public function orderCancelled(Order $order): void
    {
        if ($order->user->pointsEntries()->where(['order_id' => $order->id, 'kind' => 'redeem'])->exists()) {
            $order->user->pointsEntries()->firstOrCreate(
                ['order_id' => $order->id, 'kind' => 'return'],
                ['points' => $order->reward_points, 'reason' => "Returned from order {$order->number}"],
            );
        }
    }

    /** Once per account, when the email address is verified, so made-up addresses don't collect points. */
    public function welcome(User $user): void
    {
        $settings = LoyaltySettings::current();

        if (! $settings->is_on || $settings->welcome_points === 0 || $user->roles()->exists()) {
            return;
        }

        DB::transaction(function () use ($user, $settings) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            if (! $user->pointsEntries()->where('kind', 'welcome')->exists()) {
                $user->pointsEntries()->create(['kind' => 'welcome', 'points' => $settings->welcome_points, 'reason' => 'Welcome points']);
            }
        });
    }

    /**
     * The points card on the account page and at checkout.
     *
     * @return array<string, mixed>|null null while the club is paused
     */
    public function card(User $user): ?array
    {
        $settings = LoyaltySettings::current();

        if (! $settings->is_on) {
            return null;
        }

        $balance = $user->pointsBalance();
        $next = Reward::query()->where('points', '>', $balance)->orderBy('points')->first();

        return [
            'points' => $balance,
            'next' => $next ? ['name' => $next->name, 'toGo' => $next->points - $balance, 'percent' => (int) round(max(0, $balance) / $next->points * 100)] : null,
            'perDollar' => $settings->points_per_dollar,
            'foodOnly' => $settings->food_only,
            'treat' => $this->birthdayTreat($user, $settings)['name'] ?? ($this->isDoubleDay($user, $settings) ? $settings->treat()['name'] : null),
        ];
    }

    /**
     * What the sign-up page promises.
     *
     * @return array<string, mixed>|null
     */
    public function offer(): ?array
    {
        $settings = LoyaltySettings::current();

        return $settings->is_on ? [
            'perDollar' => $settings->points_per_dollar,
            'foodOnly' => $settings->food_only,
            'welcome' => $settings->welcome_points,
            'treat' => $settings->treat()['name'] ?? null,
        ] : null;
    }

    /**
     * The start of the birthday whose 7 days we're in, or null. The birthday must have
     * been saved before the day, so nobody can enter today's date and get a treat.
     */
    public function birthdayStart(User $user, ?CarbonInterface $at = null): ?CarbonImmutable
    {
        if (! $user->birthday || ! $user->birthday_saved_at) {
            return null;
        }

        $now = CarbonImmutable::parse($at ?? now())->setTimezone(config('ember.timezone'));
        [$month, $day] = array_map('intval', explode('-', $user->birthday));

        foreach ([$now->year, $now->year - 1] as $year) {
            $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0, config('ember.timezone'));
            // 29 February moves to the 28th in other years.
            $start = $first->day(min($day, $first->daysInMonth));

            if ($now->gte($start) && $now->lt($start->addDays(self::TREAT_DAYS))) {
                return $start->gt($user->birthday_saved_at) ? $start : null;
            }
        }

        return null;
    }

    /** @return array{key: string, name: string, points: int, value: float}|null */
    private function birthdayTreat(User $user, LoyaltySettings $settings): ?array
    {
        $treat = $settings->treat();

        if (! $treat || $treat['value'] === null || ! $this->birthdayStart($user)) {
            return null;
        }

        $used = $user->orders()
            ->where('reward_key', self::BIRTHDAY)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('created_at', '>', now()->subDays(self::YEARLY_DAYS))
            ->exists();

        return $used ? null : ['key' => self::BIRTHDAY, 'name' => 'Birthday treat: '.lcfirst($treat['name']), 'points' => 0, 'value' => (float) $treat['value']];
    }

    /** Double points count on the birthday itself only. */
    private function isDoubleDay(User $user, LoyaltySettings $settings, ?CarbonInterface $at = null): bool
    {
        if (! $settings->treat() || $settings->birthday_treat !== 'double') {
            return false;
        }

        $moment = CarbonImmutable::parse($at ?? now())->setTimezone(config('ember.timezone'));

        return $this->birthdayStart($user, $moment)?->isSameDay($moment) ?? false;
    }
}
