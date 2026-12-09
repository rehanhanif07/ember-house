<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Ability;
use App\Enums\DishStatus;
use App\Enums\OnlineStatus;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Dish;
use App\Models\OnlineOrdering;
use App\Models\Order;
use App\Models\OrderWindow;
use App\Models\User;
use App\Ordering\OrderWindows;
use App\Support\StaffToday;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu & slots: sold-out dishes (all floor and kitchen roles), plus the online
 * ordering status, rider shifts and today's time slots (whoever manages orders).
 */
class AvailabilityController extends Controller
{
    public function __invoke(Request $request, OrderWindows $windows): Response
    {
        $canManageOrders = $request->user()->can(Ability::OrdersManage->value);

        return Inertia::render('staff/availability', [
            'today' => StaffToday::get(),
            'canManageOrders' => $canManageOrders,
            'extraChoices' => OnlineOrdering::EXTRA_CHOICES,
            'menu' => Category::query()
                ->ordered()
                ->with(['dishes' => fn ($query) => $query->onMenu()])
                ->get()
                ->filter(fn (Category $c) => $c->dishes->isNotEmpty())
                ->values()
                ->map(fn (Category $c) => [
                    'name' => $c->name,
                    'dishes' => $c->dishes->map(fn (Dish $d) => [
                        'id' => $d->id,
                        'name' => $d->name,
                        'available' => $d->status === DishStatus::Available,
                    ]),
                ]),
            'riders' => $canManageOrders ? $this->riders() : [],
            'windowMinutes' => OrderWindows::length(),
            'slots' => $canManageOrders ? $this->slots($windows) : [],
        ]);
    }

    public function dish(Request $request, Dish $dish): RedirectResponse
    {
        $data = $request->validate(['available' => ['required', 'boolean']]);

        // Hidden dishes belong to the menu editors; this switch never reveals one.
        if ($dish->status !== DishStatus::Hidden) {
            $dish->update(['status' => $data['available'] ? DishStatus::Available : DishStatus::SoldOut]);
        }

        return back();
    }

    public function online(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required_without:extra_minutes', Rule::enum(OnlineStatus::class)],
            'extra_minutes' => ['required_without:status', 'integer', Rule::in(OnlineOrdering::EXTRA_CHOICES)],
        ]);

        $online = OnlineOrdering::current();

        isset($data['status'])
            ? $online->switchTo(OnlineStatus::from($data['status']))
            : $online->setExtraMinutes((int) $data['extra_minutes']);

        return back();
    }

    public function rider(Request $request, User $rider): RedirectResponse
    {
        abort_unless($rider->hasRole('rider') && ! $rider->rider_paused, 404);

        $data = $request->validate(['on_shift' => ['required', 'boolean']]);

        if (! $data['on_shift'] && $this->ordersOut()->has($rider->id)) {
            return back()->withErrors(['board' => "{$rider->name} is out on a delivery. Switch them off when they’re back."]);
        }

        $rider->forceFill(['on_shift' => $data['on_shift']])->save();

        return back();
    }

    /** Change one of today's windows: its order limit, or pause and reopen it. */
    public function slot(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'minutes' => ['required', 'integer', 'min:0', 'max:1439', 'multiple_of:'.OrderWindows::length()],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'paused' => ['sometimes', 'boolean'],
        ]);

        $window = OrderWindow::query()->firstOrNew([
            'date' => CarbonImmutable::now(config('ember.timezone'))->toDateString(),
            'minutes' => $data['minutes'],
        ]);

        if (isset($data['limit'])) {
            $window->order_limit = (int) $data['limit'];
        }

        if (isset($data['paused'])) {
            $window->is_paused = (bool) $data['paused'];
        }

        $window->save();

        return back();
    }

    /** @return array<int, array<string, mixed>> */
    private function slots(OrderWindows $windows): array
    {
        $now = CarbonImmutable::now(config('ember.timezone'));
        $minute = $now->hour * 60 + $now->minute;

        return collect($windows->between($now, 1)[$now->toDateString()] ?? [])
            ->map(fn (array $w, int $start) => ['minutes' => $start, ...$w])
            ->filter(fn (array $w) => $minute < $w['minutes'] + OrderWindows::length())
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function riders(): array
    {
        $out = $this->ordersOut();
        // Deliveries finished today, for the line under each rider.
        $done = Order::query()
            ->where('status', OrderStatus::Completed->value)
            ->whereNotNull('rider_id')
            ->where('completed_at', '>=', now(config('ember.timezone'))->startOfDay()->utc())
            ->selectRaw('rider_id, count(*) as total')
            ->groupBy('rider_id')
            ->pluck('total', 'rider_id');

        return User::role('rider')->where('rider_paused', false)->orderBy('name')->get()->map(fn (User $r) => [
            'id' => $r->id,
            'name' => $r->name,
            'phone' => $r->phone,
            'onShift' => $r->on_shift,
            'out' => $out->get($r->id),
            'today' => (int) $done->get($r->id, 0),
        ])->all();
    }

    /** @return Collection<int, string> rider id → order number */
    private function ordersOut(): Collection
    {
        return Order::query()
            ->where('status', OrderStatus::OutForDelivery->value)
            ->whereNotNull('rider_id')
            ->pluck('number', 'rider_id');
    }
}
