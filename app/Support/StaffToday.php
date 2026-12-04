<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\OnlineOrdering;
use App\Models\Order;
use Carbon\CarbonImmutable;

/** The header every staff screen shares: the date, today's finished orders and the online status. */
class StaffToday
{
    /** @return array<string, mixed> */
    public static function get(): array
    {
        $now = CarbonImmutable::now(config('ember.timezone'));
        $online = OnlineOrdering::current();
        $finished = Order::query()
            ->where('status', OrderStatus::Completed->value)
            ->where('completed_at', '>=', $now->startOfDay()->utc());

        return [
            'date' => $now->format('l, F j'),
            'completed' => (clone $finished)->count(),
            'revenue' => (float) $finished->sum('total'),
            // Today's scheduled orders nobody has started: the badge on the Today tab.
            'scheduledWaiting' => Order::query()
                ->where('status', OrderStatus::Received->value)
                ->whereBetween('scheduled_for', [$now->startOfDay()->utc(), $now->endOfDay()->utc()])
                ->count(),
            // Orders to accept now: what the new order alert rings for. Scheduled ones join 45 minutes ahead.
            'waiting' => Order::query()
                ->where('status', OrderStatus::Received->value)
                ->where(fn ($query) => $query->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', $now->addMinutes(45)->utc()))
                ->orderBy('id')
                ->pluck('number'),
            // The badge on the Kitchen tab.
            'cooking' => Order::query()->where('status', OrderStatus::Preparing->value)->count(),
            'online' => ['status' => $online->status->value, 'extraMinutes' => $online->extra_minutes],
        ];
    }
}
