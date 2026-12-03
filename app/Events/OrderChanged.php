<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tells open screens to fetch an order's news. It only carries the order number: each
 * screen reloads its own data, so the usual permission checks decide what it sees.
 */
class OrderChanged implements ShouldBroadcastNow
{
    private const DOWN = 'websockets-down';

    public function __construct(public string $number) {}

    /**
     * Send it once the order is really saved and the response is on its way, so neither a
     * rollback nor a stopped WebSocket server affects whoever made the change.
     */
    public static function announce(Order $order): void
    {
        $number = $order->number;

        DB::afterCommit(fn () => defer(
            fn () => self::send($number),
            "order-changed-{$number}",
            always: true,
        ));
    }

    /**
     * After a failure, stop trying for half a minute: each try can hold up a page for two
     * seconds, and screens check by themselves meanwhile.
     */
    private static function send(string $number): void
    {
        if (Cache::has(self::DOWN)) {
            return;
        }

        try {
            event(new self($number));
        } catch (Throwable $e) {
            report($e);
            rescue(fn () => Cache::put(self::DOWN, true, 30));
        }
    }

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('orders'), new PrivateChannel("order.{$this->number}")];
    }

    public function broadcastAs(): string
    {
        return 'order.changed';
    }
}
