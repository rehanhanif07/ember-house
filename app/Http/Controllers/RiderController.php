<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The rider's phone page, opened from their personal link (no password): the deliveries
 * they're carrying, with the customer's phone, a map and "Delivered".
 */
class RiderController extends Controller
{
    public function show(string $token): Response
    {
        $rider = $this->rider($token);
        $tz = config('ember.timezone');

        $out = Order::query()
            ->where('rider_id', $rider->id)
            ->where('status', OrderStatus::OutForDelivery->value)
            ->with('items')
            ->orderBy('out_for_delivery_at')
            ->get();

        return Inertia::render('rider', [
            'token' => $token,
            'rider' => [
                'firstName' => str($rider->name)->before(' ')->value(),
                'onShift' => $rider->on_shift,
                'paused' => $rider->rider_paused,
                'doneToday' => Order::query()
                    ->where('rider_id', $rider->id)
                    ->where('status', OrderStatus::Completed->value)
                    ->where('completed_at', '>=', now($tz)->startOfDay()->utc())
                    ->count(),
            ],
            'restaurant' => ['phone' => config('ember.phone'), 'address' => config('ember.address').', '.config('ember.city_line')],
            'deliveries' => $out->map(function (Order $o) use ($tz) {
                $address = collect($o->address)->only(['line1', 'line2', 'city', 'postcode'])->filter()->join(', ');
                $destination = $o->latitude !== null ? "{$o->latitude},{$o->longitude}" : $address;
                $cash = $o->payment_status !== PaymentStatus::Paid;

                return [
                    'number' => $o->number,
                    'customer' => $o->contact_name,
                    'phone' => $o->contact_phone,
                    'address' => $address,
                    'note' => $o->rider_note,
                    'items' => $o->items->map(fn (OrderItem $i) => $i->quantity.'× '.$i->name)->all(),
                    'collect' => $cash ? Money::format((float) $o->total) : null,
                    'left' => $o->out_for_delivery_at?->setTimezone($tz)->format('g:i a'),
                    'map' => 'https://www.google.com/maps/dir/?api=1&travelmode=driving&destination='.rawurlencode($destination),
                ];
            }),
        ]);
    }

    /** Handed over: the order is finished and the rider is free for the next one. */
    public function delivered(string $token, Order $order): RedirectResponse
    {
        $rider = $this->rider($token);

        if ($order->rider_id === $rider->id && $order->status === OrderStatus::OutForDelivery) {
            $order->moveTo(OrderStatus::Completed);
        }

        return to_route('rider.show', $token);
    }

    private function rider(string $token): User
    {
        // Same answer for a wrong link and a removed rider: nothing to see here.
        return User::role('rider')->where('rider_token', $token)->firstOrFail();
    }
}
