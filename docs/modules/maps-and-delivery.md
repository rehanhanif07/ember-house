# Maps and delivery areas

## Parts

| Class | Job |
|---|---|
| `App\Geo\Geocoder` | Address → map position (`find`), position → address (`reverse`), address suggestions as you type (`suggest`). Uses **Geoapify** when `GEOAPIFY_KEY` is set, otherwise **Nominatim** (limited to 1 request a second). Searches stay in `RESTAURANT_COUNTRY`; names come back in English. Answers are cached 30 days (suggestions 7). |
| `App\Geo\DeliveryArea` | Is this address in the area, and what's the fee? Returns the problem (if any), fee, distance and position. |
| `App\Geo\MapSettings` | What the maps need: restaurant position, map tiles and credit, whether a pin is required, whether suggestions are on. |
| `App\Http\Controllers\GeoController` | `/geo/suggest` and `/geo/reverse` for the browser (signed in, rate-limited) |

## Delivery area: two ways

1. **Distance bands** (needs the restaurant pin): e.g. up to 2 miles £1.99, up to 4 miles £2.99.
   Distance is the straight line × the **road factor** (1.3 by default). Beyond the last band,
   no delivery.
2. **Postcode list**: whole postcodes or, in the UK, areas like `SE1`. Used when there are no
   bands, or as a fallback when an address can't be placed on the map.

Empty list and no bands = deliver anywhere, flat fee.

## Pins

- **Pin required** (on by default once the restaurant pin is set): new delivery addresses must
  be placed on the map at checkout or in Account → Addresses. "Use my current location", a
  click, or dragging the pin fills in the address.
- A saved address remembers its position, so it's never looked up again.
- Riders get directions to the pin, not to the typed text.

## Restaurant pin

Set in **Admin → Restaurant details** (click the map, drag the pin, or "Find this address on
the map") or in **Admin → Hours & delivery**, where the delivery bands are drawn as rings.

## Key files

- `app/Geo/*`, `app/Http/Controllers/GeoController.php`
- `resources/js/components/site/location-picker.tsx`, `address-suggest.tsx`, `restaurant-map.tsx`
- `resources/js/admin-map.ts` (admin maps)
