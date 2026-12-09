# QA test guide

## Purpose

This guide is for the person testing Ember House before launch. It lists what to set up,
which accounts and test cards to use, and the test cases for each part of the system, with
the expected result for each. Record each case as **Pass**, **Fail** or **Blocked**, and
raise a bug for every Fail using the template at the end.

**Priority:** **High** = must pass before launch (money, orders, sign-in, privacy).
**Medium** = should pass; can launch with a known workaround. **Low** = cosmetic.

## Test environment

| Item | Value |
|---|---|
| Site | `http://ember-house.local` (local) or the staging address you are given |
| Admin panel | `/admin` |
| Staff screens | `/staff/orders`, `/staff/kitchen`, `/staff/availability`, `/staff/today` |
| Emails | Caught locally by Mailpit: open `http://localhost:8025` to read every email the site sends |
| Country | UK (`RESTAURANT_COUNTRY=gb`): prices in £, VAT included, postcodes |
| Browsers | Chrome and Safari (desktop), Chrome on Android, Safari on iPhone |
| Screen sizes | Phone (375 px), tablet (768 px), desktop (1280 px+) |

**Before each test round** ask the developer to: run the migrations, seed the menu
(`php artisan db:seed`), build the site, and start Reverb, the queue worker and Mailpit.

## Accounts to prepare

No accounts are created by the seed. Create them through the site (Register) and ask the
developer or owner to give the staff roles. Keep the passwords in your own password manager,
not in bug reports.

| Account | Role | How to get it |
|---|---|---|
| Owner | Owner | Register, then the developer runs `php artisan ember:assign-role {email} owner` |
| Manager | Manager | Invited from Admin → Team by the owner |
| Staff | Staff | Invited from Admin → Team |
| Kitchen | Kitchen | Invited from Admin → Team |
| Rider | Rider | Added in Admin → Team; use their **phone link**, no password |
| Customer A | none | Register on the site, verify email (Mailpit) |
| Customer B | none | A second customer, for limits and privacy checks |

Use a **separate browser profile or private window** per role, so sessions don't mix.

## Stripe test cards

Card tests need Stripe **test** keys in `.env` (set by the owner). With test keys, use only
Stripe's published test cards; any future expiry date, any 3-digit CVC, any postcode.

| Card number | Result |
|---|---|
| `4242 4242 4242 4242` | Payment succeeds |
| `4000 0025 0000 3155` | Asks for 3D Secure authentication, then succeeds when approved |
| `4000 0000 0000 9995` | Declined: insufficient funds |
| `4000 0000 0000 0002` | Declined: generic decline |

Without Stripe keys, card payment is hidden and groups book without a card: test that too.

## Location testing from outside the UK

Address search and "Use my current location" are set to the UK. To act like a UK customer,
override the browser location in Chrome: F12 → ⋮ → More tools → **Sensors** → Location,
e.g. latitude `51.5074`, longitude `-0.1278` (central London). Reload the page after changing it.

## Settings to apply before testing

In Admin, as the owner:

1. **Restaurant details**: address, set the map pin, phone, email. Save.
2. **Hours & delivery**: opening hours covering your test time; VAT rate **20**, "Menu prices
   already include tax" **on**, tax name **VAT**, currency **£**; delivery bands, e.g. up to
   2 mi £1.99 and up to 4 mi £2.99; minimum order £10; free delivery over £35; service fee £1.50. Save.
3. **Reservations**: check the tables and sittings; card hold from 6 guests.
4. **Ember Club**: on, 1 point per £1, welcome points 50.
5. Staff → **Menu & slots**: online status **Open**.

Write down the exact settings you used in your test report: many expected results depend on them.

## Test cases: public website

| ID | Priority | Scenario and steps | Expected result |
|---|---|---|---|
| WEB-01 | High | Open the home page on phone, tablet and desktop. | Header, dishes, deals and footer show with no overlapping or cut-off text. Footer shows the address and phone from Restaurant details and today's hours. |
| WEB-02 | Medium | Open the menu; switch categories; open a dish with options. | Dishes, prices in £, allergens and tags show. Options follow their rules (required, max choices). |
| WEB-03 | High | Mark a dish sold out on Staff → Menu & slots, then reload the menu. | The dish shows as sold out and can't be added. |
| WEB-04 | Medium | Open Contact; send the contact form; check Admin → Messages. | Address, phone, hours, map and getting-here notes show. The message arrives in Admin → Messages. |
| WEB-05 | Medium | Open each policy page. | Text shows live values (fees, notice times, points). The "template text" notice shows until the policies are reviewed. |
| WEB-06 | Low | Open a made-up address such as `/nothing-here`; press "report broken link". | Friendly not-found page; the report appears in Admin → Messages. |
| WEB-07 | High | Until launch: open any page with DevTools → Network, click the page request, look at the response headers. | `X-Robots-Tag: noindex, nofollow` is present. |

## Test cases: sign-in and account

| ID | Priority | Scenario and steps | Expected result |
|---|---|---|---|
| ACC-01 | High | Register a new customer. | Account created; verification email in Mailpit; after verifying, 50 welcome points appear once. |
| ACC-02 | High | Sign out, sign in with a wrong password, then the right one. | Clear error, then signed in. |
| ACC-03 | High | Forgot password: request a link, set a new password. | Email arrives; the new password works; the old one doesn't. |
| ACC-04 | Medium | Account → Profile: turn on two-factor with an authenticator app; sign out and in. | The 6-digit code confirms by itself on the last digit; sign-in asks for the code; a recovery code also works once. |
| ACC-05 | Medium | Edit name, phone, birthday and allergy note. | Saved; the allergy note later shows on the kitchen ticket. |
| ACC-06 | High | Account → Addresses: add an address by typing a UK postcode, picking a suggestion, then adjusting the pin. | Street, town and postcode fill in; the pin is required for delivery addresses; default address can be changed and an address deleted. |
| ACC-07 | Medium | "Use my current location" with a UK location override. | Pin placed at the location; the address fills in with English names. |
| ACC-08 | Medium | Mark dishes as favourites from the menu. | They appear under Favourites; removing works. |
| ACC-09 | High | Customer B tries to open Customer A's order or booking URL. | Not allowed (not found or forbidden); no details shown. |
| ACC-10 | High | Delete account (Profile) with no order in progress. | Signed out; can't sign in again. In Admin → Customers the person is gone; their past orders remain without their name. |

## Test cases: ordering and checkout

| ID | Priority | Scenario and steps | Expected result |
|---|---|---|---|
| ORD-01 | High | Pickup, ASAP, cash. Place the order. | Tracking page opens; confirmation email arrives; the order appears on Staff → Orders under New without a reload. |
| ORD-02 | High | Delivery within the first band, card `4242…`. | Delivery fee £1.99; after paying the tracking page shows the order; email arrives; order appears for staff. |
| ORD-03 | High | Delivery address beyond the last band. | Message that it's too far; the order can't be placed. |
| ORD-04 | High | Check the totals on a delivery order (UK settings). | No separate tax line is added; the total = food − discounts + delivery + service + tip; under the total: "Includes £x VAT", where x = (food after discounts + delivery + service) × 20 / 120, rounded to pence. |
| ORD-05 | High | Subtotal under the £10 minimum (delivery). | Clear message; can't place it. Pickup of the same basket is allowed. |
| ORD-06 | Medium | Delivery order over £35. | Delivery is free. |
| ORD-07 | Medium | Tips: try 0, 10, 15, 20% on delivery; switch to pickup. | Tip is a % of the subtotal; no tip option on pickup. |
| ORD-08 | High | Promo `EMBER10` (10% off). | Discount shown and applied; VAT note recalculated. An unknown code shows an error. |
| ORD-09 | High | Schedule an order for tomorrow at a set time. | Only times in opening hours, at least 45 min ahead and not later than 75 min before closing, up to 7 days ahead, are offered. |
| ORD-10 | High | Fill one 30-minute window: set today's limit to 1 on Menu & slots, place a scheduled order in it, then try another order for the same window. | The second customer can't pick that window. ASAP orders are still allowed. |
| ORD-11 | High | Basket of £150 or more (or 15+ items) as ASAP. | Must be scheduled at least 24 hours ahead. |
| ORD-12 | High | Set online status **Paused**; try to order. | Ordering is closed with a clear message. **Busy** adds waiting time instead. |
| ORD-13 | High | Card declined (`4000 0000 0000 0002`). | Clear error; the order is not shown to staff; paying again with `4242…` works. |
| ORD-14 | High | 3D Secure card `4000 0025 0000 3155`: approve, then repeat and fail it. | Approved: paid as normal. Failed: not paid, not shown to staff. |
| ORD-15 | High | Pay with `4242…` and close the tab before the return page loads. Locally this needs the developer to forward webhooks (`stripe listen`). | The order still becomes paid (Stripe webhook) and appears for staff. |
| ORD-16 | High | Change a price in the browser's developer tools before placing. | The server's price is charged; the browser can't change prices. |
| ORD-17 | Medium | Account → Orders → **Order again** on a completed order. | Basket filled at today's prices; hidden or sold-out items are flagged. |
| ORD-18 | High | Cancel a scheduled card order more than 2 hours ahead (Account). | Cancelled; full refund recorded and refund email sent; spent points returned. Inside 2 hours it can't be cancelled online. |
| ORD-19 | High | Blocked customer (block in Admin → Customers) tries to order. | Order refused with a clear message. |
| ORD-20 | Medium | Two browsers place orders for the last place in a window at the same moment. | Only one gets it; the other is told the time is full. |
| ORD-21 | High | Place a card order and look at the pay page, even with other methods (e.g. Amazon Pay, Klarna) switched on in the Stripe test dashboard. | Only cards are offered: saved cards (one already selected) and a new card, plus Apple Pay or Google Pay where the device supports them. No Amazon Pay, Klarna or Link. Nothing is charged until "Pay £x" is pressed. |
| ORD-22 | Medium | Book a table for 6 and reach the card step. | Only a card can be saved. |

## Test cases: staff screens and riders

| ID | Priority | Scenario and steps | Expected result |
|---|---|---|---|
| STF-01 | High | Orders board: Accept a new order with 20 minutes. | Moves to Preparing; the customer's tracking page updates live with the expected time. |
| STF-02 | Medium | Undo within 2 minutes; then try after 2 minutes. | Back to New within 2 minutes (customer not emailed); not possible after. |
| STF-03 | High | Reject an order ("Item sold out") paid by card. | Cancelled; refunded through Stripe; customer gets a cancellation email. |
| STF-04 | High | Kitchen display: Start then Bump a ticket. | The ticket shows dishes, options, notes and any allergy alert; after bump the order is Ready. |
| STF-05 | High | Pickup order Ready → Complete. | Customer gets "ready to collect"; after Complete the order is finished and points are added. |
| STF-06 | High | Delivery order: assign a rider on shift. | Out for delivery; customer emailed "on its way"; the rider's phone link shows it with address, map, phone and any cash to collect. |
| STF-07 | High | Rider taps **Delivered** on their link. | Order completed; rider free for the next one; staff screen updates. |
| STF-08 | Medium | Reset a rider's phone link in Admin → Team, then open the old link. | Old link shows nothing; the new link works. |
| STF-09 | Medium | Print the receipt and the kitchen ticket. | Clean layout; receipt shows totals and "Includes £x VAT". |
| STF-10 | Medium | Today screen. | Scheduled orders with cooking times; today's bookings with check-in buttons. |
| STF-11 | High | Kitchen account opens `/staff/orders` and Admin → Orders & refunds. | Not allowed. Kitchen can open the kitchen display and mark dishes sold out. |
| STF-12 | Medium | Stop Reverb and change an order. | Screens still catch up within a short time; nothing errors. |

## Test cases: refunds (Admin → Orders & refunds)

| ID | Priority | Scenario and steps | Expected result |
|---|---|---|---|
| REF-01 | High | Refund one dish of a completed card order. | Amount = what was really paid for it (after its share of discounts); Stripe test refund created; email sent; points for that part removed. |
| REF-02 | High | Refund the rest, then try to refund again. | Total refunded never exceeds what was paid; nothing left to refund. |
| REF-03 | High | Refund a cash order. | Recorded as handed back; no Stripe call. |
| REF-04 | Medium | Double-click the refund button. | Only one refund is made. |
| REF-05 | High | Staff account opens an order in Admin → Orders & refunds. | Staff can see the order but can't refund it (needs the refunds permission). Kitchen can't open the page at all. |

## Test cases: reservations

| ID | Priority | Scenario and steps | Expected result |
|---|---|---|---|
| RES-01 | High | Book a table for 2 tomorrow at dinner. | Confirmed; email sent; shows in Account → Bookings and Admin → Reservations. |
| RES-02 | High | Book for 6 with Stripe on; save card `4242…`. | Awaiting card until saved, then confirmed; nothing charged. |
| RES-03 | Medium | Party of 9 online. | Not allowed online (max 8); asked to call. |
| RES-04 | High | Fill a time until it's full (book large groups at one time). | The time stops being offered once seats run out. |
| RES-05 | Medium | Try booking inside 30 minutes of the time, and more than 14 days ahead. | Not offered. |
| RES-06 | High | Guest cancels more than 2 hours ahead. | Cancelled; card released; no charge. |
| RES-07 | High | Today: mark a 6-guest booking No-show; manager charges the fee. | £60 (6 × £10) charged to the test card once; guest emailed. Waiving instead releases the card. |
| RES-08 | Medium | Arrived → Seated → Completed on Today. | Statuses move in order and show in admin. |

## Test cases: Ember Club and promo codes

| ID | Priority | Scenario and steps | Expected result |
|---|---|---|---|
| LOY-01 | High | Complete a £25 food order. | 25 points added (1 per £1 of food, after discounts); none for fees or tip. |
| LOY-02 | High | Spend a reward at checkout, then cancel the order. | Points spent when placed; returned on cancel. |
| LOY-03 | Medium | Admin → Customers: add points with a reason. | Balance and history update, with who added them. |
| LOY-04 | Medium | Set a customer's birthday to today; developer runs `php artisan ember:loyalty-daily`. | Birthday email in Mailpit; the treat appears at checkout. Running the job twice sends one email. |
| PRO-01 | High | Create a 20% code (Uses per customer starts at 1); use it on a completed order as Customer A, then try it again. Then clear the field on another code and use that twice. | Second use of the first code refused: "You’ve already used this code." A cancelled order doesn’t count as a use. The code with no limit works every time. |
| PRO-02 | Medium | First-order-only code on a customer with past orders. | Refused. |
| PRO-03 | Medium | Free-delivery code on a delivery order. | Only the delivery fee is removed. |
| PRO-04 | Medium | Code with an end date in the past, or switched off. | Refused with a clear message. |

## Test cases: admin panel

| ID | Priority | Scenario and steps | Expected result |
|---|---|---|---|
| ADM-01 | High | Menu: add a dish with a picture, options and allergens; hide it; delete it. | Shows on the menu when visible; hidden dishes disappear; past orders keep their lines. |
| ADM-02 | Medium | Categories: reorder; set serving hours (e.g. lunch only). | Menu order changes; outside the hours the dishes can't be ordered. |
| ADM-03 | Medium | Deals: build a deal from two dishes; mark one dish sold out. | Deal shows "… unavailable" and can't be ordered. |
| ADM-04 | High | Hours & delivery: change hours, add a holiday, change bands and fees. | Checkout follows the new values at once. |
| ADM-05 | Medium | Restaurant details: click the map, then "Find this address on the map". | Address fills in from the pin; the pin moves to the typed address; footer and contact page update after saving. |
| ADM-06 | Medium | Home page: change the headline and picture. | Home page shows the change. |
| ADM-07 | High | Roles & permissions: remove "Refunds" from Manager. | Manager immediately loses access to refunds on the next click. |
| ADM-08 | High | Team: invite a staff member; accept from the email. | They set a password and see only their role's screens. |
| ADM-09 | Medium | Overview as owner and as staff. | Owner sees reports; staff without the reports permission doesn't. |
| ADM-10 | Medium | Customers: search, filter (VIP, allergy, blocked), block and unblock. | Lists and actions work; blocked customers can't order. |

## Cross-cutting checks

| ID | Priority | Check | Expected result |
|---|---|---|---|
| X-01 | High | Every email in Mailpit (order, update, refund, booking, no-show, invite, reset, verify, birthday). | Correct names, amounts in £, VAT note, links work, restaurant address in the footer. |
| X-02 | High | UK wording everywhere. | "Postcode" and "Town or city", £ amounts, UK example phone numbers; no "ZIP" or "$" visible. |
| X-03 | Medium | Keyboard only: checkout and booking. | Every control reachable with Tab; focus visible; errors read out next to their fields. |
| X-04 | Medium | Slow network (Chrome → Network → Slow 4G). | Buttons show progress; no double orders from repeated taps. |
| X-05 | High | Sign out, then use the browser Back button on account and admin pages. | No private data shown; asked to sign in. |
| X-06 | Medium | Time zone: test near midnight and on a closed day. | Slots and "open now" follow the restaurant's time zone (UK). |

## Bug report template

| Field | What to write |
|---|---|
| Title | Short and specific: "Checkout: VAT note missing on pickup orders" |
| Test case | e.g. ORD-04 |
| Environment | Site address, browser and version, device, screen size |
| Account and role | Which test account (never the password) |
| Settings used | Any admin settings that matter (fees, hours, bands) |
| Steps | Numbered, from the start |
| Expected | From this guide |
| Actual | What happened, with the exact message |
| Evidence | Screenshot or screen recording; order number or booking reference |
| Priority | High, Medium or Low |

## Sign-off

| Area | Tester | Date | Result (Pass / Fail / Blocked) | Notes |
|---|---|---|---|---|
| Public website | | | | |
| Sign-in and account | | | | |
| Ordering and checkout | | | | |
| Staff screens and riders | | | | |
| Refunds | | | | |
| Reservations | | | | |
| Ember Club and promo codes | | | | |
| Admin panel | | | | |
| Cross-cutting checks | | | | |
