<?php

namespace App\Filament\Pages;

use App\Enums\Ability;
use App\Enums\StaffRole;
use App\Filament\Resources\Team\TeamResource;
use App\Team\TeamRoster;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Spatie\Permission\Models\Role;

/** "What each role can do": one switch per role and permission. Owners only. */
class RolePermissions extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $navigationLabel = 'Roles & permissions';

    protected static ?string $navigationParentItem = 'Team & roles';

    protected static ?string $title = 'What each role can do';

    protected static ?string $slug = 'roles';

    protected string $view = 'filament.pages.role-permissions';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::TeamManage->value) ?? false;
    }

    public function toggle(string $role, string $ability): void
    {
        $role = StaffRole::from($role);
        $ability = Ability::from($ability);
        $allowed = ! Role::findByName($role->value, 'web')->permissions()->where('name', $ability->value)->exists();

        // TeamRoster checks again that this is an owner and that the switch may be changed.
        TeamResource::attempt(
            fn () => app(TeamRoster::class)->setPermission(auth()->user(), $role, $ability, $allowed),
            $role->label().($allowed ? ' can now: ' : ' can no longer: ').lcfirst($ability->label()),
        );
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $granted = Role::query()->with('permissions')->get()
            ->mapWithKeys(fn (Role $r) => [$r->name => $r->permissions->pluck('name')->all()]);

        return [
            'roles' => StaffRole::cases(),
            'rows' => collect(Ability::cases())->map(fn (Ability $a) => [
                'ability' => $a,
                'cells' => collect(StaffRole::cases())->map(fn (StaffRole $r) => [
                    'role' => $r,
                    'on' => in_array($a->value, $granted->get($r->value, []), true),
                    'editable' => TeamRoster::canEdit($r, $a),
                ]),
            ]),
        ];
    }
}
