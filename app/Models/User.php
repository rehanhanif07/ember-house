<?php

namespace App\Models;

use App\Enums\Ability;
use App\Enums\StaffRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Billable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string|null $email null for riders, who never sign in
 * @property string|null $phone
 * @property Carbon|null $invited_at set while a team invitation is waiting
 * @property string|null $vehicle
 * @property bool $rider_paused
 * @property bool $on_shift riders only: appears when assigning deliveries
 * @property string|null $allergy_note shown on their kitchen tickets
 * @property string|null $staff_note
 * @property string|null $birthday month and day, like 03-05
 * @property Carbon|null $birthday_saved_at
 * @property Carbon|null $points_notice_at told their points are about to expire
 * @property Carbon|null $blocked_at can't order or book
 * @property Carbon|null $deletion_requested_at
 * @property Carbon|null $erased_at personal details deleted; kept for past orders
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'phone', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'staff_note', 'blocked_at', 'rider_token'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Only team members whose role allows dashboard sign-in can open /admin.
     * Customers (no role) and riders are refused.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->can(Ability::DashboardAccess->value);
    }

    /** Their team role, or null for customers. */
    public function teamRole(): ?StaffRole
    {
        return StaffRole::tryFrom((string) $this->roles->first()?->name);
    }

    /** @return HasMany<Address, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * People with a customer account. The team, riders and erased accounts aren't customers.
     *
     * @param  Builder<User>  $query
     */
    public function scopeCustomers(Builder $query): void
    {
        $query->whereDoesntHave('roles')->whereNull('erased_at')->whereNotNull('email');
    }

    /** Sent from the contact page while signed in. */
    /** @return HasMany<ContactMessage, $this> */
    public function contactMessages(): HasMany
    {
        return $this->hasMany(ContactMessage::class);
    }

    /** @return HasMany<PointsEntry, $this> */
    public function pointsEntries(): HasMany
    {
        return $this->hasMany(PointsEntry::class);
    }

    public function pointsBalance(): int
    {
        return (int) $this->pointsEntries()->sum('points');
    }

    /** Dishes the customer saved with the heart on the menu. */
    public function favouriteDishes(): BelongsToMany
    {
        return $this->belongsToMany(Dish::class, 'favourites')->withTimestamps();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'on_shift' => 'boolean',
            'rider_paused' => 'boolean',
            'invited_at' => 'datetime',
            'blocked_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'erased_at' => 'datetime',
            'birthday_saved_at' => 'datetime',
            'points_notice_at' => 'datetime',
        ];
    }
}
