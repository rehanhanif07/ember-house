# Emails and live updates

## Emails (`app/Notifications`)

| Email | Sent when | To |
|---|---|---|
| `OrderConfirmed` | Order received (cash at once; card once paid) | Customer |
| `OrderUpdate` | Ready to collect (pickup), out for delivery, cancelled | Customer |
| `OrderRefunded` | A refund is issued | Customer |
| `ReservationConfirmed` | Booking confirmed (after the card step for groups) | Guest |
| `NoShowFeeCharged` | No-show fee charged to the held card | Guest |
| `ClubMessage` | Birthday treat, points about to expire | Customer |
| `TeamInvitation` | A team member is invited | New team member |
| Fortify emails | Verify email, reset password | Anyone |

- Each order update is sent once per status (so a repeated change doesn't send twice).
- Email problems never stop the order or refund itself.
- Order emails show the totals and, with VAT included, "Includes £x VAT" under the total.

## Live updates (Laravel Reverb)

| Channel | Who listens | Updated when |
|---|---|---|
| `orders` | Staff screens (orders board, kitchen, Today) | Any order is created (or paid) or changes status |
| `order.{number}` | That order's customer, on the tracking page | Their order changes |
| `App.Models.User.{id}` | The signed-in user | Reserved for personal notices |

The event (`OrderChanged`) carries only the order number; each screen reloads its own data, so
it can never show something the viewer isn't allowed to see.

## Planned: push notifications

Web push for staff (new orders) and riders (assigned deliveries) through **FCM**, built so a
future customer mobile app can use the same setup. Not built yet.
