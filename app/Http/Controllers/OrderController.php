<?php

namespace App\Http\Controllers;

use App\Operations\Operations;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Orders\OrderTracking;
use App\Payments\SavedCards;
use App\Support\Payments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function show(Request $request, Order $order, OrderTracking $tracking): Response
    {
        Gate::authorize('view', $order);

        $order->load('items');
        $tz = config('ember.timezone');
        $cancelCutOff = now()->addHours((int) config('ember.ordering.free_cancel_hours'));

        return Inertia::render('orders/show', [
            'emailedTo' => $order->confirmation_sent_at ? $order->contact_email : null,
            'justPlaced' => (bool) $request->session()->get('placed'),
            'tracking' => $tracking->for($order),
            'order' => [
                'number' => $order->number,
                'status' => $order->status->value,
                'statusLabel' => $order->status->label(),
                'rating' => $order->rating,
                'canRate' => $order->status === OrderStatus::Completed && $order->user_id === $request->user()->id,
                'canCancel' => $order->user_id === $request->user()->id
                    && $order->scheduled_for !== null
                    && $order->status === OrderStatus::Received
                    && $order->scheduled_for->gt($cancelCutOff),
                'fulfilment' => $order->fulfilment->value,
                'scheduledFor' => $order->scheduled_for?->setTimezone($tz)->format('D, M j · g:i a'),
                'placedAt' => $order->placed_at?->setTimezone($tz)->format('g:i a'),
                'address' => $order->address ? collect($order->address)->filter()->join(', ') : null,
                'payment' => $order->payment_method->label($order->fulfilment),
                'paid' => $order->payment_status === PaymentStatus::Paid,
                'awaitingPayment' => $order->status === OrderStatus::AwaitingPayment,
                'firstName' => str($order->contact_name)->before(' ')->value(),
                'items' => $order->items->map(fn (OrderItem $i) => [
                    'name' => $i->name,
                    'quantity' => $i->quantity,
                    'choices' => $i->choiceSummary(),
                    'note' => $i->note,
                    'lineTotal' => (float) $i->line_total,
                ]),
                'itemCount' => $order->itemCount(),
                'subtotal' => (float) $order->subtotal,
                'discount' => (float) $order->discount,
                'promoCode' => $order->promo_code,
                'refunded' => (float) $order->refunds()->where('status', OrderRefund::DONE)->sum('amount'),
                'canReport' => $order->user_id === $request->user()->id && $order->status !== OrderStatus::AwaitingPayment,
                'rewardName' => $order->reward_name,
                'rewardValue' => (float) $order->reward_value,
                'deliveryFee' => (float) $order->delivery_fee,
                'serviceFee' => (float) $order->service_fee,
                'tax' => (float) $order->tax,
                'taxLabel' => self::taxLabel($order),
                'tip' => (float) $order->tip,
                'total' => (float) $order->total,
            ],
            'eta' => [
                'delivery' => config('ember.delivery.eta'),
                'pickup' => config('ember.pickup.eta'),
            ],
            'restaurant' => ['address' => config('ember.address'), 'phone' => config('ember.phone')],
        ]);
    }

    /** The customer's star rating once the meal is finished. */
    public function rate(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('rate', $order);

        $data = $request->validate(['rating' => ['required', 'integer', 'min:1', 'max:5']]);

        if ($order->status !== OrderStatus::Completed) {
            return back()->withErrors(['rating' => 'You can rate your order once it has arrived.']);
        }

        $order->forceFill(['rating' => $data['rating']])->save();

        return back();
    }

    /** Card payment page (Stripe Payment Element). */
    public function pay(Request $request, Order $order, SavedCards $cards): Response|RedirectResponse
    {
        Gate::authorize('view', $order);

        if ($order->status !== OrderStatus::AwaitingPayment || ! Payments::cardEnabled()) {
            return to_route('orders.show', $order);
        }

        $user = $request->user();
        // Made first, so the payment belongs to the customer and their saved cards can be offered.
        $formSecret = $cards->formSecret($user);
        $payment = $order->stripe_payment_intent ? $user->findPayment($order->stripe_payment_intent) : null;

        if (! $payment) {
            // Cards only (Apple Pay and Google Pay count as cards): paid at once, so the kitchen can start,
            // whatever else is switched on in the Stripe dashboard.
            $payment = $user->payWith((int) round((float) $order->total * 100), Payments::METHODS, [
                'description' => "Ember House order {$order->number}",
                'metadata' => ['order' => $order->number],
            ]);
            $order->forceFill(['stripe_payment_intent' => $payment->id])->save();
        }

        return Inertia::render('orders/pay', [
            'order' => ['number' => $order->number, 'total' => (float) $order->total],
            'stripeKey' => config('cashier.key'),
            'clientSecret' => $payment->clientSecret(),
            // Saved cards and "save for next time", for payments made for this customer.
            'customerSessionSecret' => $formSecret && $payment->customer === $user->stripe_id ? $formSecret : null,
        ]);
    }

    /** Stripe sends the customer back here after they confirm the payment. */
    public function paymentReturn(Request $request, Order $order, SavedCards $cards): RedirectResponse
    {
        Gate::authorize('view', $order);

        if ($order->stripe_payment_intent && Payments::cardEnabled()) {
            $payment = $request->user()->findPayment($order->stripe_payment_intent);

            if ($payment?->isSucceeded()) {
                $order->markPaid();
                $cards->rememberFirst($request->user(), $payment->payment_method);
            }
        }

        return $order->fresh()->status === OrderStatus::AwaitingPayment
            ? to_route('orders.pay', $order)
            : to_route('orders.show', $order)->with('placed', true);
    }

    /** "VAT (included)" when it was in the prices, "Tax" when it was added on top. */
    public static function taxLabel(Order $order): string
    {
        $name = app(Operations::class)->taxName();

        return $order->tax_included ? "{$name} (included)" : $name;
    }
}
