<?php

namespace App\Filament\Resources\Team\Pages;

use App\Enums\StaffRole;
use App\Filament\Resources\Team\TeamResource;
use App\Team\TeamRoster;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageTeam extends ManageRecords
{
    protected static string $resource = TeamResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('addRider')
                ->label('Add rider')
                ->icon(Heroicon::OutlinedTruck)
                ->color('gray')
                ->modalDescription('Riders don’t need a login: send them their phone link from the team list. Switch them on shift in Menu & slots so staff can give them deliveries.')
                ->modalSubmitActionLabel('Add rider')
                ->schema([
                    TextInput::make('name')->required()->minLength(2)->maxLength(120),
                    ...TeamResource::riderFields(),
                ])
                ->action(fn (array $data, TeamRoster $team) => TeamResource::attempt(
                    fn () => $team->addRider(auth()->user(), $data['name'], $data['phone'], $data['vehicle']),
                    $data['name'].' added as a rider',
                )),
            Action::make('invite')
                ->label('Invite someone')
                ->icon(Heroicon::OutlinedEnvelope)
                ->modalDescription('They get an email to set their own password. The link expires after '.TeamRoster::INVITE_DAYS.' days.')
                ->modalSubmitActionLabel('Send invite')
                ->schema([
                    Select::make('role')
                        ->options(TeamResource::signInRoles())
                        ->default(StaffRole::Staff->value)
                        ->selectablePlaceholder(false)
                        ->required(),
                    TextInput::make('name')->required()->minLength(2)->maxLength(120),
                    TextInput::make('email')->label('Work email')->email()->required()->maxLength(190),
                ])
                ->action(function (array $data, TeamRoster $team) {
                    $new = true;

                    TeamResource::attempt(
                        function () use ($data, $team, &$new) {
                            $new = $team->invite(auth()->user(), $data['name'], $data['email'], StaffRole::from($data['role']));
                        },
                        fn () => $new ? 'Invite sent to '.$data['email'] : 'They already had an account, so they can sign in now',
                    );
                }),
        ];
    }
}
