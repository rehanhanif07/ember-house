# Ember Club and promo codes

## Ember Club (Admin → Ember Club, ability `loyalty.manage`)

| Setting | Default |
|---|---|
| Club on | Yes |
| Points per £1 | 1 |
| Points on food only (not fees, tax or tips) | Yes |
| Welcome points | 50, once, when the email address is verified |
| Points expire after | 12 months without an order (30 days' notice by email) |
| Birthday treat | Free dessert, free drink, double points for the day, or a fixed amount off |
| Rewards | A list of "X points = £Y off" |

**How points move**

| Event | Points |
|---|---|
| Order **completed** | Earned on what was paid for food, after promos and rewards |
| Order **placed** with a reward | Spent at once |
| Order **cancelled** | Spent points come back (even if the club is paused); nothing is earned |
| Order **refunded** (part or all) | Points earned on the refunded part are taken back, never below zero |
| Manager adjustment | Admin → Customers, with a reason; shows who added it |

- Points are locked per customer while an order is placed, so two orders can't spend the same points.
- **Birthday**: the customer adds their birthday in Account (changeable about once a year).
  On the day they get an email; the treat is automatic (double points) or chosen at checkout,
  good for 7 days.
- The daily job `ember:loyalty-daily` sends birthday emails, warns about and expires points,
  and cancels card orders unpaid for a day so their reward comes back.

## Promo codes (Admin → Deals & promos → Promo codes, ability `promotions.manage`)

| Field | Meaning |
|---|---|
| Type | Percent off, fixed amount off, or free delivery |
| Minimum subtotal | Only on orders over this |
| Starts / ends | Date range |
| Total uses / Uses per customer | Limits; new codes start at 1 use per customer (empty = no limit). Cancelled and unpaid orders don't count. |
| First order only | Only a customer's first real order |
| Active | Switch it off at any time |

- Codes are checked again when the order is placed, not only in the quote.
- A free-delivery code saves the delivery fee only (nothing if delivery was free anyway).
- The admin Overview lists codes ending within 14 days.

## Key files

- `app/Loyalty/EmberClub.php`, `app/Console/Commands/LoyaltyDaily.php`, `app/Listeners/GiveWelcomePoints.php`
- `app/Models/LoyaltySettings.php`, `Reward.php`, `PointsEntry.php`, `PromoCode.php`
- `app/Filament/Pages/Loyalty.php`, `PromoCodes.php`
