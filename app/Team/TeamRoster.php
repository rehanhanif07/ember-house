<?php

namespace App\Team;

use App\Enums\Ability;
use App\Enums\OrderStatus;
use App\Enums\StaffRole;
use App\Models\Order;
use App\Models\User;
use App\Notifications\TeamInvitation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Every change to the team goes through here. Two rules keep the restaurant from
 * being locked out: only owners manage the team, and nobody can change or remove
 * themselves. So whoever makes the last change is still an owner.
 */
class TeamRoster
{
    public const VEHICLES = ['Bike', 'Scooter', 'Car'];

    public const INVITE_DAYS = 7;

    /** Roles whose permissions can be changed. Owner always has everything; riders never sign in. */
    public const EDITABLE_ROLES = [StaffRole::Manager, StaffRole::Staff, StaffRole::Kitchen];

    /** Invite someone who signs in. Returns false when they already had a customer account. */
    public function invite(User $actor, string $name, string $email, StaffRole $role): bool
    {
        $this->authorize($actor);

        if ($role === StaffRole::Rider) {
            throw new TeamException('Riders don’t sign in. Use “Add rider” instead.');
        }

        $email = Str::lower(trim($email));
        $existing = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($existing?->roles()->exists()) {
            throw new TeamException("{$existing->name} is already on the team.");
        }

        // Anyone can register an address they don't own, so only a verified account gets staff access.
        if ($existing && $existing->email_verified_at === null) {
            throw new TeamException('That address belongs to a customer account that hasn’t been verified. Ask them to verify their email first.');
        }

        if ($existing) {
            $existing->syncRoles([$role->value]);
            $existing->notify(new TeamInvitation($role, null));

            return false;
        }

        $user = DB::transaction(function () use ($name, $email, $role) {
            $user = new User(['name' => trim($name), 'email' => $email, 'password' => Str::password(40)]);
            $user->invited_at = now();
            $user->save();
            $user->assignRole($role->value);

            return $user;
        });

        $this->sendInvite($user, $role);

        return true;
    }

    /** A new link; the old one stops working. */
    public function resendInvite(User $actor, User $member): void
    {
        $this->authorize($actor);

        if ($member->invited_at === null || ! $member->teamRole()) {
            throw new TeamException("{$member->name} has already joined.");
        }

        $member->forceFill(['invited_at' => now()])->save();
        $this->sendInvite($member, $member->teamRole());
    }

    public function addRider(User $actor, string $name, string $phone, string $vehicle): User
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($name, $phone, $vehicle) {
            $rider = new User(['name' => trim($name), 'phone' => $phone, 'password' => Str::password(40)]);
            $rider->vehicle = $vehicle;
            $rider->rider_token = self::newToken();
            $rider->save();
            $rider->assignRole(StaffRole::Rider->value);

            return $rider;
        });
    }

    /** The rider's personal phone link. Made the first time it's asked for. */
    public function riderLink(User $actor, User $rider): string
    {
        $this->authorize($actor);
        $this->mustBeRider($rider);

        if (! $rider->rider_token) {
            $rider->forceFill(['rider_token' => self::newToken()])->save();
        }

        return route('rider.show', $rider->rider_token);
    }

    /** A new link; the old one stops working at once (a lost phone, someone who left). */
    public function newRiderLink(User $actor, User $rider): string
    {
        $this->authorize($actor);
        $this->mustBeRider($rider);
        $rider->forceFill(['rider_token' => self::newToken()])->save();

        return route('rider.show', $rider->rider_token);
    }

    private static function newToken(): string
    {
        return Str::random(40);
    }

    public function updateRider(User $actor, User $rider, string $phone, string $vehicle): void
    {
        $this->authorize($actor);
        $this->mustBeRider($rider);

        $rider->forceFill(['phone' => $phone, 'vehicle' => $vehicle])->save();
    }

    /** A paused rider stays on the team but can't be put on shift. */
    public function setRiderPaused(User $actor, User $rider, bool $paused): void
    {
        $this->authorize($actor);
        $this->mustBeRider($rider);

        if ($paused) {
            $this->mustNotBeOut($rider);
        }

        $rider->forceFill(['rider_paused' => $paused, 'on_shift' => $paused ? false : $rider->on_shift])->save();
    }

    public function changeRole(User $actor, User $member, StaffRole $role): void
    {
        DB::transaction(function () use ($actor, $member, $role) {
            $this->lockTeam($actor);
            $this->mustNotBeSelf($actor, $member, 'change your own role');

            if ($role === StaffRole::Rider || $member->hasRole(StaffRole::Rider->value) || ! $member->teamRole()) {
                throw new TeamException('That role change isn’t possible.');
            }

            $member->syncRoles([$role->value]);
        });
    }

    /** Takes someone off the team. Their account and past work stay. */
    public function remove(User $actor, User $member): void
    {
        DB::transaction(function () use ($actor, $member) {
            $this->lockTeam($actor);
            $this->mustNotBeSelf($actor, $member, 'remove yourself');
            $this->mustNotBeOut($member);

            $member->syncRoles([]);
            // A removed rider's phone link stops working.
            $member->forceFill(['invited_at' => null, 'on_shift' => false, 'rider_paused' => false, 'rider_token' => null])->save();
        });
    }

    /** Switch one permission for one role on the grid. */
    public function setPermission(User $actor, StaffRole $role, Ability $ability, bool $allowed): void
    {
        $this->authorize($actor);

        if (! self::canEdit($role, $ability)) {
            throw new TeamException('That permission can’t be changed.');
        }

        $record = Role::findByName($role->value, 'web');
        $permission = Permission::findOrCreate($ability->value, 'web');

        $allowed ? $record->givePermissionTo($permission) : $record->revokePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public static function canEdit(StaffRole $role, Ability $ability): bool
    {
        return in_array($role, self::EDITABLE_ROLES, true) && $ability !== Ability::TeamManage;
    }

    private function sendInvite(User $user, StaffRole $role): void
    {
        $user->notify(new TeamInvitation($role, $user->invited_at->getTimestamp()));
    }

    private function authorize(User $actor): void
    {
        if (! $actor->hasRole(StaffRole::Owner->value) || ! $actor->can(Ability::TeamManage->value)) {
            throw new AuthorizationException('Only owners can manage the team.');
        }
    }

    /** One team change at a time, so two owners can't remove each other at the same moment. */
    private function lockTeam(User $actor): void
    {
        Role::query()->where('name', StaffRole::Owner->value)->lockForUpdate()->first();
        $actor->unsetRelation('roles')->unsetRelation('permissions');
        $this->authorize($actor);
    }

    private function mustNotBeSelf(User $actor, User $member, string $what): void
    {
        if ($actor->is($member)) {
            throw new TeamException("You can’t {$what}. Ask another owner.");
        }
    }

    private function mustBeRider(User $rider): void
    {
        if (! $rider->hasRole(StaffRole::Rider->value)) {
            throw new TeamException("{$rider->name} isn’t a rider.");
        }
    }

    private function mustNotBeOut(User $rider): void
    {
        $order = Order::query()->where('rider_id', $rider->id)->where('status', OrderStatus::OutForDelivery->value)->value('number');

        if ($order) {
            throw new TeamException("{$rider->name} is out with order {$order}. Try again once it’s delivered.");
        }
    }
}
