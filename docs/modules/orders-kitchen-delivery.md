# Orders board, kitchen and delivery

## What it is

The staff screens that take an order from "New" to "Delivered" or "Collected", and the rider's
phone page. All of them update live through Reverb.

## Screens

| Screen | URL | Who (ability) | What it shows |
|---|---|---|---|
| **Orders board** | `/staff/orders` | `orders.manage` | New, preparing, ready, out for delivery. Accept with a prep time, reject, undo, mark ready, assign a rider, complete. |
| **Kitchen display** | `/staff/kitchen` | `kitchen.view` | Tickets on the fire, what's coming up, an "all day" count of everything still to cook, allergy alerts. Start and bump tickets. |
| **Menu & slots** | `/staff/availability` | `menu.sold-out`; slots, online status and riders need `orders.manage` | Sold out today, online status (open, busy, paused), today's slot limits, riders on shift |
| **Today** | `/staff/today` | `orders.manage` and `reservations.check-in` | Scheduled orders with their cooking times; today's bookings with check-in |
| **Print** | `/staff/orders/{order}/print/{kind}` | `kitchen.view` (receipts also `orders.manage`) | Customer receipt or kitchen ticket |
| **Rider page** | `/r/{token}` | Rider's personal link | Deliveries they're carrying, customer phone, map and directions, cash to collect, "Delivered" |

## Orders board rules

- **Accept**: choose a prep time (15, 20, 30 or 45 minutes). The order moves to *preparing*
  and the customer's tracking page shows the expected time.
- **Undo**: within 2 minutes of accepting, back to *New*; the customer isn't told.
- **Reject**: reasons "Kitchen too busy", "Item sold out", "Closing soon". Same as cancelling:
  card payments are refunded and the customer gets an email.
- **Scheduled orders** join *New* 45 minutes before they're due.
- **Large orders** (£150+ or 15+ items) are marked and given more cooking time (40 instead of 25 minutes).
- **Allergy alert**: the customer's saved allergy note, plus any dish note mentioning an allergy.
- **Ready**: pickup customers are emailed "ready to collect".
- **Rider** (`deliveries.assign`): pick a rider on shift; the order goes *out for delivery*
  and the customer is emailed.
- **Complete**: collected at the counter, or delivered (the rider can also do this from their link).

## Riders

- Riders are team members with the Rider role. They **don't sign in**.
- Admin → Team gives each rider a **phone link** (`/r/{token}`). Resetting it stops the old link.
- Staff mark riders on or off shift and paused on Menu & slots.
- The tracking page estimates the rider's progress from when they left (there's no GPS tracking).

## Key files

- `app/Http/Controllers/Staff/OrdersBoardController.php`, `KitchenController.php`,
  `AvailabilityController.php`, `TodayController.php`, `PrintOrderController.php`
- `app/Http/Controllers/RiderController.php`
- `app/Models/OnlineOrdering.php`, `app/Ordering/OrderWindows.php`
- `resources/js/pages/staff/*`, `resources/js/pages/rider.tsx`
- `resources/views/print/order.blade.php`
