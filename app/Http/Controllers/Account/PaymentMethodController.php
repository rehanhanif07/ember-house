<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Payments\SavedCards;
use App\Support\Payments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** Account → Payment methods: choose the default card, or remove one. Cards are saved when paying. */
class PaymentMethodController extends Controller
{
    public function makeDefault(Request $request, string $card, SavedCards $cards): RedirectResponse
    {
        return $this->attempt(fn () => $cards->makeDefault($request->user(), $card), 'That card is now your default.');
    }

    public function destroy(Request $request, string $card, SavedCards $cards): RedirectResponse
    {
        return $this->attempt(fn () => $cards->remove($request->user(), $card), 'Card removed.');
    }

    private function attempt(callable $change, string $done): RedirectResponse
    {
        abort_unless(Payments::cardEnabled(), 404);

        try {
            $change();
        } catch (HttpException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['cards' => 'We couldn’t reach our payment provider. Please try again in a minute.']);
        }

        return back()->with('status', $done);
    }
}
