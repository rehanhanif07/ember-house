<?php

namespace App\Reports;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Operations\Operations;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The numbers on Admin → Overview, for the last 7 or 30 days including today.
 * Sales are orders by the day they were placed, without cancelled ones and card
 * orders nobody paid for. Amounts are what customers paid: tax, fees and tips included.
 */
class SalesOverview
{
    /** Quiet to busiest. */
    public const RAMP = ['#FBEDE4', '#F7D3BD', '#F0AE88', '#E4834F', '#C9582A', '#8F3212'];

    private CarbonImmutable $now;

    private CarbonImmutable $from;

    private string $tz;

    public function __construct(private int $days)
    {
        $this->tz = config('ember.timezone');
        $this->now = CarbonImmutable::now($this->tz);
        $this->from = $this->now->startOfDay()->subDays($days - 1);
    }

    /** @return array<string, mixed> */
    public function get(): array
    {
        $orders = $this->sales($this->from, $this->now)->get(['id', 'total', 'fulfilment', 'placed_at']);
        $revenue = (float) $orders->sum('total');
        $count = $orders->count();

        // Up to the same time of day, so a morning isn't compared with a full day.
        $before = $this->sales($this->from->subDays($this->days), $this->now->subDays($this->days));
        $beforeRevenue = (float) (clone $before)->sum('total');
        $beforeCount = $before->count();

        // By the day the money went back, whenever the order was.
        $refunds = (float) OrderRefund::query()
            ->where('status', OrderRefund::DONE)
            ->whereBetween('created_at', [$this->from->utc(), $this->now->utc()])
            ->sum('amount');

        $byDay = $orders->groupBy(fn (Order $o) => $o->placed_at->setTimezone($this->tz)->toDateString());
        $daily = collect(range(0, $this->days - 1))->map(function (int $i) use ($byDay) {
            $day = $this->from->addDays($i);
            $placed = $byDay->get($day->toDateString(), collect());

            return [
                'label' => $day->format('D, M j'),
                'tick' => $this->days === 7 ? $day->format('D') : ($i % 5 === 0 ? $day->format('M j') : ''),
                'revenue' => (float) $placed->sum('total'),
                'orders' => $placed->count(),
            ];
        });

        return [
            'kpis' => [
                ['label' => 'Revenue', 'value' => self::money($revenue), ...$this->change($revenue, $beforeRevenue)],
                ['label' => 'Orders', 'value' => number_format($count), ...$this->change($count, $beforeCount)],
                ['label' => 'Average order', 'value' => Money::format($count ? $revenue / $count : 0), ...$this->change(
                    $count ? $revenue / $count : 0,
                    $beforeCount ? $beforeRevenue / $beforeCount : 0,
                )],
                ['label' => 'Refunds', 'value' => self::money($refunds), 'trend' => null, 'note' => $revenue > 0
                    ? number_format($refunds / $revenue * 100, 1).'% of revenue'
                    : 'Money given back'],
            ],
            'daily' => $daily,
            'axisMax' => self::niceMax((float) $daily->max('revenue')),
            'mix' => collect([[Fulfilment::Delivery, 'Delivery', '#eb6834'], [Fulfilment::Pickup, 'Pickup', '#2a78d6']])
                ->map(function (array $type) use ($orders, $revenue) {
                    $amount = (float) $orders->where('fulfilment', $type[0])->sum('total');

                    return ['label' => $type[1], 'color' => $type[2], 'amount' => $amount, 'percent' => $revenue > 0 ? (int) round($amount / $revenue * 100) : 0];
                }),
            'best' => $this->bestSellers(),
            'busy' => $this->busyHours(),
        ];
    }

    public static function money(float $amount): string
    {
        return Money::format($amount, 0);
    }

    /** @return Builder<Order> */
    private function sales(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->real()->whereBetween('placed_at', [$from->utc(), $to->utc()]);
    }

    /** @return Builder<Order> */
    private function real(): Builder
    {
        return Order::query()->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::AwaitingPayment->value]);
    }

    /** @return array{trend: string|null, note: string} */
    private function change(float $current, float $previous): array
    {
        if ($previous <= 0) {
            return ['trend' => null, 'note' => "No sales in the previous {$this->days} days"];
        }

        $percent = ($current - $previous) / $previous * 100;

        return [
            'trend' => $percent >= 0 ? 'up' : 'down',
            'note' => ($percent >= 0 ? '▲ ' : '▼ ').number_format(abs($percent), 1)."% vs previous {$this->days} days",
        ];
    }

    /** @return array<int, array{name: string, sold: int, width: int}> */
    private function bestSellers(): array
    {
        $rows = OrderItem::query()
            ->whereIn('order_id', $this->sales($this->from, $this->now)->select('id'))
            ->selectRaw('name, sum(quantity) as sold')
            ->groupBy('name')
            ->orderByDesc('sold')
            ->orderBy('name')
            ->limit(6)
            ->toBase()
            ->get();

        $top = max(1, (int) $rows->max('sold'));

        return $rows->map(fn (object $row) => [
            'name' => $row->name,
            'sold' => (int) $row->sold,
            'width' => (int) round($row->sold / $top * 100),
        ])->all();
    }

    /**
     * Orders per hour by weekday, by when the food was due: the scheduled time, or
     * when it was placed. Over 30 days it's the average for that weekday.
     *
     * @return array{hours: array<int, string>, rows: array<int, array{day: string, cells: array<int, array{tip: string, color: string}>}>}
     */
    private function busyHours(): array
    {
        $range = [$this->from->utc(), $this->now->utc()];
        $counts = $this->real()
            ->where(fn (Builder $query) => $query
                ->whereBetween('scheduled_for', $range)
                ->orWhere(fn (Builder $asap) => $asap->whereNull('scheduled_for')->whereBetween('placed_at', $range)))
            ->get(['id', 'placed_at', 'scheduled_for'])
            ->countBy(fn (Order $o) => ($o->scheduled_for ?? $o->placed_at)->setTimezone($this->tz)->format('N-G'));

        $weekdays = collect(range(0, $this->days - 1))->countBy(fn (int $i) => $this->from->addDays($i)->format('N'));
        $days = collect(range(0, 6))->map(fn (int $i) => app(Operations::class)->orderingOn($this->now->startOfDay()->addDays($i)))->filter();
        $hours = range(intdiv($days->min('opens') ?? 720, 60), intdiv($days->max('last') ?? 1320, 60));
        $label = fn (int $hour) => ($hour % 12 ?: 12).($hour >= 12 ? 'p' : 'a');
        $average = fn (int $day, int $hour) => $counts->get("{$day}-{$hour}", 0) / max(1, $weekdays->get((string) $day, 1));
        $busiest = collect(range(1, 7))->crossJoin($hours)->max(fn (array $cell) => $average($cell[0], $cell[1]));

        return [
            'hours' => array_map($label, $hours),
            'rows' => collect(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'])->map(fn (string $name, int $i) => [
                'day' => $name,
                'cells' => array_map(function (int $hour) use ($name, $i, $label, $average, $busiest) {
                    $value = $average($i + 1, $hour);
                    $shown = (float) number_format($value, 1, '.', '');

                    return [
                        'tip' => "{$name} {$label($hour)} · {$shown} ".($shown === 1.0 ? 'order' : 'orders').' an hour',
                        'color' => self::RAMP[$value > 0 ? (int) min(5, ceil($value / $busiest * 5)) : 0],
                    ];
                }, $hours),
            ])->all(),
        ];
    }

    /** A round number for the top of the chart. */
    private static function niceMax(float $max): float
    {
        $power = 10 ** floor(log10(max(10, $max)));

        return collect([1, 2, 5, 10])->map(fn (int $n) => $n * $power)->first(fn (float $n) => $n >= $max);
    }
}
