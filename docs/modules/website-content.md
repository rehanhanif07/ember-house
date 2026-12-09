# Website content and settings

## Public pages

| Page | URL | Content comes from |
|---|---|---|
| Home | `/` | Admin → Home page (header), dishes marked "on home", deals, `config('ember.reviews')` |
| Menu | `/menu` | The menu ([Menu](menu.md)) |
| Contact | `/contact` | Admin → Restaurant details, opening hours, delivery area, map; contact form |
| Policies | `/policies/{name}` | `app/Support/Policies.php`, filled in with live settings (fees, notice, points) |
| Book a table | `/reservations` | [Reservations](reservations.md) |
| Not found | any unknown URL | Has a "report broken link" button |

The footer shows the restaurant address, phone and opening hours from the settings.

## Admin pages for the website

| Page | Ability | What it sets |
|---|---|---|
| **Home page** | `website.edit` | Badge, headline (with highlighted words), intro, picture (chef's special or uploaded), dish card, "from" price, order banner, three stats |
| **Restaurant details** | `website.edit` | Address and **map pin** (click the map or "Find this address"), town and postcode, phone, email, founded year, Instagram / Facebook / TikTok, getting-here notes |
| **Hours & delivery** | `operations.manage` | Weekly hours, holidays, slot lengths, notice, last order, large orders, delivery bands or postcode areas, road factor, pin required, fees, minimum, tax rate / name / included, currency sign |

The restaurant pin is shared by Restaurant details and Hours & delivery: delivery distances,
the Contact map and the centre of customers' address maps.

## Country wording

`RESTAURANT_COUNTRY=gb` gives "Postcode", "Town or city", UK example phone numbers and
addresses, postcode areas (an entry like `SE1` covers every SE1 postcode), and VAT-included
pricing by default. Other countries get the US wording (`app/Support/Region.php`).

## Search engines

Hidden from Google until `ALLOW_SEARCH_ENGINES=true`. After that, only public pages can be listed.

## Key files

- `app/Http/Controllers/HomeController.php`, `ContactController.php`, `PolicyController.php`
- `app/Site/HomeHero.php`, `app/Site/RestaurantDetails.php`, `app/Support/Policies.php`
- `app/Filament/Pages/HomePage.php`, `RestaurantDetails.php`, `HoursAndDelivery.php`
