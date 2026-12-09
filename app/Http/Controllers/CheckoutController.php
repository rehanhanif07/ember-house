<?php

namespace App\Http\Controllers;

use App\Checkout\CheckoutCalculator;
use App\Checkout\PlaceOrder;
use App\Enums\PaymentMethod;
use App\Geo\MapSettings;
use App\Http\Requests\Checkout\PlaceOrderRequest;
use App\Http\Requests\Checkout\QuoteRequest;
use App\Loyalty\EmberClub;
use App\Models\Address;
use App\Operations\Operations;
use App\Support\MenuCatalog;
use App\Support\Payments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function show(Request $request, MenuCatalog $catalog, EmberClub $club, Operations $operations): Response
    {
        $user = $request->user();
        $c = config('ember.checkout');

        return Inertia::render('checkout', [
            // For dropping a pin on a new address.
            'map' => MapSettings::forPage($operations),
            'contact' => ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone],
            'addresses' => $user->addresses()->orderByDesc('is_default')->latest()->get()->map(fn (Address $a) => [
                'id' => $a->id,
                'label' => $a->label,
                'line' => $a->oneLine(),
                'instructions' => $a->instructions,
            ]),
            'club' => $club->card($user),
            'rewards' => $club->rewardsFor($user),
            'ordering' => $catalog->ordering(),
            'checkout' => [
                'tipPercentages' => $c['tip_percentages'],
                'defaultTip' => $c['default_tip'],
                'cashChangeUpTo' => (float) $c['cash_change_up_to'],
                'cardEnabled' => Payments::cardEnabled(),
                'largeOrderSubtotal' => (float) $operations->get('large_amount'),
                'largeOrderItems' => (int) $c['large_order_items'],
                'largeOrderLeadHours' => (int) $operations->get('large_hours'),
            ],
            'restaurant' => ['address' => config('ember.address'), 'phone' => config('ember.phone')],
        ]);
    }

    /** Live order summary while the customer fills in checkout. */
    public function quote(QuoteRequest $request, CheckoutCalculator $calculator): JsonResponse
    {
        $quote = $calculator->quote(
            $request->user(),
            $request->lines(),
            $request->fulfilment(),
            $request->timing(),
            $request->validated('promo_code'),
            $request->tipPercent(),
            $request->validated('reward'),
            $request->address(),
        );

        unset($quote['promo']['id'], $quote['deliverySpot']);

        return response()->json($quote);
    }

    public function store(PlaceOrderRequest $request, PlaceOrder $placeOrder): RedirectResponse
    {
        $order = $placeOrder->handle($request->user(), $request);
        // Card orders get theirs once they're paid.
        $order->sendConfirmation();

        return $order->payment_method === PaymentMethod::Card
            ? to_route('orders.pay', $order)
            : to_route('orders.show', $order)->with('placed', true);
    }
}
