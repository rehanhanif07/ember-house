<?php

namespace App\Http\Controllers\Staff;

use App\Operations\Operations;
use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\OrderController;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Paper for an order: the customer's receipt for the bag, the kitchen ticket, or both.
 * Sized for 80 mm receipt printers; prints fine on A4 too. The page opens the print window itself.
 */
class PrintOrderController extends Controller
{
    public const KINDS = ['receipt', 'ticket', 'both'];

    public function __invoke(Request $request, Order $order, string $kind): View
    {
        abort_unless(in_array($kind, self::KINDS, true) && $order->status !== OrderStatus::AwaitingPayment, 404);
        // The kitchen can print tickets; receipts show prices and contact details, for the floor team.
        abort_unless($kind === 'ticket' ? $request->user()->can('kitchen.view') : $request->user()->can('orders.manage'), 403);

        $order->load(['items', 'user']);
        $tz = config('ember.timezone');
        $delivery = $order->fulfilment === Fulfilment::Delivery;
        $prepDue = $order->preparing_at && $order->prep_minutes ? $order->preparing_at->copy()->addMinutes($order->prep_minutes)->setTimezone($tz) : null;

        return view('print.order', [
            'kind' => $kind,
            'autoClose' => $request->boolean('close'),
            'restaurant' => ['name' => config('app.name'), 'address' => config('ember.address'), 'cityLine' => config('ember.city_line'), 'phone' => config('ember.phone')],
            'order' => [
                'number' => $order->number,
                'type' => $delivery ? 'Delivery' : 'Pickup',
                'placed' => $order->placed_at?->setTimezone($tz)->format('D M j, Y · g:i a'),
                'when' => $order->scheduled_for ? 'For '.$order->scheduled_for->setTimezone($tz)->format('D M j · g:i a') : 'ASAP',
                'due' => $prepDue?->format('g:i a'),
                'customer' => $order->contact_name,
                'firstName' => str($order->contact_name)->before(' ')->value(),
                'phone' => $order->contact_phone,
                'address' => $delivery && $order->address ? collect($order->address)->only(['line1', 'line2', 'city', 'postcode'])->filter()->join(', ') : null,
                'riderNote' => $delivery ? $order->rider_note : null,
                'allergy' => $order->allergyAlert(),
                'cancelled' => $order->status === OrderStatus::Cancelled,
                'items' => $order->items->map(fn (OrderItem $i) => [
                    'qty' => $i->quantity,
                    'name' => $i->name,
                    'choices' => collect($i->choices)->pluck('name')->filter()->values()->all(),
                    'note' => $i->note,
                    'total' => Money::format((float) $i->line_total),
                ])->all(),
                'lines' => collect([
                    ['Subtotal', (float) $order->subtotal],
                    [$order->promo_code ? "Promo {$order->promo_code}" : 'Discount', -(float) $order->discount],
                    [$order->reward_name ?: 'Reward', -(float) $order->reward_value],
                    ['Delivery', (float) $order->delivery_fee],
                    ['Service fee', (float) $order->service_fee],
                    // Included tax (UK VAT) isn't added: it's noted under the total instead.
                    [OrderController::taxLabel($order), $order->tax_included ? 0.0 : (float) $order->tax],
                    ['Rider tip', (float) $order->tip],
                ])->filter(fn (array $l, int $i) => $i === 0 || abs($l[1]) > 0)
                    ->map(fn (array $l) => [$l[0], Money::format($l[1])])->values()->all(),
                'total' => Money::format((float) $order->total),
                'taxNote' => $order->tax_included && (float) $order->tax > 0 ? 'Includes '.Money::format((float) $order->tax).' '.app(Operations::class)->taxName() : null,
                'payment' => match (true) {
                    $order->payment_status === PaymentStatus::Refunded => 'Refunded',
                    $order->payment_status === PaymentStatus::Paid => 'Paid by card',
                    default => ($delivery ? 'Cash due on delivery: ' : 'To pay at pickup: ').Money::format((float) $order->total),
                },
                'paid' => $order->payment_status === PaymentStatus::Paid,
            ],
        ]);
    }
}
