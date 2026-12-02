<?php

namespace App\Checkout;

use App\Enums\Fulfilment;
use App\Models\PromoCode;
use App\Models\User;

/**
 * Works out what an order costs: priced items, promo, fees, tax and tip.
 * Used for the live summary on the checkout page and again when the order is placed.
 */
class CheckoutCalculator
{
    public function __construct(private CartPricer $pricer) {}

    /**
     * @param  array<int, array{dishId: int, choiceIds?: array<int, int>, qty: int, note?: string|null}>  $lines
     * @return array<string, mixed>
     */
    public function quote(User $user, array $lines, Fulfilment $fulfilment, OrderTiming $timing, ?string $promoCode, int $tipPercent): array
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

            if ($promoError) {
                $promo = null;
            } else {
                $discount = $promo->discountOn($subtotal);
            }
        }

        $delivery = $fulfilment === Fulfilment::Delivery;
        $freeDelivery = $subtotal >= (float) config('ember.delivery.free_over');
        $deliveryFee = $delivery && $count > 0 && ! $freeDelivery ? (float) config('ember.delivery.fee') : 0.0;
        $serviceFee = $count > 0 ? (float) $c['service_fee'] : 0.0;
        $tax = round(max(0, $subtotal - $discount) * (float) $c['tax_rate'], 2);
        $tipPercent = $delivery && in_array($tipPercent, $c['tip_percentages'], true) ? $tipPercent : 0;
        $tip = round($subtotal * $tipPercent / 100, 2);
        $largeOrder = $subtotal >= (float) $c['large_order_subtotal'] || $count >= (int) $c['large_order_items'];

        return [
            'items' => $cart['items'],
            'errors' => $cart['errors'],
            'count' => $count,
            'subtotal' => $subtotal,
            'promo' => $promo ? ['id' => $promo->id, 'code' => $promo->code, 'summary' => $promo->summary()] : null,
            'promoError' => $promoError,
            'discount' => $discount,
            'deliveryFee' => $deliveryFee,
            'freeDelivery' => $delivery && $freeDelivery,
            'serviceFee' => $serviceFee,
            'tax' => $tax,
            'tipPercent' => $tipPercent,
            'tip' => $tip,
            'total' => round($subtotal - $discount + $deliveryFee + $serviceFee + $tax + $tip, 2),
            'largeOrder' => $largeOrder,
            'timeProblem' => $timing->problem($largeOrder),
        ];
    }
}
