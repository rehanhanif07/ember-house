<?php

namespace App\Checkout;

use App\Models\Dish;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Collection;

/**
 * "Order again": a past order's lines at today's prices, ready for the basket. Used by the
 * account page and the chat assistant.
 */
class Reorder
{
    public function __construct(private CartPricer $pricer) {}

    /**
     * Every dish in these orders, loaded once (not once per order).
     *
     * @param  Collection<int, Order>  $orders  with their items loaded
     * @return Collection<int, Dish>
     */
    public function dishesFor(Collection $orders): Collection
    {
        return $this->pricer->dishes($orders->flatMap->items->pluck('dish_id')->filter()->all());
    }

    /**
     * Cart lines to order this again at today's prices, or null when something in it can't be
     * ordered right now (sold out, off the menu, options changed).
     *
     * @param  Collection<int, Dish>  $dishes  from dishesFor()
     * @return array<int, array<string, mixed>>|null
     */
    public function lines(Order $order, Collection $dishes): ?array
    {
        $lines = $order->items
            ->filter(fn (OrderItem $i) => $i->dish_id !== null)
            ->map(fn (OrderItem $i) => [
                'dishId' => $i->dish_id,
                'choiceIds' => collect($i->choices)->pluck('id')->filter()->map(fn ($id) => (int) $id)->values()->all(),
                'qty' => $i->quantity,
                'note' => $i->note,
            ])->values()->all();

        if (count($lines) !== $order->items->count() || $lines === []) {
            return null;
        }

        $priced = $this->pricer->price($lines, OrderTiming::asap()->menuMoment, $dishes);

        if ($priced['errors'] !== []) {
            return null;
        }

        return collect($priced['items'])->map(fn (array $item) => [
            'dishId' => $item['dishId'],
            'slug' => $item['slug'],
            'name' => $item['name'],
            'image' => $item['image'],
            'unit' => $item['unitPrice'],
            'qty' => $item['quantity'],
            'choiceIds' => collect($item['choices'])->pluck('id')->filter()->values()->all(),
            'note' => $item['note'] ?? '',
            'detail' => collect($item['choices'])->pluck('name')
                ->when($item['note'], fn ($c) => $c->push('Note: '.$item['note']))
                ->join(' · '),
        ])->all();
    }
}
