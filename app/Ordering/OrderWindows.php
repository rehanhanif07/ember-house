<?php

namespace App\Ordering;

use App\Checkout\OrderTiming;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderWindow;
use App\Operations\Operations;
use Carbon\CarbonImmutable;

/**
 * How many scheduled orders each time window takes. Customers pick a slot;
 * the team manages them in 30-minute windows. ASAP orders don't use up a window.
 */
class OrderWindows
{
    public function __construct(private Operations $operations) {}

    public static function length(): int
    {
        return (int) config('ember.ordering.window_minutes');
    }

    /** The start of the window a slot falls in. */
    public static function startOf(int $minutes): int
    {
        return intdiv($minutes, self::length()) * self::length();
    }

    /**
     * Every window for a run of days.
     *
     * @return array<string, array<int, array{limit: int, booked: int, paused: bool, open: bool}>> date → window start → state
     */
    public function between(CarbonImmutable $firstDay, int $days): array
    {
        $tz = config('ember.timezone');
        $start = $firstDay->setTimezone($tz)->startOfDay();
        $end = $start->addDays($days);

        $changes = OrderWindow::query()
            ->where('date', '>=', $start->toDateString())
            ->where('date', '<', $end->toDateString())
            ->get()
            ->keyBy(fn (OrderWindow $w) => substr($w->date, 0, 10).'|'.$w->minutes);

        $booked = Order::query()
            ->where('scheduled_for', '>=', $start->utc())
            ->where('scheduled_for', '<', $end->utc())
            ->where('status', '!=', OrderStatus::Cancelled->value)
            // An unfinished card payment only holds its place for half an hour.
            ->where(fn ($query) => $query->where('status', '!=', OrderStatus::AwaitingPayment->value)
                ->orWhere('created_at', '>', now()->subMinutes(30)))
            ->pluck('scheduled_for')
            ->countBy(function ($at) use ($tz) {
                $local = CarbonImmutable::parse($at)->setTimezone($tz);

                return $local->toDateString().'|'.self::startOf($local->hour * 60 + $local->minute);
            });

        $result = [];

        for ($day = 0; $day < $days; $day++) {
            $date = $start->addDays($day)->toDateString();
            $hours = $this->operations->orderingOn($start->addDays($day));
            $result[$date] = [];

            if (! $hours) {
                continue;
            }

            for ($m = self::startOf($hours['opens']); $m <= $hours['last']; $m += self::length()) {
                $change = $changes->get("$date|$m");
                $limit = $change?->order_limit ?? (int) $this->operations->get('per_window');
                $count = (int) $booked->get("$date|$m", 0);
                $paused = (bool) $change?->is_paused;

                $result[$date][$m] = ['limit' => $limit, 'booked' => $count, 'paused' => $paused, 'open' => ! $paused && $count < $limit];
            }
        }

        return $result;
    }

    /**
     * Window starts customers can't pick, one list per day from today.
     *
     * @return array<int, array<int, int>>
     */
    public function closedFrom(CarbonImmutable $today, int $days): array
    {
        return array_values(array_map(
            fn (array $windows) => array_keys(array_filter($windows, fn (array $w) => ! $w['open'])),
            $this->between($today, $days),
        ));
    }

    /** Why this scheduled time can't be taken, or null when it can (ASAP always can). */
    public function problem(OrderTiming $timing): ?string
    {
        if ($timing->isAsap()) {
            return null;
        }

        $at = $timing->scheduledFor;
        $window = $this->between($at, 1)[$at->toDateString()][self::startOf($at->hour * 60 + $at->minute)] ?? null;

        return $window !== null && ! $window['open'] ? 'Sorry, that time is full. Please pick another.' : null;
    }
}
