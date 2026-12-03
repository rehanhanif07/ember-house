<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Loyalty\EmberClub;
use App\Models\LoyaltySettings;
use App\Models\Order;
use App\Models\User;
use App\Notifications\ClubMessage;
use App\Support\Payments;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Safe to run more than once a day. */
#[Signature('ember:loyalty-daily')]
#[Description('Ember Club: birthday emails, expiring points, and points stuck on unpaid orders')]
class LoyaltyDaily extends Command
{
    private const NOTICE_DAYS = 30;

    public function handle(EmberClub $club): int
    {
        $this->releaseUnpaidRewards();

        $settings = LoyaltySettings::current();

        if ($settings->is_on) {
            $this->birthdays($club, $settings);

            if ($settings->expiry_months > 0) {
                $this->expirePoints($settings->expiry_months);
            }
        }

        return self::SUCCESS;
    }

    /** Card orders nobody paid for within a day are cancelled, which gives the reward back. */
    private function releaseUnpaidRewards(): void
    {
        Order::query()
            ->where('status', OrderStatus::AwaitingPayment->value)
            ->whereNotNull('reward_key')
            ->where('created_at', '<', now()->subDay())
            ->with('user')
            ->eachById(function (Order $order) {
                try {
                    if ($order->stripe_payment_intent) {
                        // Without Stripe we can't be sure nobody pays later, so leave it.
                        if (! Payments::cardEnabled()) {
                            return;
                        }

                        User::stripe()->paymentIntents->cancel($order->stripe_payment_intent);
                    }

                    $order->moveTo(OrderStatus::Cancelled);
                } catch (Throwable $e) {
                    report($e);
                }
            });
    }

    private function birthdays(EmberClub $club, LoyaltySettings $settings): void
    {
        $treat = $settings->treat();

        if (! $treat) {
            return;
        }

        $today = CarbonImmutable::now(config('ember.timezone'));
        $days = [$today->format('m-d')];

        if ($today->format('m-d') === '02-28' && ! $today->isLeapYear()) {
            $days[] = '02-29';
        }

        User::query()->customers()->whereNull('blocked_at')->whereNotNull('email_verified_at')->whereIn('birthday', $days)
            ->eachById(function (User $user) use ($club, $today, $treat) {
                if (! $club->birthdayStart($user) || ! Cache::add("birthday-email:{$user->id}:{$today->year}", true, now()->addDays(2))) {
                    return;
                }

                $user->notify(new ClubMessage('Happy birthday from Ember House', [
                    'Happy birthday! Here’s a treat from us: '.lcfirst($treat['name']).'.',
                    $treat['value'] === null
                        ? 'It’s automatic on every order you place today.'
                        : 'Choose it at checkout. It’s good for '.EmberClub::TREAT_DAYS.' days.',
                ]));
            });
    }

    /** Points go only after an email that gave 30 days’ notice, and any order in between keeps them. */
    private function expirePoints(int $months): void
    {
        User::query()->customers()->whereHas('pointsEntries')->eachById(function (User $user) use ($months) {
            $balance = $user->pointsBalance();

            if ($balance <= 0) {
                return;
            }

            $active = collect([
                $user->orders()->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::AwaitingPayment->value])->max('placed_at'),
                $user->pointsEntries()->where('points', '>', 0)->max('created_at'),
            ])->filter()->map(fn (string $at) => CarbonImmutable::parse($at))->max();

            $expires = $active->addMonthsNoOverflow($months);
            $noticed = $user->points_notice_at?->gt($active) ? $user->points_notice_at : null;

            if (! $noticed && $expires->lte(now()->addDays(self::NOTICE_DAYS))) {
                $date = now()->addDays(self::NOTICE_DAYS)->setTimezone(config('ember.timezone'))->format('F j');
                $user->notify(new ClubMessage("Your {$balance} points expire on {$date}", [
                    "You have {$balance} Ember Club points. They expire on {$date} because it’s been a while since your last order.",
                    'Any order before then keeps them.',
                ]));
                $user->forceFill(['points_notice_at' => now()])->save();
            } elseif ($noticed && $expires->isPast() && $noticed->lte(now()->subDays(self::NOTICE_DAYS))) {
                $user->pointsEntries()->create(['kind' => 'expire', 'points' => -$balance, 'reason' => "Expired after {$months} months without an order"]);
            }
        });
    }
}
