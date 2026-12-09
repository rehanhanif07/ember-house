<?php

namespace App\Http\Controllers\Account;

use App\Checkout\CartPricer;
use App\Checkout\OrderTiming;
use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Geo\MapSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use App\Loyalty\EmberClub;
use App\Models\Address;
use App\Models\Dish;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Reservation;
use App\Models\User;
use App\Operations\Operations;
use App\Payments\SavedCards;
use App\Support\Payments;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

class AccountController extends Controller
{
    private const PAST_ORDERS = 20;

    public const TABS = ['overview', 'orders', 'bookings', 'favorites', 'addresses', 'payments', 'profile'];

    public function __invoke(TwoFactorAuthenticationRequest $request, CartPricer $pricer, EmberClub $club, SavedCards $cards): Response
    {
        /** @var User $user */
        $user = $request->user();
        $tz = config('ember.timezone');
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'overview';
        $cardsOn = Payments::cardEnabled();
        $twoFactor = Features::canManageTwoFactorAuthentication();

        // A setup that was started but never confirmed is cleared, as Fortify expects.
        if ($twoFactor && $tab === 'profile') {
            $request->ensureStateIsValid();
        }

        if ($tab === 'payments' && ! $cardsOn) {
            $tab = 'overview';
        }

        $orders = $user->orders()
            ->where('status', '!=', OrderStatus::AwaitingPayment->value)
            ->with('items.dish')
            ->latest('placed_at')
            ->limit(self::PAST_ORDERS + 10)
            ->get();

        $isLive = fn (Order $o) => in_array($o->status, [OrderStatus::Received, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::OutForDelivery], true);
        $isUpcoming = fn (Order $o) => $o->scheduled_for?->isFuture() && $o->status === OrderStatus::Received;
        $past = $orders->reject($isUpcoming)->take(self::PAST_ORDERS)->values();
        // Every dish in those orders, loaded once for all the "Order again" checks (not once per order).
        $reorderDishes = $pricer->dishes($past->flatMap->items->pluck('dish_id')->filter()->all());

        $reservations = $user->reservations()->orderBy('starts_at')->get();

        return Inertia::render('account', [
            'tab' => $tab,
            'profile' => [
                'name' => $user->name,
                'firstName' => str($user->name)->before(' ')->value(),
                'lastName' => str($user->name)->contains(' ') ? str($user->name)->after(' ')->value() : '',
                'email' => $user->email,
                'phone' => $user->phone,
                'memberSince' => $user->created_at?->format('Y'),
                'birthday' => $user->birthday,
                'emailVerified' => $user->email_verified_at !== null,
            ],
            'club' => $club->card($user),
            'liveOrder' => ($live = $orders->first(fn (Order $o) => $isLive($o) && ! $isUpcoming($o))) ? $this->order($live, $tz) : null,
            'upcomingOrders' => $orders->filter($isUpcoming)->sortBy('scheduled_for')->values()->map(fn (Order $o) => $this->order($o, $tz)),
            'pastOrders' => $past->map(fn (Order $o) => [
                ...$this->order($o, $tz),
                'reorder' => $this->reorderLines($o, $pricer, $reorderDishes),
            ]),
            'orderCount' => $user->orders()->where('status', '!=', OrderStatus::AwaitingPayment->value)->count(),
            'bookings' => [
                'upcoming' => $reservations->filter(fn (Reservation $r) => $r->isUpcoming())->values()->map(fn (Reservation $r) => $this->booking($r)),
                'past' => $reservations->reject(fn (Reservation $r) => $r->isUpcoming())->sortByDesc('starts_at')->take(10)->values()->map(fn (Reservation $r) => $this->booking($r)),
            ],
            'favorites' => $user->favouriteDishes()->with('category')->get()->map(fn (Dish $d) => [
                'slug' => $d->slug,
                'name' => $d->name,
                'price' => (float) $d->price,
                'image' => $d->image_url,
                'available' => $d->status->value === 'available' && $d->category->is_visible,
            ]),
            'addresses' => $user->addresses()->orderByDesc('is_default')->latest()->get()->map(fn (Address $a) => [
                'id' => $a->id,
                'label' => $a->label,
                'line1' => $a->line1,
                'line2' => $a->line2,
                'city' => $a->city,
                'postcode' => $a->postcode,
                'instructions' => $a->instructions,
                'isDefault' => $a->is_default,
            ]),
            'freeCancelHours' => (int) config('ember.ordering.free_cancel_hours'),
            'cardsEnabled' => $cardsOn,
            'map' => $tab === 'addresses' ? MapSettings::forPage(app(Operations::class)) : null,
            'security' => [
                'passwordRules' => Password::defaults()->toPasswordRulesString(),
                'passwordSaved' => $request->session()->get('status') === 'password-updated',
                'twoFactor' => $twoFactor,
                'twoFactorEnabled' => $twoFactor && $user->hasEnabledTwoFactorAuthentication(),
                'requiresConfirmation' => $twoFactor && Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm'),
                // Two-factor changes need the password typed in the last few hours.
                'unlocked' => time() - (int) $request->session()->get('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800),
            ],
            // From our own copy, so the overview doesn't wait for Stripe.
            'defaultCard' => $cardsOn && $user->pm_type ? SavedCards::brand($user->pm_type).' •••• '.$user->pm_last_four : null,
            // Asked from Stripe only on the Payment methods tab.
            'cards' => $tab === 'payments' ? rescue(fn () => $cards->list($user), null) : [],
        ]);
    }

    /** @return array<string, mixed> */
    private function order(Order $order, string $tz): array
    {
        $when = $order->scheduled_for ?? $order->placed_at ?? $order->created_at;

        return [
            'number' => $order->number,
            'status' => $order->status->value,
            'statusLabel' => $order->status->label(),
            'fulfilment' => $order->fulfilment->label(),
            'date' => $when?->setTimezone($tz)->format('D M j · g:i a'),
            'total' => (float) $order->total,
            'itemCount' => $order->itemCount(),
            'summary' => $order->items->map(fn (OrderItem $i) => $i->quantity.' × '.$i->name)->join(', '),
            'image' => $order->items->first()?->dish?->image_url,
            'items' => $order->items->map(fn (OrderItem $i) => [
                'name' => $i->name,
                'quantity' => $i->quantity,
                'choices' => $i->choiceSummary(),
                'lineTotal' => (float) $i->line_total,
            ]),
            'canCancel' => $order->scheduled_for !== null
                && $order->status === OrderStatus::Received
                && $order->scheduled_for->gt(now()->addHours((int) config('ember.ordering.free_cancel_hours'))),
        ];
    }

    /**
     * Cart lines to order this again at today's prices, or null when something
     * in it can't be ordered right now (sold out, off the menu, options changed).
     *
     * @param  Collection<int, \App\Models\Dish>  $dishes  from CartPricer::dishes()
     * @return array<int, array<string, mixed>>|null
     */
    private function reorderLines(Order $order, CartPricer $pricer, Collection $dishes): ?array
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

        $priced = $pricer->price($lines, OrderTiming::asap()->menuMoment, $dishes);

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

    /** @return array<string, mixed> */
    private function booking(Reservation $r): array
    {
        return [
            'reference' => $r->reference,
            'when' => $r->localStart()->format('D M j · g:i a'),
            'partySize' => $r->party_size,
            'status' => $r->status->value,
            'statusLabel' => $r->status === ReservationStatus::Confirmed ? 'Confirmed' : $r->status->label(),
            'seating' => $r->seating->label(),
        ];
    }
}
