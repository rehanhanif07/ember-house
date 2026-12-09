# Architecture

## Folders

| Folder | What's in it |
|---|---|
| `app/Http/Controllers` | Customer pages (`MenuController`, `CheckoutController`, `OrderController`, `ReservationController`, ...), `Account/*`, `Staff/*` (orders board, kitchen, Menu & slots, Today, print), `RiderController`, `GeoController` |
| `app/Filament/Pages` | Admin pages: Overview, Orders, Menu (products, categories, options), Deals, Promo codes, Loyalty, Customers, Reservations, Hours & delivery, Home page, Restaurant details, Roles & permissions |
| `app/Filament/Resources` | Admin Team and Messages |
| `app/Checkout` | `CartPricer` (prices a cart from the database), `CheckoutCalculator` (fees, tax, tip, total), `PlaceOrder` |
| `app/Orders` | `CancelOrder`, `OrderTracking` (what the tracking page shows) |
| `app/Refunds` | `RefundOrder`, `StripeRefunds` |
| `app/Payments` | `SavedCards` |
| `app/Ordering` | `OrderWindows`: scheduled-order slots and their limits |
| `app/Operations` | `Operations`: opening hours, delivery, fees, tax (Admin → Hours & delivery) |
| `app/Geo` | `Geocoder`, `DeliveryArea`, `MapSettings` |
| `app/Reservations` | `BookingRules`, `TableAvailability`, `CardHold`, `NoShowPayments` |
| `app/Loyalty` | `EmberClub`: points, rewards, welcome, birthdays |
| `app/Deals` | `DealBuilder`: combo deals made of dishes and choices |
| `app/Customers` | `EraseCustomer` (deletion requests, UK GDPR) |
| `app/Team` | `TeamRoster`: invitations, roles, rider links |
| `app/Site` | `HomeHero`, `RestaurantDetails`: website content edited in the admin |
| `app/Support` | `Money`, `Region` (country wording), `Policies` (policy texts), `MenuCatalog` |
| `app/Reports` | `SalesOverview`: the Overview page's numbers and charts |
| `app/Notifications` | All emails (see [Emails and live updates](modules/notifications.md)) |
| `app/Events`, `app/Broadcasting` | `OrderChanged` and its channels |
| `app/Enums` | Statuses, roles, abilities, allergens, tags |
| `resources/js/pages` | React pages: `home`, `menu`, `checkout`, `orders/show`, `account`, `reservations/*`, `contact`, `staff/*`, `rider`, `auth/*` |
| `resources/js/components/site` | Shared customer-site parts: header, footer, maps, address search |
| `resources/views/filament` | Admin page templates and the admin theme |
| `resources/views/mail`, `resources/views/print` | Email templates, receipt and kitchen ticket |
| `config/ember.php` | Starting values for every restaurant setting |

**Rule followed throughout:** business rules live in classes under `app/` (not in
controllers or pages), so the website, staff screens, admin and a future mobile API all share them.

## How settings are stored

| Setting group | Edited in | Stored in | Read through |
|---|---|---|---|
| Hours, delivery, fees, tax, currency, map pin | Admin → Hours & delivery (pin also in Restaurant details) | `operations_settings` (JSON) | `App\Operations\Operations` |
| Today's online status and slot limits | Staff → Menu & slots | `online_ordering`, `order_windows` | `OnlineOrdering`, `OrderWindows` |
| Reservation rules and tables | Admin → Reservations | `reservation_settings` | `App\Reservations\BookingRules` |
| Ember Club | Admin → Ember Club | `loyalty_settings` | `LoyaltySettings`, `EmberClub` |
| Home page header | Admin → Home page | `site_settings` (key `home_hero`) | `App\Site\HomeHero` |
| Address, phone, email, socials, getting here | Admin → Restaurant details | `site_settings` (key `restaurant`) | `App\Site\RestaurantDetails` |
| Country, time zone, search engines, keys | `.env` | — | `config('ember.*')`, `config('services.*')` |

`config/ember.php` holds the **starting values**. Once an admin page is saved, the database
wins. Restaurant details are copied over `config('ember.address')` etc. when the app boots
(`AppServiceProvider`), so older code that reads the config still gets the saved values.

## Permissions

- Roles: Owner, Manager, Staff, Kitchen, Rider (`App\Enums\StaffRole`). Customers have no role.
- Abilities: `App\Enums\Ability` (e.g. `orders.manage`, `refunds.issue`, `website.edit`).
  Each lists its default roles; the owner changes them in **Admin → Roles & permissions**.
- Routes check abilities with `can:` middleware; admin pages check again on every request
  (`canAccess()` and `hydrate()`), so a role change applies at once.
- Riders never sign in: their link `/r/{token}` is the key and can be reset from Team.

## Money, tax and country

- Prices are stored as decimals with 2 places. `App\Support\Money::format()` (PHP) and
  `money()` in `resources/js/lib/menu.ts` add the currency sign set in Hours & delivery.
- **Tax**: when "prices include tax" is on (UK VAT), tax is worked out of the food and fees
  and shown as "Includes £x VAT"; otherwise it is added on top (US sales tax). Each order
  stores `tax` and `tax_included`, so old receipts and refunds stay correct if the setting changes.
- **Country wording** (`App\Support\Region`, shared to React as `region`): "Postcode" or
  "ZIP code", example phone numbers and addresses.
- The browser's prices are never trusted: `CartPricer` and `CheckoutCalculator` work everything
  out again on the server for every quote and order.

## Live updates

- `App\Events\OrderChanged` is broadcast through **Reverb** after an order is saved. It carries
  only the order number; each open screen reloads its own data, so permission checks decide
  what it sees.
- Channels (`routes/channels.php`): `orders` for staff screens, `order.{number}` for the
  customer's tracking page.
- If Reverb is down, screens also refresh by themselves every so often, and sending is paused
  for 30 seconds after a failure so pages aren't held up.

## Concurrency safeguards

- Placing an order locks the day, so two customers can't both take the last place in a time window.
- Points and birthday treats are locked per customer, so two orders can't spend them twice.
- Refunds are saved before Stripe is asked, with the order locked, so two people can't refund
  the same thing; unanswered refunds can be re-checked with Stripe.
- No-show fees are claimed before charging, so a double click can't charge twice.

## Search engines and privacy

- Until `ALLOW_SEARCH_ENGINES=true`, every page is marked noindex. After that, only public
  pages can be listed; account, checkout, staff and admin pages never are.
- Customers can request deletion; `EraseCustomer` removes personal data but keeps order totals
  for the accounts.
