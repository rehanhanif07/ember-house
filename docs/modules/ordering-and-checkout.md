# Ordering and checkout

## What it is

The basket, checkout page, order placement and the customer's tracking page.

## The customer's steps

1. Add dishes from the menu (basket kept in the browser).
2. **Checkout** (`/checkout`, signed in): delivery or pickup, ASAP or a time, address (with a
   map pin for delivery), phone, payment (card or cash), promo code or Ember Club reward, rider tip.
3. Every change asks the server for a **quote** (`POST /checkout/quote`): prices, fees, tax,
   discounts and any problems ("We don't deliver to SE22", "Minimum order is £15").
4. **Place order** (`POST /checkout`). Cash orders go straight to the restaurant. Card orders go
   to Stripe's payment page first (see [Payments and refunds](payments-and-refunds.md)).
5. **Tracking page** (`/orders/{number}`): steps with times, expected arrival, rider on the way.
   Updates live.

## Pricing (`app/Checkout`)

| Step | Class | Notes |
|---|---|---|
| Price the dishes | `CartPricer` | Re-reads every dish and choice from the database; checks availability, option rules, max quantity 20 |
| Discounts | `CheckoutCalculator` | Promo code, then Ember Club reward or birthday treat |
| Delivery fee | `DeliveryArea` + `Operations` | Distance bands from the restaurant pin, or a flat fee; free over a set amount; free-delivery promo |
| Service fee | `Operations` | A flat amount per order |
| Tax | `CheckoutCalculator` | Included (UK VAT: worked out of food + fees) or added (US) |
| Tip | `CheckoutCalculator` | Delivery only: 0, 10, 15 or 20% of the subtotal |
| Total | `CheckoutCalculator` | food + delivery + service (+ tax when added) + tip |

## Timing rules (Admin → Hours & delivery, Staff → Menu & slots)

| Rule | Default |
|---|---|
| Opening hours per weekday, holidays | Set in admin |
| Online status today | Open, Busy (adds at least 15 minutes to waiting times) or Paused (no new orders); extra minutes 0, 10, 15 or 20 |
| Earliest scheduled time | 45 minutes from now |
| Last order before closing | 75 minutes |
| Schedule ahead | Up to 7 days |
| Scheduled orders per 30-minute window | 8 (today's can be changed or paused on Menu & slots) |
| Large orders (£150+ or 15+ items) | Must be scheduled 24 hours ahead |
| Minimum order (delivery) | Set in admin |
| Customer cancels a scheduled order | Until 2 hours before; card orders are refunded |

ASAP orders don't use up a window. An unpaid card order holds its window place for 30 minutes.

## Order statuses (`OrderStatus`)

`awaiting_payment` → `received` → `preparing` → `ready` → `out_for_delivery` (delivery only) →
`completed`; or `cancelled` at any point before completion. See [Flows](../04-flows.md).

## Data

- `orders`: number, customer, contact details, fulfilment, address and pin, scheduled time,
  payment method and status, money columns (`subtotal`, `discount`, `reward_value`,
  `delivery_fee`, `service_fee`, `tax`, `tax_included`, `tip`, `total`), promo code, reward,
  rider, timestamps for each status, rating.
- `order_items`: name, quantity, unit price, choices (JSON), note, line total, link to the dish.

## Key files

- `app/Http/Controllers/CheckoutController.php`, `OrderController.php`, `Account/CancelOrderController.php`
- `app/Checkout/*`, `app/Ordering/OrderWindows.php`, `app/Orders/OrderTracking.php`
- `resources/js/pages/checkout.tsx`, `resources/js/pages/orders/show.tsx`
