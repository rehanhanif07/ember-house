<?php

namespace App\Checkout;

use App\Enums\Fulfilment;
use App\Operations\Operations;
use Carbon\CarbonImmutable;

/**
 * When the customer wants their food: as soon as possible, or a scheduled slot.
 * All times are in the restaurant's time zone.
 */
final class OrderTiming
{
    /** ASAP orders are still taken when they'd be ready this long after the last order time. */
    private const ASAP_GRACE_MINUTES = 15;

    private function __construct(
        /** The scheduled slot start, or null for ASAP. */
        public readonly ?CarbonImmutable $scheduledFor,
        /** The moment the menu is matched against (serving windows, lunch-only dishes). */
        public readonly CarbonImmutable $menuMoment,
    ) {}

    public static function asap(?CarbonImmutable $now = null): self
    {
        $now ??= self::now();
        $day = app(Operations::class)->orderingOn($now);
        $opens = self::at($now, $day['opens'] ?? 0);
        $moment = $now->addMinutes((int) config('ember.ordering.asap_lead_minutes'));

        return new self(null, $moment->lt($opens) ? $opens : $moment);
    }

    public static function scheduled(string $date, int $minutes): self
    {
        $slot = CarbonImmutable::createFromFormat('Y-m-d', $date, config('ember.timezone'))->startOfDay()->addMinutes($minutes);

        return new self($slot, $slot);
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('ember.timezone'));
    }

    public function isAsap(): bool
    {
        return $this->scheduledFor === null;
    }

    /**
     * Why this time can't be used, or null when it can.
     *
     * @param  bool  $largeOrder  big orders need more notice
     */
    public function problem(bool $largeOrder, Fulfilment $fulfilment, ?CarbonImmutable $now = null): ?string
    {
        $now ??= self::now();
        $operations = app(Operations::class);
        $leadHours = (int) $operations->get('large_hours');
        $day = $operations->orderingOn($this->scheduledFor ?? $now);

        if ($this->isAsap()) {
            if ($largeOrder) {
                return "Orders this size need {$leadHours} hours’ notice. Please schedule it.";
            }

            if (! $day) {
                return 'We’re not taking orders today. Please schedule one for another day.';
            }

            $minute = $now->hour * 60 + $now->minute;

            if ($minute < $day['opens']) {
                return 'We open at '.self::at($now, $day['opens'])->format('g:i a').'. Please schedule your order for a time after that.';
            }

            return $minute + (int) config('ember.ordering.asap_lead_minutes') > $day['last'] + self::ASAP_GRACE_MINUTES
                ? 'We’ve stopped taking orders for today. Please schedule one for later.'
                : null;
        }

        $slot = $this->scheduledFor;
        $minute = $slot->hour * 60 + $slot->minute;
        $ahead = (int) config('ember.ordering.schedule_days');

        if (! $day || $minute < $day['opens'] || $minute > $day['last'] || $minute % $operations->slotMinutes($fulfilment) !== 0) {
            return 'Please choose one of the time windows shown.';
        }

        // The whole of the last day counts: checkout offers it.
        if ($slot->gte($now->startOfDay()->addDays($ahead + 1))) {
            return "You can schedule up to {$ahead} days ahead.";
        }

        $lead = $largeOrder ? $leadHours * 60 : (int) $operations->get('notice');

        if ($slot->lt($now->addMinutes($lead))) {
            return $largeOrder
                ? "Orders this size need {$leadHours} hours’ notice. Please pick a later time."
                : 'That time is too soon. Please pick a later window.';
        }

        return null;
    }

    private static function at(CarbonImmutable $day, int $minutes): CarbonImmutable
    {
        return $day->startOfDay()->addMinutes($minutes);
    }
}
