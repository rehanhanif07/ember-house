<?php

namespace App\Customers;

use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Models\User;
use App\Support\Payments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Deletes a customer's account and personal details for good. Past orders and bookings
 * stay without their name, for tax records. Used by the customer and by the team.
 */
class EraseCustomer
{
    public const NAME = 'Deleted customer';

    /** @throws CustomerException when it has to wait, or Stripe refuses */
    public function handle(User $customer): void
    {
        DB::transaction(function () use ($customer) {
            $user = User::query()->lockForUpdate()->findOrFail($customer->id);
            $this->check($user);

            $orders = $user->orders();
            $orderIds = $orders->pluck('id');
            $hasHistory = $orderIds->isNotEmpty() || $user->reservations()->exists();

            DB::table('order_items')->whereIn('order_id', $orderIds)->update(['note' => null]);
            $user->orders()->update([
                'contact_name' => self::NAME, 'contact_phone' => '', 'contact_email' => '',
                'address' => null, 'rider_note' => null, 'sms_updates' => false,
            ]);
            $user->reservations()->update([
                'contact_name' => self::NAME, 'contact_phone' => '', 'contact_email' => '',
                'notes' => null, 'occasion' => null, 'high_chair' => false, 'accessible' => false,
                'card_hold' => 'none', 'stripe_payment_method' => null, 'card_label' => null,
            ]);

            $user->addresses()->delete();
            $user->favouriteDishes()->detach();
            $user->pointsEntries()->delete();
            $user->contactMessages()->delete();
            $user->passkeys()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            $stripeId = $user->stripe_id;

            if ($hasHistory) {
                $user->forceFill([
                    'name' => self::NAME, 'email' => null, 'phone' => null, 'password' => Str::password(40),
                    'remember_token' => null, 'email_verified_at' => null,
                    'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
                    'stripe_id' => null, 'pm_type' => null, 'pm_last_four' => null,
                    'allergy_note' => null, 'staff_note' => null, 'birthday' => null, 'birthday_saved_at' => null, 'points_notice_at' => null,
                    'blocked_at' => null, 'deletion_requested_at' => null, 'erased_at' => now(),
                ])->save();
            } else {
                $user->delete();
            }

            // Last, so a refusal from Stripe undoes everything above.
            if ($stripeId) {
                $this->deleteFromStripe($stripeId);
            }
        });
    }

    private function check(User $user): void
    {
        if ($user->roles()->exists()) {
            throw new CustomerException('This is a team account. An owner has to remove it from the team first.');
        }

        $openOrder = $user->orders()
            ->where(fn ($query) => $query
                ->whereIn('status', [OrderStatus::Received->value, OrderStatus::Preparing->value, OrderStatus::Ready->value, OrderStatus::OutForDelivery->value])
                // A card payment could still be going through.
                ->orWhere(fn ($pending) => $pending->where('status', OrderStatus::AwaitingPayment->value)->where('created_at', '>', now()->subDay())))
            ->value('number');

        if ($openOrder) {
            throw new CustomerException("Order {$openOrder} is still open. Finish or cancel it first.");
        }

        $booking = $user->reservations()
            ->whereIn('status', ReservationStatus::holdingSeats())
            ->where('starts_at', '>', now()->subDay())
            ->value('reference');

        if ($booking) {
            throw new CustomerException("Booking {$booking} is still open. Finish or cancel it first.");
        }
    }

    private function deleteFromStripe(string $stripeId): void
    {
        if (! Payments::cardEnabled()) {
            throw new CustomerException('This customer has saved details in Stripe, but Stripe isn’t connected. Nothing was deleted.');
        }

        try {
            User::stripe()->customers->delete($stripeId);
        } catch (Throwable $e) {
            report($e);

            throw new CustomerException('Stripe couldn’t delete their saved details, so nothing was deleted. Try again later.');
        }
    }
}
