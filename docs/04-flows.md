# Flows

The main journeys through the system, step by step. Diagrams use Mermaid (GitHub and most
editors draw them).

## 1. Order status

```mermaid
stateDiagram-v2
    [*] --> awaiting_payment: card order placed
    [*] --> received: cash order placed
    awaiting_payment --> received: paid (return page or Stripe webhook)
    awaiting_payment --> cancelled: unpaid for a day (daily job)
    received --> preparing: staff Accept (prep time)
    preparing --> received: Undo (within 2 min)
    preparing --> ready: kitchen bump / staff Ready
    ready --> out_for_delivery: rider assigned (delivery)
    ready --> completed: collected (pickup)
    out_for_delivery --> completed: rider taps Delivered
    received --> cancelled: rejected / customer cancels
    preparing --> cancelled: staff cancel
    completed --> [*]
    cancelled --> [*]
```

Every status change: saves its time on the order, tells open screens (`OrderChanged`), may email
the customer (`OrderUpdate`), and moves points (`EmberClub`: earned on *completed*, returned on *cancelled*).

## 2. Placing an order

```mermaid
sequenceDiagram
    actor C as Customer
    participant W as Checkout page
    participant S as Server
    participant G as Geocoder
    participant St as Stripe
    C->>W: basket, delivery/pickup, time, address, payment
    W->>S: POST /checkout/quote (on every change)
    S->>G: place the address (cached)
    S-->>W: prices, fees, VAT, discounts, problems
    C->>W: Place order
    W->>S: POST /checkout
    S->>S: re-price, check area, time window, promo, points (with locks)
    alt Cash
        S-->>C: tracking page, confirmation email
        S-->>S: announce to staff screens
    else Card
        S->>St: create PaymentIntent
        S-->>C: pay page
        C->>St: pays
        St-->>S: return page /orders/{n}/paid (+ webhook as backup)
        S-->>C: tracking page, confirmation email
        S-->>S: announce to staff screens
    end
```

**Checks before an order is accepted:** the restaurant is open (or the time is in opening
hours), online ordering isn't paused, every dish is available at that time, option rules are
met, the time window isn't full, large orders are scheduled far enough ahead, the address is
in the delivery area, the minimum order is met, the promo code and reward are valid, and the
customer isn't blocked.

## 3. From kitchen to door

```mermaid
sequenceDiagram
    actor Staff
    actor Kitchen
    actor Rider
    actor Customer
    Staff->>Staff: Orders board: New order appears
    Staff->>Kitchen: Accept, 20 min (status preparing)
    Note over Customer: tracking: "Preparing, ready about 7:40"
    Kitchen->>Kitchen: ticket on kitchen display, Start
    Kitchen->>Staff: Bump (status ready)
    alt Pickup
        Note over Customer: email "Ready to collect"
        Staff->>Staff: Complete when collected
    else Delivery
        Staff->>Rider: assign rider (status out for delivery)
        Note over Customer: email "On its way"
        Rider->>Rider: phone link: address, map, phone, cash to collect
        Rider->>Customer: hands over
        Rider->>Staff: Delivered (status completed)
    end
    Note over Customer: points earned
```

**Scheduled orders** appear on Today with their cooking time and join *New* 45 minutes before
they're due.

## 4. Cancelling and refunds

```mermaid
flowchart TD
    A[Cancel requested] --> B{Who?}
    B -->|Customer| C{Scheduled and more than 2 h away?}
    C -->|No| X[Not allowed online: contact the restaurant]
    C -->|Yes| D[Cancel]
    B -->|Staff reject or cancel| D
    D --> E{Paid by card?}
    E -->|Yes| F[Refund what's left through Stripe]
    E -->|No| G[Nothing to refund]
    F --> H[Spent points come back, email]
    G --> H

    R[Manager: refund in Orders & refunds] --> S[Choose dishes, delivery fee or amount]
    S --> T[Saved as pending, order locked]
    T --> U{Card?}
    U -->|Yes| V[Stripe refund]
    U -->|Cash| W[Recorded as handed back]
    V -->|No answer| Y[Check refund: ask Stripe again]
    V --> Z[Done: email, points on that part taken back]
    W --> Z
```

## 5. Table booking

```mermaid
flowchart TD
    A[Guest picks date, party, time] --> B{Seats free at that time?}
    B -->|No| A
    B -->|Yes| C[Sign in, confirm]
    C --> D{Party of 6+ and Stripe on?}
    D -->|No| E[Confirmed + email]
    D -->|Yes| F[Awaiting card: save card, nothing charged]
    F -->|Card saved| E
    F -->|Not finished in 30 min| G[Stops holding the table]
    E --> H[On the day: Today screen]
    H --> I[Arrived → Seated → Completed]
    H --> J[No-show]
    J --> K{Manager}
    K -->|Charge| L[£10 per guest charged, email]
    K -->|Waive| M[Card released]
    E -->|Guest cancels before cut-off| N[Cancelled, card released]
```

## 6. Ember Club points

```mermaid
flowchart LR
    V[Email verified] -->|+50 welcome| P((Points))
    O[Order completed] -->|+1 per £1 of food| P
    P -->|spent on a reward at checkout| R[Order placed]
    R -->|order cancelled| P
    F[Refund] -->|points on refunded part taken back| P
    E[12 months, no order] -->|30 days' notice email, then expire| X[Expired]
    B[Birthday] --> T[Treat: dessert, drink, double points or £ off, 7 days]
```

## 7. Team member joins

1. Owner invites them in Admin → Team with a role.
2. They get an email with a signed link (`/team/invite/{user}/{stamp}`), set a password and join.
3. Their role's abilities decide which staff screens and admin pages they see.
4. Riders get a phone link instead and never sign in.

## 8. Delivery address and pin

```mermaid
flowchart TD
    A[Customer types address] --> B[Suggestions in the restaurant's country]
    A2[Use my current location / click map / drag pin] --> C[Pin → address filled in]
    B --> D[Pin placed]
    C --> D
    D --> E{Bands set?}
    E -->|Yes| F[Distance × road factor → band fee, or 'too far']
    E -->|No| G{Postcode in list or area?}
    G -->|Yes / list empty| H[Flat fee]
    G -->|No| I[Sorry, we don't deliver to ...]
    F --> J[Address saved with its position]
    H --> J
```
