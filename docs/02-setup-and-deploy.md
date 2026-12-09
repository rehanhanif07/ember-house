# Setup and deployment

## Run it locally

Needs PHP 8.3, Composer, Node 22+, PostgreSQL.

```bash
composer setup              # install, .env, key, migrate, npm install, build
php artisan db:seed         # roles, the sample menu, sample promo codes
php artisan ember:assign-role you@example.com owner   # make your account the owner
composer dev                # app, queue, Vite and logs together
```

- The local site used during development is `http://ember-house.local` (WAMP serving `public/`).
- After changing front-end code, run `npm run build` (or keep `npm run dev` running).
- After adding or renaming routes, run `php artisan wayfinder:generate --with-form`.
- After changing `.env`, run `php artisan config:clear`.
- Live updates need Reverb running: `php artisan reverb:start`.

## Useful commands

| Command | What it does |
|---|---|
| `php artisan migrate` | Apply database changes |
| `php artisan test` | Run the feature tests |
| `composer lint` | Format PHP (Pint) |
| `npm run check:fix` | Lint and format the TypeScript |
| `npm run types:check` | TypeScript type check |
| `php artisan ember:assign-role {email} {role}` | Give someone a team role |
| `php artisan ember:loyalty-daily` | The daily Ember Club job (normally run by the scheduler) |
| `php artisan schedule:work` | Run the scheduler locally |

## `.env` settings specific to Ember House

Passwords and keys are typed in by the owner, never committed. `.env` is not in git.

| Setting | Purpose |
|---|---|
| `RESTAURANT_COUNTRY` | Two letters, `gb` at launch. Sets postcode wording, VAT-included defaults and address search country. |
| `RESTAURANT_TIMEZONE` | e.g. `Europe/London`. Opening hours, slots and bookings use it. |
| `ALLOW_SEARCH_ENGINES` | `false` until launch: every page is "noindex". Set `true` on launch day. |
| `RESTAURANT_POLICIES_REVIEWED` | `true` once a lawyer has reviewed the policies and the chef the allergens. Hides the "template text" notice. |
| `GEOAPIFY_KEY` | Address search, suggestions and pin-to-address. Without it the site falls back to Nominatim (slower, 1 request a second). |
| `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` | Card payments, saved cards, refunds, booking card holds. Without them only cash is offered and groups book without a card. |
| `CASHIER_CURRENCY` | `gbp` in the UK. Must match the currency sign set in Hours & delivery. |
| `REVERB_*`, `VITE_REVERB_*` | Live updates (WebSockets). |
| `MAIL_*` | A real mail service for order, booking and account emails. |
| `APP_URL` | The real domain. Used in emails, signed links and the rider links. |

Restaurant name, address, phone, email and social links are **not** `.env` settings any more:
they are set in **Admin → Restaurant details**.

## Scheduled jobs

Set the server's cron to run `php artisan schedule:run` every minute. It runs:

| Job | When | What |
|---|---|---|
| `ember:loyalty-daily` | 09:00 restaurant time | Birthday emails, expiring points (with 30 days' notice), cancels card orders left unpaid for a day so their reward comes back |
| `model:prune` (ContactMessage) | Daily | Deletes contact messages older than 2 years, as the privacy policy says |

## Stripe webhook

Point a Stripe webhook at `https://your-domain/stripe/webhook` with at least
`payment_intent.succeeded`. It is the backup that marks an order paid if the customer closes
the tab after paying. Put its signing secret in `STRIPE_WEBHOOK_SECRET`.

## Launch checklist

**Settings in the admin panel**
- Restaurant details: address, map pin, phone, email, social links, getting-here notes.
- Hours & delivery: opening hours, holidays, delivery bands or postcode areas, fees,
  minimum order, **VAT rate 20 and "prices include tax" on**, currency sign `£`.
- Reservations: tables, sittings, card hold and no-show fee.
- Ember Club: points rate, welcome points, birthday treat, expiry.
- Home page: header text and picture. Replace the sample reviews in `config/ember.php`.
- Team: invite staff, set up rider phone links.

**Server and services**
- HTTPS (needed for "Use my current location" and payments).
- PostgreSQL backups.
- Queue worker, Reverb and the scheduler kept running (e.g. Supervisor).
- Stripe live keys, the webhook, `CASHIER_CURRENCY=gbp`, one real test payment and refund.
- Mail service and `APP_URL`.
- `GEOAPIFY_KEY`.

**Legal (UK)**
- Lawyer review of the policies (UK consumer law, UK GDPR), then `RESTAURANT_POLICIES_REVIEWED=true`.
- ICO data protection fee.
- Every dish checked against the 14 UK allergens.
- Check fees and VAT treatment with an accountant.

**Launch day**
- `ALLOW_SEARCH_ENGINES=true`, then `php artisan config:clear`.
