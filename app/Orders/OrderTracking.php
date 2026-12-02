<?php

namespace App\Orders;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * What the customer's tracking page shows: the steps so far (with times), when the
 * food should arrive, and roughly where the rider is. Times are restaurant time.
 */
class OrderTracking
{
    /** @return array<string, mixed> */
    public function for(Order $order): array
    {
        $now = CarbonImmutable::now();
        $delivery = $order->fulfilment === Fulfilment::Delivery;
        $arrival = $this->expectedArrival($order);
        $start = $order->placed_at ?? $order->created_at;
        $finished = in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true);

        $total = $arrival && $start ? max(1, $start->diffInSeconds($arrival)) : null;
        $progress = match (true) {
            $order->status === OrderStatus::Completed => 100,
            $total === null || $order->status === OrderStatus::Cancelled => 0,
            default => (int) min(95, max(5, round($start->diffInSeconds($now) / $total * 100))),
        };

        return [
            'steps' => $this->steps($order, $delivery),
            'arrival' => $arrival ? $this->clock($arrival) : null,
            'minutesLeft' => $arrival && ! $finished ? max(0, (int) ceil($now->diffInMinutes($arrival, false))) : null,
            'progress' => $progress,
            'riderProgress' => $this->riderProgress($order, $now),
            'cookingStarts' => $order->scheduled_for ? $this->clock(CarbonImmutable::parse($order->scheduled_for)->subMinutes(30)) : null,
            'live' => ! $finished && $order->status !== OrderStatus::AwaitingPayment,
        ];
    }

    private function expectedArrival(Order $order): ?CarbonImmutable
    {
        if ($order->completed_at) {
            return CarbonImmutable::parse($order->completed_at);
        }

        $delivery = $order->fulfilment === Fulfilment::Delivery;

        if ($order->out_for_delivery_at) {
            return CarbonImmutable::parse($order->out_for_delivery_at)->addMinutes((int) config('ember.delivery.ride_minutes'));
        }

        if ($order->scheduled_for) {
            return CarbonImmutable::parse($order->scheduled_for);
        }

        $placed = $order->placed_at ?? $order->created_at;
        $minutes = (int) config($delivery ? 'ember.delivery.eta_minutes' : 'ember.pickup.eta_minutes');

        return $placed ? CarbonImmutable::parse($placed)->addMinutes($minutes) : null;
    }

    /** 0–1 along the route, estimated from when the rider left. */
    private function riderProgress(Order $order, CarbonImmutable $now): ?float
    {
        if ($order->status !== OrderStatus::OutForDelivery || ! $order->out_for_delivery_at) {
            return null;
        }

        $ride = (int) config('ember.delivery.ride_minutes') * 60;

        return round(min(0.95, max(0.05, CarbonImmutable::parse($order->out_for_delivery_at)->diffInSeconds($now) / $ride)), 3);
    }

    /** @return array<int, array{label: string, detail: string, time: string|null, state: string}> */
    private function steps(Order $order, bool $delivery): array
    {
        $steps = [
            ['status' => OrderStatus::Received, 'label' => 'Order received', 'detail' => 'We’ve got it and sent it to the kitchen', 'at' => $order->placed_at],
            ['status' => OrderStatus::Preparing, 'label' => 'Preparing', 'detail' => 'Cooking fresh over the fire', 'at' => $order->preparing_at],
            $delivery
                ? ['status' => OrderStatus::OutForDelivery, 'label' => 'On the way', 'detail' => 'Your rider has picked it up', 'at' => $order->out_for_delivery_at]
                : ['status' => OrderStatus::Ready, 'label' => 'Ready to collect', 'detail' => 'Come and pick it up at the counter', 'at' => $order->ready_at],
            ['status' => OrderStatus::Completed, 'label' => $delivery ? 'Delivered' : 'Collected', 'detail' => 'Enjoy your meal', 'at' => $order->completed_at],
        ];

        // How far along the order is, treating "Ready" as part of preparing for deliveries.
        $reached = match ($order->status) {
            OrderStatus::Received => 0,
            OrderStatus::Preparing => 1,
            OrderStatus::Ready => $delivery ? 1 : 2,
            OrderStatus::OutForDelivery => 2,
            OrderStatus::Completed => 3,
            default => -1,
        };

        return collect($steps)->map(fn (array $s, int $i) => [
            'label' => $s['label'],
            'detail' => $s['detail'],
            'time' => $s['at'] instanceof Carbon ? $this->clock(CarbonImmutable::parse($s['at'])) : null,
            'state' => match (true) {
                $order->status === OrderStatus::Completed || $i < $reached => 'done',
                $i === $reached => 'active',
                default => 'upcoming',
            },
        ])->all();
    }

    private function clock(CarbonImmutable $at): string
    {
        return $at->setTimezone(config('ember.timezone'))->format('g:i a');
    }
}
