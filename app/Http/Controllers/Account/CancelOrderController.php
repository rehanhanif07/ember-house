<?php

namespace App\Http\Controllers\Account;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Orders\CancelOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/** Customers can cancel a scheduled order until the free-cancellation cut-off. Card orders are refunded. */
class CancelOrderController extends Controller
{
    public function __invoke(Order $order, CancelOrder $cancel): RedirectResponse
    {
        Gate::authorize('rate', $order); // the customer's own order

        $cutOff = now()->addHours((int) config('ember.ordering.free_cancel_hours'));

        if ($order->scheduled_for === null || $order->status !== OrderStatus::Received || $order->scheduled_for->lte($cutOff)) {
            return back()->withErrors(['order' => 'This order can no longer be cancelled online. Please call us.']);
        }

        try {
            $cancel->handle($order, Order::CANCELLED_BY_CUSTOMER);
        } catch (RuntimeException) {
            return back()->withErrors(['order' => 'We couldn’t refund this order online. Please call us.']);
        }

        return back();
    }
}
