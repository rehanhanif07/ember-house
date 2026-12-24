<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Account\CancelOrderController;
use App\Http\Controllers\Account\PaymentMethodController;
use App\Http\Controllers\Account\ProfileController as AccountProfileController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\FavouriteController;
use App\Http\Controllers\GeoController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PolicyController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\RiderController;
use App\Http\Controllers\Staff\AvailabilityController;
use App\Http\Controllers\Staff\KitchenController;
use App\Http\Controllers\Staff\OrdersBoardController;
use App\Http\Controllers\Staff\PrintOrderController;
use App\Http\Controllers\Staff\TodayController;
use App\Http\Controllers\TeamInviteController;
use App\Support\Policies;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('menu', MenuController::class)->name('menu');

// The chat assistant on customer pages. Read-only answers; orders go through the basket and checkout.
Route::prefix('chat')->name('chat.')->middleware('throttle:120,1,chat')->group(function () {
    Route::get('start', [ChatController::class, 'start'])->name('start');
    Route::get('hours', [ChatController::class, 'hours'])->name('hours');
    Route::get('menu', [ChatController::class, 'menu'])->name('menu');
    Route::get('booking', [ChatController::class, 'booking'])->name('booking');
    // Looks the postcode up on the map, so fewer tries.
    Route::post('delivery', [ChatController::class, 'delivery'])->middleware('throttle:10,1,chat-delivery')->name('delivery');
    Route::get('orders', [ChatController::class, 'orders'])->middleware('auth')->name('orders');
    // The AI (when CHATBOT_AI is on). Each message costs, so fewer per minute.
    Route::post('ask', [ChatController::class, 'ask'])->middleware('throttle:10,1,chat-ask')->name('ask');
});

Route::get('contact', [ContactController::class, 'show'])->name('contact');
// The last part of each throttle gives it its own count. Without it, Laravel adds up every
// limited request a person makes, so price updates would block placing the order.
Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:5,1,contact')->name('contact.send');
Route::post('broken-link', [ContactController::class, 'brokenLink'])->middleware('throttle:10,1,broken-link')->name('contact.brokenLink');

Route::redirect('policies', '/policies/privacy');
Route::get('policies/{policy}', PolicyController::class)->whereIn('policy', Policies::NAMES)->name('policies');

// Team invitations: signed links that expire and work once.
Route::middleware(['signed', 'throttle:20,1,invite'])->group(function () {
    Route::get('team/invite/{user}/{stamp}', [TeamInviteController::class, 'show'])->whereNumber('stamp')->name('team.invite');
    Route::post('team/invite/{user}/{stamp}', [TeamInviteController::class, 'store'])->whereNumber('stamp')->name('team.invite.accept');
});

// Anyone can look at free tables; booking needs an account.
Route::get('reservations', [ReservationController::class, 'create'])->name('reservations.create');
Route::get('reservations/availability', [ReservationController::class, 'availability'])->middleware('throttle:120,1,tables')->name('reservations.availability');

Route::middleware('auth')->group(function () {
    Route::post('favourites/{dish:slug}', [FavouriteController::class, 'store'])->name('favourites.store');
    Route::delete('favourites/{dish:slug}', [FavouriteController::class, 'destroy'])->name('favourites.destroy');

    // Ordering needs an account: contact details come from it, so there is no guest checkout.
    Route::get('checkout', [CheckoutController::class, 'show'])->name('checkout');
    Route::post('checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:90,1,quote')->name('checkout.quote');
    Route::post('checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1,order')->name('checkout.store');

    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('orders/{order}/pay', [OrderController::class, 'pay'])->name('orders.pay');
    Route::get('orders/{order}/paid', [OrderController::class, 'paymentReturn'])->name('orders.payment-return');

    Route::post('orders/{order}/cancel', CancelOrderController::class)->name('orders.cancel');
    Route::post('orders/{order}/rating', [OrderController::class, 'rate'])->name('orders.rate');

    Route::get('account', AccountController::class)->name('account');
    Route::get('geo/reverse', [GeoController::class, 'reverse'])->middleware('throttle:30,1,geo')->name('geo.reverse');
    Route::get('geo/suggest', [GeoController::class, 'suggest'])->middleware('throttle:60,1,geo-suggest')->name('geo.suggest');
    Route::patch('account/profile', [AccountProfileController::class, 'update'])->name('account.profile.update');
    Route::post('account/addresses', [AddressController::class, 'store'])->name('account.addresses.store');
    Route::post('account/addresses/{address}/default', [AddressController::class, 'makeDefault'])->name('account.addresses.default');
    Route::delete('account/addresses/{address}', [AddressController::class, 'destroy'])->name('account.addresses.destroy');
    Route::post('account/cards/{card}/default', [PaymentMethodController::class, 'makeDefault'])->middleware('throttle:20,1,cards')->name('account.cards.default');
    Route::delete('account/cards/{card}', [PaymentMethodController::class, 'destroy'])->middleware('throttle:20,1,cards')->name('account.cards.destroy');

    Route::post('reservations', [ReservationController::class, 'store'])->middleware('throttle:10,1,booking')->name('reservations.store');
    Route::get('reservations/{reservation}', [ReservationController::class, 'show'])->name('reservations.show');
    Route::post('reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->name('reservations.cancel');
    Route::get('reservations/{reservation}/card', [ReservationController::class, 'card'])->name('reservations.card');
    Route::get('reservations/{reservation}/card/done', [ReservationController::class, 'cardReturn'])->name('reservations.card-return');
});

Route::middleware(['auth', 'verified'])->group(function () {});

// Staff screens. Kitchen access: Owner, Manager, Staff and Kitchen roles.
Route::middleware(['auth', 'can:kitchen.view'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('kitchen', KitchenController::class)->name('kitchen');
    Route::post('kitchen/{order}/start', [KitchenController::class, 'start'])->name('kitchen.start');
    Route::post('kitchen/{order}/bump', [KitchenController::class, 'bump'])->name('kitchen.bump');
    // Receipts need orders.manage too; the controller checks.
    Route::get('orders/{order}/print/{kind}', PrintOrderController::class)->name('orders.print');
});

// Menu & slots. Everyone on the floor and in the kitchen can mark dishes sold out.
Route::middleware(['auth', 'can:menu.sold-out'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('availability', AvailabilityController::class)->name('availability');
    Route::post('availability/dishes/{dish}', [AvailabilityController::class, 'dish'])->name('availability.dish');
});

// Today: scheduled orders and bookings. Owner, Manager and Staff.
Route::middleware(['auth', 'can:orders.manage', 'can:reservations.check-in'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('today', TodayController::class)->name('today');
    Route::post('today/bookings/{reservation}', [TodayController::class, 'booking'])->name('today.booking');
});

// Orders board. Owner, Manager and Staff.
Route::middleware(['auth', 'can:orders.manage'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('orders', OrdersBoardController::class)->name('orders');
    Route::post('orders/{order}/accept', [OrdersBoardController::class, 'accept'])->name('orders.accept');
    Route::post('orders/{order}/reject', [OrdersBoardController::class, 'reject'])->name('orders.reject');
    Route::post('orders/{order}/undo', [OrdersBoardController::class, 'undo'])->name('orders.undo');
    Route::post('orders/{order}/cancel', [OrdersBoardController::class, 'cancel'])->name('orders.cancel');
    Route::post('orders/{order}/ready', [OrdersBoardController::class, 'ready'])->name('orders.ready');
    Route::post('orders/{order}/rider', [OrdersBoardController::class, 'assignRider'])->middleware('can:deliveries.assign')->name('orders.rider');
    Route::post('orders/{order}/complete', [OrdersBoardController::class, 'complete'])->name('orders.complete');

    Route::post('availability/online', [AvailabilityController::class, 'online'])->name('availability.online');
    Route::post('availability/slots', [AvailabilityController::class, 'slot'])->name('availability.slot');
    Route::post('availability/riders/{rider}', [AvailabilityController::class, 'rider'])->name('availability.rider');
});

require __DIR__.'/settings.php';

// The rider's phone page: their personal link is the key, so no sign-in.
Route::middleware('throttle:60,1,rider')->group(function () {
    Route::get('r/{token}', [RiderController::class, 'show'])->name('rider.show');
    Route::post('r/{token}/orders/{order}/delivered', [RiderController::class, 'delivered'])->name('rider.delivered');
});

// Unknown addresses go through the web middleware, so the not-found page knows who's signed in.
Route::fallback(fn () => abort(404));
