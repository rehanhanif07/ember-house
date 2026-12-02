<?php

namespace App\Checkout;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Requests\Checkout\PlaceOrderRequest;
use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlaceOrder
{
    public function __construct(private CheckoutCalculator $calculator) {}

    /** @throws ValidationException when the cart, time, promo or payment can't be accepted */
    public function handle(User $user, PlaceOrderRequest $request): Order
    {
        $fulfilment = $request->fulfilment();
        $timing = $request->timing();
        $payment = PaymentMethod::from($request->validated('payment_method'));
        $quote = $this->calculator->quote($user, $request->lines(), $fulfilment, $timing, $request->validated('promo_code'), $request->tipPercent());

        $errors = $quote['errors'];

        if ($quote['promoError']) {
            $errors['promo_code'] = $quote['promoError'];
        }

        if ($quote['timeProblem']) {
            $errors['scheduled_minutes'] = $quote['timeProblem'];
        }

        if ($payment === PaymentMethod::Cash && $quote['total'] > (float) config('ember.checkout.cash_limit') && $fulfilment === Fulfilment::Delivery) {
            $errors['payment_method'] = 'Cash on delivery is available for orders up to $'.number_format((float) config('ember.checkout.cash_limit'), 2).'. Please pay by card.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($user, $request, $fulfilment, $timing, $payment, $quote) {
            $address = null;

            if ($fulfilment === Fulfilment::Delivery) {
                $address = $this->deliveryAddress($user, $request);
            }

            if ($user->phone !== $request->validated('phone')) {
                $user->forceFill(['phone' => $request->validated('phone')])->save();
            }

            $order = $user->orders()->create([
                'status' => $payment === PaymentMethod::Card ? OrderStatus::AwaitingPayment : OrderStatus::Received,
                'fulfilment' => $fulfilment,
                'scheduled_for' => $timing->scheduledFor?->utc(),
                'contact_name' => $user->name,
                'contact_phone' => $request->validated('phone'),
                'contact_email' => $user->email,
                'sms_updates' => $request->boolean('sms_updates'),
                'address' => $address?->snapshot(),
                'rider_note' => $fulfilment === Fulfilment::Delivery ? $request->validated('rider_note') : null,
                'payment_method' => $payment,
                'payment_status' => PaymentStatus::Unpaid,
                'promo_code_id' => $quote['promo']['id'] ?? null,
                'promo_code' => $quote['promo']['code'] ?? null,
                'subtotal' => $quote['subtotal'],
                'discount' => $quote['discount'],
                'delivery_fee' => $quote['deliveryFee'],
                'service_fee' => $quote['serviceFee'],
                'tax' => $quote['tax'],
                'tip_percent' => $quote['tipPercent'],
                'tip' => $quote['tip'],
                'total' => $quote['total'],
                'placed_at' => $payment === PaymentMethod::Card ? null : now(),
            ]);

            foreach ($quote['items'] as $item) {
                $order->items()->create([
                    'dish_id' => $item['dishId'],
                    'name' => $item['name'],
                    'unit_price' => $item['unitPrice'],
                    'quantity' => $item['quantity'],
                    'choices' => $item['choices'],
                    'note' => $item['note'],
                    'line_total' => $item['lineTotal'],
                ]);
            }

            return $order->refresh();
        });
    }

    private function deliveryAddress(User $user, PlaceOrderRequest $request): Address
    {
        if ($id = $request->validated('address_id')) {
            return $user->addresses()->findOrFail($id);
        }

        $address = new Address([
            'label' => null,
            'line1' => $request->validated('address.line1'),
            'line2' => $request->validated('address.line2'),
            'city' => $request->validated('address.city'),
            'postcode' => $request->validated('address.postcode'),
        ]);

        if ($request->boolean('save_address')) {
            $address->is_default = ! $user->addresses()->exists();
            $user->addresses()->save($address);
        }

        return $address;
    }
}
