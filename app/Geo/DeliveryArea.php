<?php

namespace App\Geo;

use App\Models\Address;
use App\Operations\Operations;
use App\Support\Money;

/**
 * Whether we deliver to an address, and what it costs. With distance bands set in
 * Hours & delivery, the address is found on the map: its distance from the restaurant
 * picks the band, and beyond the last band we don't deliver. When it can't be found,
 * or there are no bands, the postcode list decides as before.
 */
class DeliveryArea
{
    private const KM_PER_MILE = 1.609344;

    public function __construct(private Operations $operations, private Geocoder $geocoder) {}

    /**
     * The fee is null when the flat delivery fee applies. The spot is where the address is on
     * the map, once the restaurant's pin is set; a saved address remembers it, so it's found once.
     *
     * @return array{problem: string|null, fee: float|null, distance: string|null, spot: array{lat: float, lng: float}|null}
     */
    public function check(Address $address): array
    {
        $bands = $this->operations->bands();
        $pin = $this->operations->pin();
        $spot = null;

        if ($pin) {
            $spot = $address->latitude !== null && $address->longitude !== null
                ? ['lat' => (float) $address->latitude, 'lng' => (float) $address->longitude]
                : $this->geocoder->find($address->line1.', '.$address->city.' '.$address->postcode, $pin);
        }

        if ($bands !== [] && $pin) {
            if ($spot) {
                // By road, roughly: the straight line times the road factor.
                $distance = Geocoder::km($pin, $spot) * $this->operations->roadFactor() / ($this->operations->unit() === 'mi' ? self::KM_PER_MILE : 1);
                $band = collect($bands)->first(fn (array $b) => $distance <= $b['upto']);

                return [
                    'problem' => $band ? null : "Sorry, {$address->line1} is about ".$this->distance($distance).' away. We deliver up to '.$this->distance(end($bands)['upto']).' from the restaurant. You can choose pickup instead.',
                    'fee' => $band['fee'] ?? null,
                    'distance' => $this->distance($distance),
                    'spot' => $spot,
                ];
            }
        }

        return [
            'problem' => $this->operations->deliversTo($address->postcode) ? null : "Sorry, we don’t deliver to {$address->postcode} yet. You can choose pickup instead.",
            // Not found on the map: the farthest band's fee, so nobody pays less than they should.
            'fee' => $bands !== [] && $pin ? max(array_column($bands, 'fee')) : null,
            'distance' => null,
            'spot' => $spot,
        ];
    }

    /** "2.4 mi", "10 km". */
    public function distance(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 1), '0'), '.').' '.$this->operations->unit();
    }

    /** "We deliver up to 10 mi from the restaurant, for $2.99 to $6.99 depending on distance." or null without bands. */
    public function summary(): ?string
    {
        $bands = $this->operations->bands();

        if ($bands === [] || ! $this->operations->pin()) {
            return null;
        }

        $fees = array_column($bands, 'fee');
        $cost = min($fees) === max($fees)
            ? ' for '.Money::format(min($fees))
            : ', for '.Money::format(min($fees)).' to '.Money::format(max($fees)).' depending on distance';

        return 'We deliver up to '.$this->distance(end($bands)['upto']).' from the restaurant'.$cost.'.';
    }
}
