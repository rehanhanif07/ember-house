# Payments and refunds

## Payment methods

| Method | How | When it's offered |
|---|---|---|
| **Card** | Stripe Payment Element on the order's pay page (`/orders/{number}/pay`). Saved cards can be reused (one is pre-selected; nothing is charged until the customer presses Pay). **Cards only**, including Apple Pay and Google Pay: other methods switched on in the Stripe dashboard are never offered (`App\Support\Payments::METHODS`). Booking card holds are cards only too. | When Stripe keys are set |
| **Cash** | Paid at the counter or to the rider. Riders carry change up to £50 (shown to customers). | Always |

## Card payment

1. `PlaceOrder` saves the order as **awaiting payment** with a Stripe PaymentIntent.
   Staff don't see it yet.
2. The customer pays on the pay page. Stripe sends them back to `/orders/{number}/paid`.
3. The return page checks with Stripe and marks the order **paid** and **received**; it then
   appears on the orders board and the confirmation email goes out.
4. **Backup:** Stripe's `payment_intent.succeeded` webhook does the same if the customer closed
   the tab (`app/Listeners/MarkOrderPaidFromStripe.php`). Marking paid is safe to repeat and
   never turns a refunded order back into paid.
5. Unpaid card orders hold their time slot for 30 minutes. After a day, the daily job cancels
   them so any reward spent comes back.

**Payment status** (`PaymentStatus`): `unpaid`, `paid`, `failed`, `refunded`.

## Saved cards

Account → Payment methods: list, make default, remove (`PaymentMethodController`,
`app/Payments/SavedCards.php`). Cards are stored by Stripe, never on our server.

## Refunds (Admin → Orders & refunds, ability `refunds.issue`)

- **Whole or part**: pick dishes (each refunds what was really paid for it, after its share of
  any promo or reward), the delivery fee, or a custom amount.
- An order can never be refunded more than was paid.
- **Card** refunds go back through Stripe. **Cash** refunds are handed back by the team and
  recorded; they only count once the order is finished and paid.
- The refund is saved first, with the order locked, then Stripe is asked. If Stripe doesn't
  answer, the order shows **"Check refund"** and can be checked again with Stripe.
- The customer gets a refund email. Ember Club points earned on the refunded part are taken back.
- With VAT included, a dish's refund is exactly what was paid for it; with tax added, its share
  of the tax is added.
- **Cancelling** an order (customer, or rejected by staff) refunds whatever is left of a card
  payment automatically (`app/Orders/CancelOrder.php`).

## Data

- `orders.payment_method`, `payment_status`, `stripe_payment_intent`
- `order_refunds`: amount, food amount, lines refunded, reason, method (card or cash), status (pending, done, failed), Stripe refund id, who refunded

## Key files

- `app/Checkout/PlaceOrder.php`, `app/Http/Controllers/OrderController.php` (`pay`, `paymentReturn`)
- `app/Refunds/RefundOrder.php`, `app/Refunds/StripeRefunds.php`
- `app/Filament/Pages/Orders.php`
