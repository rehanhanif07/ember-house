<?php

namespace App\Policies;

use App\Enums\Ability;
use App\Models\PromoCode;
use App\Models\User;

/** Promo codes are run by whoever has "Promotions" (Owner and Manager by default). */
class PromoCodePolicy
{
    private function allowed(User $user): bool
    {
        return $user->can(Ability::PromotionsManage->value);
    }

    public function viewAny(User $user): bool
    {
        return $this->allowed($user);
    }

    public function view(User $user, PromoCode $promo): bool
    {
        return $this->allowed($user);
    }

    public function create(User $user): bool
    {
        return $this->allowed($user);
    }

    public function update(User $user, PromoCode $promo): bool
    {
        return $this->allowed($user);
    }

    /** Codes that were used stay, so past orders keep their history. Switch them off instead. */
    public function delete(User $user, PromoCode $promo): bool
    {
        return $this->allowed($user) && ! $promo->orders()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
