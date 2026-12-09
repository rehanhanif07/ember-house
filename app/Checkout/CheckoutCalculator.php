<?php

namespace App\Checkout;

use App\Enums\Fulfilment;
use App\Enums\PromoType;
use App\Geo\DeliveryArea;
use App\Loyalty\EmberClub;
use App\Models\Address;
use App\Models\OnlineOrdering;
use App\Models\PromoCode;
use App\Models\User;
use App\Operations\Operations;
use App\Ordering\OrderWindows;
use App\Support\Money;

/**
 * Works out what an order costs: priced items, promo, fees, tax and tip.
 * Used for the live summary on the checkout page and again when the order is placed.
 */
class CheckoutCalculator
{
    public function __construct(private CartPricer $pricer, private OrderWindows $windows, private EmberClub $club, private Operations $operations, private DeliveryArea $area) {}

    /**
     * @param  array<int, array{dishId: int, choiceIds?: array<int, int>, qty: int, note?: string|null}>  $lines
     * @return array<string, mixed>
     */
    public function quote(User $user, array $lines, Fulfilment $fulfilment, OrderTiming $timing, ?string $promoCode, int $tipPercent, ?string $rewardKey = null, ?Address $address = null): array
    {
        $cart = $this->pricer->price($lines, $timing->menuMoment);
        $subtotal = $cart['subtotal'];
        $count = $cart['count'];
        $c = config('ember.checkout');

        $promo = null;
        $promoError = null;
        $discount = 0.0;

        if (filled($promoCode)) {
            $promo = PromoCode::findByCode($promoCode);
            $promoError = $promo
                ? $promo->problemFor($user, $subtotal, OrderTiming::now())
                : 'We don’t recognise that code.';

            if (! $promoError && $promo->type === PromoType::FreeDelivery && $fulfilment !== Fulfilment::Delivery) {
                $promoError = 'This code gives free delivery, so it works on delivery orders.';
            }

            if ($promoError) {
                $promo = null;
            } else {
                $discount = $promo->discountOn($subtotal);
            }
        }

        // A reward comes off the food that's left after the promo.
        $reward = null;
        $rewardError = null;

        if (filled($rewardKey)) {
            $reward = $this->club->find($user, $rewardKey);

            if (! $reward) {
                $rewardError = 'That reward isn’t available any more.';
            } elseif ($subtotal - $discount <= 0) {
                $reward = null;
                $rewardError = 'There’s nothing left to use a reward on.';
            }
        }

        $rewardValue = $reward ? round(min($reward['value'], $subtotal - $discount), 2) : 0.0;
        $food = round(max(0, $subtotal - $discount - $rewardValue), 2);

        $delivery = $fulfilment === Fulfilment::Delivery;
        $freeDelivery = $subtotal >= (float) $this->operations->get('free_over') || $promo?->type === PromoType::FreeDelivery;
        // Finding the address on the map can take a moment, so only for deliveries with an address.
        $where = $delivery && $address ? $this->area->check($address) : ['problem' => null, 'fee' => null, 'distance' => null, 'spot' => null];
        $bands = $this->operations->bands();
        // Before there's an address, the nearest band's fee: shown as "from".
        $fee = $where['fee'] ?? ($bands !== [] && $this->operations->pin() ? $bands[0]['fee'] : (float) $this->operations->get('delivery_fee'));
        $deliveryFee = $delivery && $count > 0 && ! $freeDelivery ? $fee : 0.0;
        // What a free delivery code saves: the fee, unless the order was free to deliver anyway.
        $waived = $promo?->type === PromoType::FreeDelivery && $delivery && $count > 0 && $subtotal < (float) $this->operations->get('free_over') ? $fee : 0.0;
        $serviceFee = $count > 0 ? (float) $this->operations->get('service_fee') : 0.0;
        $rate = (float) $this->operations->get('tax');
        $taxIncluded = $this->operations->taxIncluded();
        // Included (UK VAT): the part of the food and fees that's tax, for the receipt. Added (US): on top of the food.
        $tax = $taxIncluded
            ? round(($food + $deliveryFee + $serviceFee) * $rate / (100 + $rate), 2)
            : round($food * $rate / 100, 2);
        $tipPercent = $delivery && in_array($tipPercent, $c['tip_percentages'], true) ? $tipPercent : 0;
        $tip = round($subtotal * $tipPercent / 100, 2);
        $largeOrder = $subtotal >= (float) $this->operations->get('large_amount') || $count >= (int) $c['large_order_items'];

        $minimum = (float) $this->operations->get('min_order');
        $total = round($food + $deliveryFee + $serviceFee + ($taxIncluded ? 0 : $tax) + $tip, 2);

        return [
            'items' => $cart['items'],
            'errors' => $cart['errors'],
            'count' => $count,
            'subtotal' => $subtotal,
            'promo' => $promo ? ['id' => $promo->id, 'code' => $promo->code, 'summary' => $promo->summary()] : null,
            'promoError' => $promoError,
            'discount' => $discount,
            // For "You saved $X" when a code is applied.
            'promoSaving' => round($discount + $waived, 2),
            'reward' => $reward,
            'rewardError' => $rewardError,
            'rewardValue' => $rewardValue,
            'pointsEarned' => $this->club->pointsFor($food, $total, $user),
            'deliveryFee' => $deliveryFee,
            'freeDelivery' => $delivery && $freeDelivery,
            // False while the fee is only the "from" price: the address isn't in yet.
            'deliveryFeeKnown' => ! $delivery || $address !== null || $bands === [] || ! $this->operations->pin(),
            'deliveryDistance' => $where['distance'],
            'deliveryProblem' => $where['problem'],
            // Used when the order is placed; not sent to the page.
            'deliverySpot' => $where['spot'],
            'serviceFee' => $serviceFee,
            'tax' => $tax,
            'taxIncluded' => $taxIncluded,
            'taxName' => $this->operations->taxName(),
            'tipPercent' => $tipPercent,
            'tip' => $tip,
            'total' => $total,
            'largeOrder' => $largeOrder,
            'minimumProblem' => $delivery && $count > 0 && $subtotal < $minimum
                ? 'Delivery orders start at '.Money::format($minimum).'. Add a little more, or choose pickup.'
                : null,
            'timeProblem' => OnlineOrdering::current()->isPaused()
                ? 'Online ordering is paused right now. Please try again a little later.'
                : $timing->problem($largeOrder, $fulfilment) ?? $this->windows->problem($timing),
        ];
    }
}
