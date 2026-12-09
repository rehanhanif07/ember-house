# Overview

## What it does

| Area | In short |
|---|---|
| **Public website** | Home page, menu, contact page, policies. Not shown on Google until launch (`ALLOW_SEARCH_ENGINES`). |
| **Online ordering** | Delivery or pickup, ASAP or scheduled up to 7 days ahead, card (Stripe) or cash. Live tracking page. |
| **Table bookings** | Online booking for up to 8 guests, card hold for groups of 6+, no-show fee. |
| **Ember Club** | Points on completed orders, rewards at checkout, welcome points, birthday treat, points expiry. |
| **Customer account** | Orders and "Order again", bookings, addresses with map pins, saved cards, favourites, points, settings, optional two-factor sign-in. |
| **Staff screens** | Orders board, kitchen display, Menu & slots (sold out, online status, slot limits, riders), Today (scheduled orders and bookings). |
| **Rider page** | A personal phone link (no password) with the rider's deliveries, a map and "Delivered". |
| **Admin panel** (`/admin`) | Overview and reports, orders and refunds, menu, deals, promo codes, Ember Club, customers, reservations, hours and delivery, home page, restaurant details, messages, team, roles. |

## Who uses it

| Person | Signs in? | Where they work |
|---|---|---|
| Customer / guest | Yes (email and password; two-factor optional) | Website, account, checkout, tracking |
| Owner | Yes | Everything, including team and roles |
| Manager | Yes | Admin panel (except team), staff screens |
| Staff (floor) | Yes | Orders board, Today, Menu & slots, kitchen |
| Kitchen | Yes | Kitchen display, Menu & slots (sold out only) |
| Rider | **No**: personal link | `/r/{token}` on their phone |

What each role can do is set in **Admin → Roles & permissions**. See
[Team, roles and permissions](modules/team-and-permissions.md).

## Tech stack

| Layer | Used |
|---|---|
| Server | PHP 8.3, **Laravel 13** |
| Database | **PostgreSQL** |
| Customer site and staff screens | **Inertia v3 + React 19 + TypeScript**, Tailwind CSS 4, built with Vite |
| Admin panel | **Filament 5** (Livewire), custom pages with their own styles |
| Sign-in | **Laravel Fortify** (registration, password reset, email verification, two-factor) |
| Permissions | **spatie/laravel-permission** (roles and abilities) |
| Card payments | **Laravel Cashier (Stripe)**: Payment Element, saved cards, refunds, card holds |
| Live updates | **Laravel Reverb** (WebSockets) |
| Maps | **Leaflet** with OpenStreetMap tiles; addresses via **Geoapify** (or Nominatim when no key) |
| Routes in TypeScript | **Wayfinder** (`php artisan wayfinder:generate --with-form`) |
| Tests | PHPUnit / Pest feature tests in `tests/Feature` |
