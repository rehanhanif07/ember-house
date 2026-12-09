<?php

namespace App\Enums;

/**
 * Permissions, matching the "What each role can do" grid in Admin → Team & roles.
 * Each case lists the roles that get it by default.
 */
enum Ability: string
{
    case DashboardAccess = 'dashboard.access';
    case OrdersManage = 'orders.manage';
    case KitchenView = 'kitchen.view';
    case MenuSoldOut = 'menu.sold-out';
    case DeliveriesAssign = 'deliveries.assign';
    case RefundsIssue = 'refunds.issue';
    case MenuEdit = 'menu.edit';
    case PromotionsManage = 'promotions.manage';
    case OperationsManage = 'operations.manage';
    case ReportsView = 'reports.view';
    case TeamManage = 'team.manage';
    case CustomersManage = 'customers.manage';
    case LoyaltyManage = 'loyalty.manage';
    case ReservationsManage = 'reservations.manage';
    case ReservationsCheckIn = 'reservations.check-in';
    case NoShowFeesCharge = 'no-show-fees.charge';
    case WebsiteEdit = 'website.edit';

    public function label(): string
    {
        return match ($this) {
            self::DashboardAccess => 'Sign in to the dashboard',
            self::OrdersManage => 'Accept and manage orders',
            self::KitchenView => 'Kitchen screen',
            self::MenuSoldOut => 'Mark dishes sold out',
            self::DeliveriesAssign => 'Assign deliveries to riders',
            self::RefundsIssue => 'Issue refunds',
            self::MenuEdit => 'Edit menu and prices',
            self::PromotionsManage => 'Promotions',
            self::OperationsManage => 'Hours, slots and fees',
            self::ReportsView => 'Reports and revenue',
            self::TeamManage => 'Team and roles',
            self::CustomersManage => 'Customers and points',
            self::LoyaltyManage => 'Loyalty program',
            self::ReservationsManage => 'Reservation rules',
            self::ReservationsCheckIn => 'Check in reservations',
            self::NoShowFeesCharge => 'Charge or waive no-show fees',
            self::WebsiteEdit => 'Edit website content and restaurant details',
        };
    }

    /** @return list<StaffRole> */
    public function defaultRoles(): array
    {
        $o = StaffRole::Owner;
        $m = StaffRole::Manager;
        $s = StaffRole::Staff;
        $k = StaffRole::Kitchen;

        return match ($this) {
            self::DashboardAccess, self::KitchenView, self::MenuSoldOut => [$o, $m, $s, $k],
            self::OrdersManage, self::DeliveriesAssign, self::ReservationsCheckIn => [$o, $m, $s],
            self::TeamManage => [$o],
            default => [$o, $m],
        };
    }
}
