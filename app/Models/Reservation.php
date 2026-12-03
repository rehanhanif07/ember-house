<?php

namespace App\Models;

use App\Enums\Occasion;
use App\Enums\ReservationStatus;
use App\Enums\Seating;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $reference
 * @property int $user_id
 * @property int $party_size
 * @property Carbon $starts_at
 * @property ReservationStatus $status
 * @property Seating $seating
 * @property Occasion|null $occasion
 * @property bool $high_chair
 * @property bool $accessible
 * @property string|null $notes
 * @property string $contact_name
 * @property string $contact_phone
 * @property string $contact_email
 * @property string $card_hold none|pending|held|released
 * @property string|null $stripe_setup_intent
 * @property string|null $stripe_payment_method
 * @property string|null $card_label
 * @property string $no_show_fee
 * @property Carbon|null $no_show_charged_at
 * @property string|null $no_show_charge_id
 * @property Carbon|null $seated_at
 * @property Carbon|null $cancelled_at
 */
#[Fillable([
    'user_id', 'party_size', 'starts_at', 'status', 'seating', 'occasion', 'high_chair', 'accessible', 'notes',
    'contact_name', 'contact_phone', 'contact_email', 'card_hold', 'stripe_setup_intent', 'stripe_payment_method',
    'card_label', 'no_show_fee', 'no_show_charged_at', 'no_show_charge_id', 'seated_at', 'cancelled_at',
])]
class Reservation extends Model
{
    protected static function booted(): void
    {
        static::created(function (Reservation $reservation) {
            $reservation->forceFill(['reference' => 'R-'.(2000 + $reservation->id)])->saveQuietly();
        });
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'status' => ReservationStatus::class,
            'seating' => Seating::class,
            'occasion' => Occasion::class,
            'high_chair' => 'boolean',
            'accessible' => 'boolean',
            'party_size' => 'integer',
            'no_show_fee' => 'decimal:2',
            'no_show_charged_at' => 'datetime',
            'seated_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The table time in the restaurant's time zone. */
    public function localStart(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->starts_at)->setTimezone(config('ember.timezone'));
    }

    /**
     * Move the booking one step on. Returns false when that step isn't allowed from
     * here, for example because another tablet already moved it.
     */
    public function moveTo(ReservationStatus $status): bool
    {
        $allowed = match ($this->status) {
            ReservationStatus::Confirmed => [ReservationStatus::Arrived, ReservationStatus::Seated, ReservationStatus::NoShow],
            ReservationStatus::Arrived => [ReservationStatus::Seated],
            ReservationStatus::Seated => [ReservationStatus::Completed],
            default => [],
        };

        if (! in_array($status, $allowed, true) || ($status === ReservationStatus::NoShow && $this->starts_at->isFuture())) {
            return false;
        }

        $this->status = $status;

        if ($status === ReservationStatus::Seated) {
            $this->seated_at = now();
        }

        return $this->save();
    }

    public function isUpcoming(): bool
    {
        return in_array($this->status, [ReservationStatus::Confirmed, ReservationStatus::AwaitingCard], true)
            && $this->starts_at->isFuture();
    }

    /** Not finished, missed or cancelled yet. */
    public function isActive(): bool
    {
        return in_array($this->status, [ReservationStatus::Confirmed, ReservationStatus::Arrived, ReservationStatus::Seated], true);
    }

    /** Guests can cancel any time before the table; a card hold is released either way. */
    public function canBeCancelledByGuest(): bool
    {
        return $this->isUpcoming();
    }

    public function hasCardHold(): bool
    {
        return $this->card_hold === 'held' && $this->stripe_payment_method !== null;
    }

    public function canChargeNoShowFee(): bool
    {
        return $this->status === ReservationStatus::NoShow && $this->hasCardHold() && $this->no_show_charged_at === null;
    }

    public function noShowFeeTotal(): float
    {
        return round((float) $this->no_show_fee * $this->party_size, 2);
    }
}
