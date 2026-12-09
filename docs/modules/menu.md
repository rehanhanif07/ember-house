# Menu, options and deals

## What it is

The dishes customers see on the menu and home page, their options (sizes, extras, sides),
combo deals, and what's sold out today.

## Data

| Model | Table | Holds |
|---|---|---|
| `Category` | `categories` | Name, slug, position, visible or hidden, serving hours and days (e.g. lunch only) |
| `Dish` | `dishes` | Name, description, price, compare-at price (deals), picture, prep minutes, tags, allergens, status, on menu / on home, special. Soft-deleted. |
| `OptionGroup` | `option_groups` | "Choose a side": single or multiple choice, required or optional, max choices, free or priced. Shared by many dishes (`dish_option_group`). |
| `OptionChoice` | `option_choices` | One choice, its extra price, default, available; can point at a dish (so a sold-out dish is unavailable as a choice too) |
| `DealItem` | `deal_items` | A part of a combo deal: a fixed dish, or "any from category X" |

**Dish status** (`DishStatus`): `available`, `sold_out`, `hidden`.
**Tags** (`DishTag`): vegetarian, spicy, chef's pick, bestseller, deal.
**Allergens** (`Allergen`): the 14 UK allergens.

## Who does what

| Where | Who | What |
|---|---|---|
| Admin → Menu | `menu.edit` | Add and edit dishes, pictures, prices, options, tags, allergens, order |
| Admin → Menu → Categories | `menu.edit` | Categories, order, visibility, serving hours |
| Admin → Menu → Options | `menu.edit` | Option groups and their choices |
| Admin → Deals & promos | `promotions.manage` | Build combo deals from dishes and categories; pause a deal |
| Staff → Menu & slots | `menu.sold-out` (all staff and kitchen) | Mark dishes sold out or back on for today. Never reveals a hidden dish. |

## Rules

- A dish can be ordered only if it is available, its category is visible and the category is
  serving at the order time (ASAP orders are checked 30 minutes ahead).
- A deal is unavailable when any fixed dish inside it is sold out, hidden or deleted.
- Changing a dish never changes past orders: order lines keep their own name, price and choices.
- The menu page is built by `App\Support\MenuCatalog` in a few queries (dishes, options and
  deal parts loaded up front).

## Key files

- `app/Filament/Pages/MenuProducts.php`, `MenuCategories.php`, `MenuOptions.php`, `Deals.php`
- `app/Deals/DealBuilder.php`
- `app/Support/MenuCatalog.php`, `app/Http/Controllers/MenuController.php`
- `app/Http/Controllers/Staff/AvailabilityController.php`
- `resources/js/pages/menu.tsx`
