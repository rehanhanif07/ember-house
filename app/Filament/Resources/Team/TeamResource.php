<?php

namespace App\Filament\Resources\Team;

use App\Enums\StaffRole;
use App\Filament\Resources\Team\Pages\ManageTeam;
use App\Models\User;
use App\Team\TeamException;
use App\Team\TeamRoster;
use BackedEnum;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TeamResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'team';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Team & roles';

    protected static ?int $navigationSort = 9;

    protected static ?string $modelLabel = 'team member';

    protected static ?string $recordTitleAttribute = 'name';

    /** Only people with a team role. Customers never appear here. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('roles')
            ->with('roles')
            ->addSelect([
                'users.*',
                'last_activity' => DB::table('sessions')->selectRaw('max(last_activity)')->whereColumn('sessions.user_id', 'users.id'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->weight('bold')
                    ->description(fn (User $record) => $record->teamRole() === StaffRole::Rider
                        ? collect([$record->phone, $record->vehicle])->filter()->join(' · ')
                        : $record->email)
                    ->searchable(['name', 'email', 'phone'])
                    ->sortable(),
                TextColumn::make('role')
                    ->state(fn (User $record) => $record->teamRole()?->label())
                    ->badge()
                    ->color(fn (User $record) => $record->teamRole() === StaffRole::Owner ? 'primary' : 'gray'),
                TextColumn::make('state')
                    ->label('Status')
                    ->state(fn (User $record) => match (true) {
                        $record->teamRole() === StaffRole::Rider => $record->rider_paused ? 'Paused' : 'Available',
                        $record->invited_at !== null => $record->invited_at->lt(now()->subDays(TeamRoster::INVITE_DAYS)) ? 'Invite expired' : 'Invited',
                        default => 'Active',
                    })
                    ->badge()
                    ->color(fn (string $state) => in_array($state, ['Active', 'Available'], true) ? 'success' : 'warning'),
                TextColumn::make('last_seen')
                    ->label('Last seen')
                    ->state(fn (User $record) => match (true) {
                        $record->teamRole() === StaffRole::Rider => 'Doesn’t sign in',
                        $record->last_activity !== null => Carbon::createFromTimestamp((int) $record->last_activity)->diffForHumans(),
                        default => 'Not signed in recently',
                    })
                    ->size('sm'),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->options(collect(StaffRole::cases())->mapWithKeys(fn (StaffRole $r) => [$r->value => $r->label()])->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', $data['value']))
                        : $query),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('changeRole')
                        ->label('Change role')
                        ->icon(Heroicon::OutlinedKey)
                        ->visible(fn (User $record) => ! $record->is(auth()->user()) && $record->teamRole() !== StaffRole::Rider)
                        ->fillForm(fn (User $record) => ['role' => $record->teamRole()?->value])
                        ->schema([
                            Select::make('role')->options(self::signInRoles())->selectablePlaceholder(false)->required(),
                        ])
                        ->action(fn (User $record, array $data, TeamRoster $team) => self::attempt(
                            fn () => $team->changeRole(auth()->user(), $record, StaffRole::from($data['role'])),
                            "{$record->name} is now ".StaffRole::from($data['role'])->label(),
                        )),
                    Action::make('resendInvite')
                        ->label('Send a new invite')
                        ->icon(Heroicon::OutlinedEnvelope)
                        ->visible(fn (User $record) => $record->invited_at !== null)
                        ->action(fn (User $record, TeamRoster $team) => self::attempt(
                            fn () => $team->resendInvite(auth()->user(), $record),
                            "New invite sent to {$record->email}",
                        )),
                    Action::make('riderLink')
                        ->label('Phone link')
                        ->icon(Heroicon::OutlinedDevicePhoneMobile)
                        ->visible(fn (User $record) => $record->teamRole() === StaffRole::Rider)
                        ->modalHeading(fn (User $record) => "{$record->name}’s phone link")
                        ->modalDescription('Send this to the rider (text or WhatsApp) or let them scan the code. They bookmark it and see their deliveries there. Anyone with the link can see the rider’s current deliveries, so make a new one if a phone is lost.')
                        ->modalContent(fn (User $record, TeamRoster $team) => view('filament.team.rider-link', self::riderLinkView($team->riderLink(auth()->user(), $record))))
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Close'),
                    Action::make('newRiderLink')
                        ->label('Make a new phone link')
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->visible(fn (User $record) => $record->teamRole() === StaffRole::Rider)
                        ->requiresConfirmation()
                        ->modalDescription('The old link stops working straight away. Send the rider the new one.')
                        ->action(fn (User $record, TeamRoster $team) => self::attempt(
                            fn () => $team->newRiderLink(auth()->user(), $record),
                            "New link made for {$record->name}. Open “Phone link” to send it.",
                        )),
                    Action::make('editRider')
                        ->label('Edit phone and vehicle')
                        ->icon(Heroicon::OutlinedPhone)
                        ->visible(fn (User $record) => $record->teamRole() === StaffRole::Rider)
                        ->fillForm(fn (User $record) => ['phone' => $record->phone, 'vehicle' => $record->vehicle])
                        ->schema(self::riderFields())
                        ->action(fn (User $record, array $data, TeamRoster $team) => self::attempt(
                            fn () => $team->updateRider(auth()->user(), $record, $data['phone'], $data['vehicle']),
                            "{$record->name} updated",
                        )),
                    Action::make('pauseRider')
                        ->label(fn (User $record) => $record->rider_paused ? 'Resume' : 'Pause')
                        ->icon(fn (User $record) => $record->rider_paused ? Heroicon::OutlinedPlay : Heroicon::OutlinedPause)
                        ->visible(fn (User $record) => $record->teamRole() === StaffRole::Rider)
                        ->action(fn (User $record, TeamRoster $team) => self::attempt(
                            fn () => $team->setRiderPaused(auth()->user(), $record, ! $record->rider_paused),
                            fn () => $record->name.($record->rider_paused ? ' is paused' : ' can be put on shift again'),
                        )),
                    Action::make('remove')
                        ->label('Remove from team')
                        ->icon(Heroicon::OutlinedUserMinus)
                        ->color('danger')
                        ->visible(fn (User $record) => ! $record->is(auth()->user()))
                        ->requiresConfirmation()
                        ->modalHeading(fn (User $record) => "Remove {$record->name} from the team?")
                        ->modalDescription('They lose access to every staff screen straight away. Their past orders and deliveries stay.')
                        ->modalSubmitActionLabel('Remove')
                        ->action(fn (User $record, TeamRoster $team) => self::attempt(
                            fn () => $team->remove(auth()->user(), $record),
                            "{$record->name} no longer has access",
                        )),
                ]),
            ]);
    }

    /** @return array<string, string> */
    public static function signInRoles(): array
    {
        return collect(StaffRole::cases())
            ->reject(fn (StaffRole $r) => $r === StaffRole::Rider)
            ->mapWithKeys(fn (StaffRole $r) => [$r->value => $r->label()])
            ->all();
    }

    /** @return array<int, Component> */
    /** @return array{url: string, qr: string} the link and a QR code of it, as SVG */
    public static function riderLinkView(string $url): array
    {
        $qr = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($url);

        return ['url' => $url, 'qr' => $qr];
    }

    public static function riderFields(): array
    {
        return [
            TextInput::make('phone')
                ->label('Mobile number')
                ->tel()
                ->telRegex('/^[0-9+()\-.\s]{7,30}$/')
                ->required(),
            ToggleButtons::make('vehicle')
                ->options(array_combine(TeamRoster::VEHICLES, TeamRoster::VEHICLES))
                ->default('Scooter')
                ->inline()
                ->required(),
        ];
    }

    /** Runs a team change and shows how it went. */
    public static function attempt(Closure $change, string|Closure $done): void
    {
        try {
            $change();
            Notification::make()->title($done instanceof Closure ? $done() : $done)->success()->send();
        } catch (TeamException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTeam::route('/'),
        ];
    }
}
