<?php

namespace App\Checkout;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Requests\Checkout\PlaceOrderRequest;
use App\Loyalty\EmberClub;
use App\Models\Address;
use App\Models\OnlineOrdering;
use App\Models\Order;
use App\Models\User;
use App\Operations\Operations;
use App\Ordering\OrderWindows;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlaceOrder
{
    public function __construct(private CheckoutCalculator $calculator, private OrderWindows $windows, private EmberClub $club, private Operations $operations) {}

    /** @throws ValidationException when the cart, time, promo or payment can't be accepted */
    public function handle(User $user, PlaceOrderRequest $request): Order
    {
        if ($user->blocked_at) {
            throw ValidationException::withMessages(['payment_method' => 'We can’t take online orders from this account. Please call us.']);
        }

        $fulfilment = $request->fulfilment();
        $timing = $request->timing();
        $payment = PaymentMethod::from($request->validated('payment_method'));
        // A new address is checked before the transaction: finding it on the map can take a moment.
        $address = $fulfilment === Fulfilment::Delivery ? $request->address() : null;
        $quote = $this->calculator->quote($user, $request->lines(), $fulfilment, $timing, $request->validated('promo_code'), $request->tipPercent(), $request->validated('reward'), $address);

        $errors = $quote['errors'];

        if ($quote['promoError']) {
            $errors['promo_code'] = $quote['promoError'];
        }

        if ($quote['rewardError']) {
            $errors['reward'] = $quote['rewardError'];
        }

        if ($quote['minimumProblem']) {
            $errors['minimum'] = $quote['minimumProblem'];
        }

        if ($quote['deliveryProblem']) {
            $errors['delivery_area'] = $quote['deliveryProblem'];
        }

        if ($quote['timeProblem']) {
            $errors['scheduled_minutes'] = $quote['timeProblem'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($user, $request, $fulfilment, $timing, $payment, $quote, $address) {
            $this->holdWindow($timing);
            $this->holdReward($user, $quote['reward']);

            $spot = $quote['deliverySpot'];

            // A saved address remembers where it is, so it's never looked up again.
            if ($address && $spot && $address->latitude === null) {
                $address->forceFill(['latitude' => $spot['lat'], 'longitude' => $spot['lng']]);
            }

            if ($address?->exists && $address->isDirty(['latitude', 'longitude'])) {
                $address->save();
            }

            if ($address && ! $address->exists && $request->boolean('save_address')) {
                $address->is_default = ! $user->addresses()->exists();
                $user->addresses()->save($address);
            }

            if ($user->phone !== $request->validated('phone')) {
                $user->forceFill(['phone' => $request->validated('phone')])->save();
            }

            $order = $user->orders()->create([
                'status' => $payment === PaymentMethod::Card ? OrderStatus::AwaitingPayment : OrderStatus::Received,
                'fulfilment' => $fulfilment,
                'scheduled_for' => $timing->scheduledFor?->utc(),
                'extra_minutes' => $timing->isAsap() ? OnlineOrdering::current()->extra_minutes : 0,
                'contact_name' => $user->name,
                'contact_phone' => $request->validated('phone'),
                'contact_email' => $user->email,
                'sms_updates' => $request->boolean('sms_updates'),
                'address' => $address?->snapshot(),
                'latitude' => $spot['lat'] ?? null,
                'longitude' => $spot['lng'] ?? null,
                'rider_note' => $fulfilment === Fulfilment::Delivery ? $request->validated('rider_note') : null,
                'payment_method' => $payment,
                'payment_status' => PaymentStatus::Unpaid,
                'promo_code_id' => $quote['promo']['id'] ?? null,
                'promo_code' => $quote['promo']['code'] ?? null,
                'reward_key' => $quote['reward']['key'] ?? null,
                'reward_name' => $quote['reward']['name'] ?? null,
                'reward_points' => $quote['reward']['points'] ?? 0,
                'reward_value' => $quote['rewardValue'],
                'subtotal' => $quote['subtotal'],
                'discount' => $quote['discount'],
                'delivery_fee' => $quote['deliveryFee'],
                'service_fee' => $quote['serviceFee'],
                'tax' => $quote['tax'],
                'tax_included' => $quote['taxIncluded'],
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

            $this->club->redeem($order);

            return $order->refresh();
        });
    }

    /** One order at a time per day, so two customers can't both take the last place in a window. */
    private function holdWindow(OrderTiming $timing): void
    {
        if ($timing->isAsap()) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('order-window:'.$timing->scheduledFor->toDateString())]);
        }

        if ($problem = $this->windows->problem($timing)) {
            throw ValidationException::withMessages(['scheduled_minutes' => $problem]);
        }
    }

    /**
     * Two orders at the same moment can't spend the same points or treat.
     *
     * @param  array{key: string, name: string, points: int, value: float}|null  $reward
     */
    private function holdReward(User $user, ?array $reward): void
    {
        if (! $reward) {
            return;
        }

        User::query()->whereKey($user->id)->lockForUpdate()->first();

        if ($this->club->find($user, $reward['key']) !== $reward) {
            throw ValidationException::withMessages(['reward' => 'That reward isn’t available any more.']);
        }
    }
}
