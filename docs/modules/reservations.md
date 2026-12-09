# Reservations

## What it is

Online table booking, card holds for bigger groups, and check-in on the day.

## The guest's steps

1. **Book a table** (`/reservations`): date, party size, time, seating preference, occasion,
   high chair, accessible table, notes. Times come from `/reservations/availability`.
2. Sign in to confirm (`POST /reservations`).
3. **Groups of 6 or more** (when Stripe is set up) save a card on the card step
   (`/reservations/{ref}/card`). Nothing is charged. The booking is *awaiting card* until then.
4. Confirmation email. The booking page (`/reservations/{ref}`) lets them cancel.

## Rules (Admin → Reservations, ability `reservations.manage`)

| Rule | Default |
|---|---|
| Online bookings | On |
| Book ahead | 14 days |
| Bookings close before the table time | 30 minutes |
| Time slots | Every 30 minutes, within sittings (Lunch 12:00–14:30, Dinner 17:00–21:30) |
| Table stays booked | 90 minutes (a sitting) |
| Tables | Set by type and count (2-seat, 4-seat, counter, patio, ...) |
| Guests arriving at the same time | Up to 60 |
| Largest online party | 8 (bigger groups call) |
| Card hold | From 6 guests |
| No-show fee | £10 per guest |
| Free cancellation | Until 2 hours before |
| Table held for late guests | 15 minutes |
| Blocked days | Date and reason |

**Availability** (`TableAvailability`): a time is full when the guests already sitting then
plus the new party would go over the restaurant's seats. Two guests can't take the last seats
at once (the booking is locked). A group that never finished the card step stops blocking
the table after 30 minutes.

## On the day

- **Staff → Today** (`reservations.check-in`): mark guests arrived, seated, finished or no-show.
- **Admin → Reservations**: the week's bookings, enquiries, and the no-show fee.
- **No-show fee** (`no-show-fees.charge`): charge the held card, or waive it (releases the card).
  The guest is emailed when charged. Claimed first so a double click can't charge twice.

**Statuses** (`ReservationStatus`): `awaiting_card`, `confirmed`, `arrived`, `seated`,
`completed`, `cancelled`, `no_show`.

## Key files

- `app/Http/Controllers/ReservationController.php`, `Staff/TodayController.php`
- `app/Reservations/BookingRules.php`, `TableAvailability.php`, `CardHold.php`, `NoShowPayments.php`
- `app/Filament/Pages/Reservations.php`
- `resources/js/pages/reservations/*`, `resources/js/pages/staff/today.tsx`
