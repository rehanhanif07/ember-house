<?php

namespace App\Checkout;

use Carbon\CarbonImmutable;

/**
 * When the customer wants their food: as soon as possible, or a scheduled slot.
 * All times are in the restaurant's time zone.
 */
final class OrderTiming
{
    private function __construct(
        /** The scheduled slot start, or null for ASAP. */
        public readonly ?CarbonImmutable $scheduledFor,
        /** The moment the menu is matched against (serving windows, lunch-only dishes). */
        public readonly CarbonImmutable $menuMoment,
    ) {}

    public static function asap(?CarbonImmutable $now = null): self
    {
        $now ??= self::now();
        $opens = self::at($now, self::minutes(config('ember.ordering.opens')));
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
     * @param  bool  $largeOrder  big orders need a day's notice
     */
    public function problem(bool $largeOrder, ?CarbonImmutable $now = null): ?string
    {
        $now ??= self::now();
        $o = config('ember.ordering');
        $opens = self::minutes($o['opens']);
        $last = self::minutes($o['last_order']);
        $leadHours = (int) config('ember.checkout.large_order_lead_hours');

        if ($this->isAsap()) {
            if ($largeOrder) {
                return "Orders this size need {$leadHours} hours’ notice. Please schedule it.";
            }

            $earliest = $now->hour * 60 + $now->minute + (int) $o['asap_lead_minutes'];

            return $earliest > $last + (int) $o['slot_minutes']
                ? 'We’ve stopped taking orders for today. Please schedule one for later.'
                : null;
        }

        $slot = $this->scheduledFor;
        $minute = $slot->hour * 60 + $slot->minute;

        if ($minute < $opens || $minute > $last || $minute % (int) $o['slot_minutes'] !== 0) {
            return 'Please choose one of the time windows shown.';
        }

        if ($slot->gt($now->startOfDay()->addDays((int) $o['schedule_days']))) {
            return "You can schedule up to {$o['schedule_days']} days ahead.";
        }

        $lead = $largeOrder ? $leadHours * 60 : (int) $o['schedule_lead_minutes'];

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

    private static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [1 => 0]);

        return $h * 60 + $m;
    }
}
