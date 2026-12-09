# Accounts and customers

## Signing in (Laravel Fortify)

- Register, sign in, forgot password, verify email.
- **Two-factor sign-in** is optional for customers: set up from Account → Security with an
  authenticator app; codes confirm automatically on the last digit; recovery codes provided.
- Passkeys are switched off.
- Staff are **invited** by email (signed link, `/team/invite/...`) and set their own password.
  Using "Forgot password" instead also works and closes the old invitation link.

## Customer account (`/account`)

One page with tabs and a sidebar (sign out is in the sidebar):

| Tab | What's there |
|---|---|
| Overview | Live order, upcoming orders and bookings, Ember Club card (points, rewards, birthday) |
| Orders | Past orders with **Order again** (re-priced at today's prices; hidden if something is no longer available) |
| Bookings | Upcoming and past table bookings |
| Favourites | Dishes marked with the heart on the menu |
| Addresses | Saved delivery addresses with a map pin, default address, postcode search and suggestions |
| Payments | Saved Stripe cards (only when card payments are on) |
| Profile | Name, phone, email, birthday, allergy note, password, two-factor, delete account |

**Allergy note**: shown to the kitchen on every order as an allergy alert.

**Delete account**: the customer's personal data is erased (`EraseCustomer`). Past orders and
bookings stay without their name, for tax records. It waits if an order is still in progress.

## Admin → Customers (`customers.manage`)

- Search and filter (VIP, new this month, allergy, blocked, deletion requested).
- Each customer: orders, total spent, points, recent orders, addresses, points history.
- Actions: **adjust points** (with a reason), **block** / unblock (blocked customers can't
  order), **erase** on request.
- Totals are counted in the list query (no per-row queries).

## Messages (Admin → Messages)

Contact-form messages and "broken link" reports. Kept 2 years, then deleted automatically.

## Key files

- `app/Http/Controllers/Account/*`, `app/Http/Controllers/Settings/SecurityController.php`
- `app/Customers/EraseCustomer.php`
- `app/Filament/Pages/Customers.php`, `app/Filament/Resources/Messages`
- `resources/js/pages/account.tsx`, `resources/js/pages/auth/*`
