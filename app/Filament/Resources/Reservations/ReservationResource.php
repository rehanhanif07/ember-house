<?php

namespace App\Filament\Resources\Reservations;

use App\Enums\ReservationStatus;
use App\Filament\Resources\Reservations\Pages\ManageReservations;
use App\Models\Reservation;
use App\Reservations\CardHold;
use App\Support\Payments;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Throwable;
use UnitEnum;

class ReservationResource extends Resource
{
    protected static ?string $model = Reservation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Floor';

    protected static ?string $recordTitleAttribute = 'reference';

    public static function table(Table $table): Table
    {
        $tz = config('ember.timezone');

        return $table
            ->defaultSort('starts_at')
            ->columns([
                TextColumn::make('starts_at')
                    ->label('Time')
                    ->formatStateUsing(fn (Reservation $record) => $record->localStart()->format('g:i a'))
                    ->description(fn (Reservation $record) => $record->localStart()->format('D M j'))
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('party_size')
                    ->label('Guests')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('contact_name')
                    ->label('Guest')
                    ->description(fn (Reservation $record) => $record->contact_phone)
                    ->searchable(['contact_name', 'contact_phone', 'contact_email', 'reference']),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (ReservationStatus $state) => $state->label())
                    ->color(fn (ReservationStatus $state) => $state->color()),
                TextColumn::make('seating')
                    ->formatStateUsing(fn ($state) => $state->label())
                    ->size('sm'),
                TextColumn::make('needs')
                    ->label('Notes')
                    ->state(fn (Reservation $record) => collect([
                        $record->occasion?->label(),
                        $record->high_chair ? 'High chair' : null,
                        $record->accessible ? 'Accessible table' : null,
                        $record->notes,
                    ])->filter()->join(' · ') ?: null)
                    ->placeholder('—')
                    ->wrap()
                    ->size('sm'),
                TextColumn::make('card_hold')
                    ->label('Card hold')
                    ->state(fn (Reservation $record) => match (true) {
                        $record->no_show_charged_at !== null => 'Fee charged',
                        $record->hasCardHold() => $record->card_label,
                        $record->card_hold === 'pending' => 'Waiting for card',
                        default => null,
                    })
                    ->placeholder('—')
                    ->size('sm'),
            ])
            ->filters([
                Filter::make('day')
                    ->schema([DatePicker::make('day')->label('Day')->default(now($tz)->toDateString())])
                    ->query(function (Builder $query, array $data) use ($tz) {
                        if (! ($data['day'] ?? null)) {
                            return $query;
                        }

                        $day = CarbonImmutable::parse($data['day'], $tz)->startOfDay();

                        return $query->whereBetween('starts_at', [$day->utc(), $day->addDay()->utc()]);
                    })
                    ->indicateUsing(fn (array $data) => ($data['day'] ?? null) ? 'Day: '.CarbonImmutable::parse($data['day'])->format('D M j') : null),
                SelectFilter::make('status')
                    ->options(collect(ReservationStatus::cases())->mapWithKeys(fn (ReservationStatus $s) => [$s->value => $s->label()])->all()),
            ])
            ->recordActions([
                Action::make('seat')
                    ->label('Check in')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->button()
                    ->visible(fn (Reservation $record) => $record->status === ReservationStatus::Confirmed && Gate::allows('checkIn', $record))
                    ->action(fn (Reservation $record) => $record->forceFill(['status' => ReservationStatus::Seated, 'seated_at' => now()])->save()),
                ActionGroup::make([
                    Action::make('complete')
                        ->label('Mark finished')
                        ->icon(Heroicon::OutlinedFlag)
                        ->visible(fn (Reservation $record) => $record->status === ReservationStatus::Seated && Gate::allows('checkIn', $record))
                        ->action(fn (Reservation $record) => $record->forceFill(['status' => ReservationStatus::Completed])->save()),
                    Action::make('noShow')
                        ->label('Mark no-show')
                        ->icon(Heroicon::OutlinedUserMinus)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Use this when nobody arrived. It frees the table; it doesn’t charge anything by itself.')
                        ->visible(fn (Reservation $record) => $record->status === ReservationStatus::Confirmed && $record->starts_at->isPast() && Gate::allows('checkIn', $record))
                        ->action(fn (Reservation $record) => $record->forceFill(['status' => ReservationStatus::NoShow])->save()),
                    Action::make('chargeNoShow')
                        ->label(fn (Reservation $record) => 'Charge no-show fee ($'.number_format($record->noShowFeeTotal(), 2).')')
                        ->icon(Heroicon::OutlinedCreditCard)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Charge the no-show fee?')
                        ->modalDescription(fn (Reservation $record) => 'This charges $'.number_format($record->noShowFeeTotal(), 2)." to {$record->card_label} for booking {$record->reference}. Only do this if nobody came and the guest didn’t cancel in time.")
                        ->modalSubmitActionLabel('Charge the fee')
                        ->visible(fn (Reservation $record) => $record->canChargeNoShowFee() && Payments::cardEnabled() && Gate::allows('chargeNoShow', $record))
                        ->action(function (Reservation $record, CardHold $hold) {
                            try {
                                $hold->chargeNoShow($record);
                                Notification::make()->title('No-show fee charged')->success()->send();
                            } catch (Throwable $e) {
                                report($e);
                                Notification::make()->title('The card couldn’t be charged')->body($e->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('cancel')
                        ->label('Cancel booking')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('gray')
                        ->requiresConfirmation()
                        ->visible(fn (Reservation $record) => $record->isUpcoming() && Gate::allows('update', $record))
                        ->action(fn (Reservation $record) => $record->forceFill(['status' => ReservationStatus::Cancelled, 'cancelled_at' => now()])->save()),
                ]),
            ])
            ->emptyStateHeading('No bookings for this day')
            ->emptyStateDescription('Pick another day in the filters.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageReservations::route('/'),
        ];
    }
}
