# Team, roles and permissions

## Roles (`App\Enums\StaffRole`)

Owner, Manager, Staff, Kitchen, Rider. Customers have no role.
Give a role from **Admin → Team** or with `php artisan ember:assign-role {email} {role}`.

## Abilities and their default roles (`App\Enums\Ability`)

| Ability | Lets them | Owner | Manager | Staff | Kitchen |
|---|---|:-:|:-:|:-:|:-:|
| `dashboard.access` | Open the admin panel | ✓ | ✓ | ✓ | ✓ |
| `kitchen.view` | Kitchen display, kitchen tickets | ✓ | ✓ | ✓ | ✓ |
| `menu.sold-out` | Mark dishes sold out | ✓ | ✓ | ✓ | ✓ |
| `orders.manage` | Orders board, Today, slots, online status | ✓ | ✓ | ✓ | |
| `deliveries.assign` | Assign riders | ✓ | ✓ | ✓ | |
| `reservations.check-in` | Check guests in | ✓ | ✓ | ✓ | |
| `refunds.issue` | Refunds | ✓ | ✓ | | |
| `menu.edit` | Edit the menu | ✓ | ✓ | | |
| `promotions.manage` | Deals and promo codes | ✓ | ✓ | | |
| `operations.manage` | Hours, slots and fees | ✓ | ✓ | | |
| `reports.view` | Reports and revenue | ✓ | ✓ | | |
| `customers.manage` | Customers and points | ✓ | ✓ | | |
| `loyalty.manage` | Ember Club settings | ✓ | ✓ | | |
| `reservations.manage` | Reservation rules | ✓ | ✓ | | |
| `no-show-fees.charge` | Charge or waive no-show fees | ✓ | ✓ | | |
| `website.edit` | Home page and restaurant details | ✓ | ✓ | | |
| `team.manage` | Team and roles | ✓ | | | |

Riders have no abilities: they only use their phone link.

**Admin → Roles & permissions** (owner only) changes this grid. Changes apply on the next click:
every admin page checks access again on each request.

## Admin → Team (`team.manage`)

- Invite by email (the person sets their own password from a signed link).
- Change role, remove from the team.
- Riders: create or reset their personal phone link.

## Key files

- `app/Enums/StaffRole.php`, `app/Enums/Ability.php`
- `app/Team/TeamRoster.php`, `app/Http/Controllers/TeamInviteController.php`
- `app/Filament/Resources/Team`, `app/Filament/Pages/RolePermissions.php`
- `database/seeders/RolesAndPermissionsSeeder.php`
