# Ember House documentation

Ember House is the website and back office for a single restaurant: online ordering
(delivery and pickup), table bookings, a loyalty club, staff screens for the floor,
kitchen and riders, and an admin panel for the owner and managers.

## Start here

| Document | What it covers |
|---|---|
| [Overview](01-overview.md) | What the system does, who uses it, the tech stack |
| [Setup and deployment](02-setup-and-deploy.md) | Running it locally, `.env` settings, commands, launch checklist |
| [Architecture](03-architecture.md) | Folders, how settings are stored, permissions, money and tax, live updates |
| [Flows](04-flows.md) | Step-by-step flows with diagrams: ordering, payment, kitchen, delivery, refunds, bookings, points |

## Modules

| Module | Who uses it |
|---|---|
| [Menu, options and deals](modules/menu.md) | Customers, managers, all staff (sold out) |
| [Ordering and checkout](modules/ordering-and-checkout.md) | Customers |
| [Orders board, kitchen and delivery](modules/orders-kitchen-delivery.md) | Staff, kitchen, riders |
| [Payments and refunds](modules/payments-and-refunds.md) | Customers, managers |
| [Maps and delivery areas](modules/maps-and-delivery.md) | Customers, managers |
| [Reservations](modules/reservations.md) | Guests, staff, managers |
| [Ember Club, promo codes](modules/loyalty-and-promos.md) | Customers, managers |
| [Accounts and customers](modules/accounts-and-customers.md) | Customers, managers |
| [Team, roles and permissions](modules/team-and-permissions.md) | Owner |
| [Website content and settings](modules/website-content.md) | Managers |
| [Emails and live updates](modules/notifications.md) | Everyone |

## Conventions in these docs

- **Paths** are from the project root, e.g. `app/Checkout/PlaceOrder.php`.
- **Admin → X** means a page in the admin panel at `/admin`.
- **Staff screens** are under `/staff/...`: Orders, Kitchen, Menu & slots, Today.
- Amounts and wording follow the country set in `RESTAURANT_COUNTRY` (the UK at launch:
  pounds, VAT included, postcodes).
