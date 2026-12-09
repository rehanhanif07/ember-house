<?php

namespace App\Enums;

/**
 * Team roles. Customers have no role.
 * Riders are listed so staff can assign deliveries to them. They don't sign in: they open
 * their deliveries from a personal phone link (Team → Phone link).
 */
enum StaffRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Staff = 'staff';
    case Kitchen = 'kitchen';
    case Rider = 'rider';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::Staff => 'Staff',
            self::Kitchen => 'Kitchen',
            self::Rider => 'Rider',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }
}
