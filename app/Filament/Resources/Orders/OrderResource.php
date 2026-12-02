<?php

namespace App\Filament\Resources\Orders;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Models\Order;
use App\Models\OrderItem;
use App\Orders\CancelOrder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * A simple order board: move each order through the kitchen and out the door.
 * Every step is timed and shows on the customer's tracking page.
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Floor';

    protected static ?int $navigationSort = -1;

    protected static ?string $recordTitleAttribute = 'number';

    public static function table(Table $table): Table
    {
        $tz = config('ember.timezone');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('items')->where('status', '!=', OrderStatus::AwaitingPayment->value))
            ->defaultSort('placed_at', 'desc')
            ->poll('20s')
            ->columns([
                TextColumn::make('number')
                    ->weight('bold')
                    ->description(fn (Order $o) => ($o->scheduled_for ? 'For '.$o->scheduled_for->setTimezone($tz)->format('D g:i a') : 'ASAP').' · placed '.$o->placed_at?->setTimezone($tz)->format('g:i a'))
                    ->searchable(),
                TextColumn::make('contact_name')
                    ->label('Customer')
                    ->description(fn (Order $o) => $o->contact_phone)
                    ->searchable(['contact_name', 'contact_phone']),
                TextColumn::make('items_summary')
                    ->label('Items')
                    ->state(fn (Order $o) => $o->items->map(fn (OrderItem $i) => $i->quantity.' × '.$i->name.($i->choiceSummary() ? ' ('.$i->choiceSummary().')' : '').($i->note ? ' · Note: '.$i->note : ''))->all())
                    ->listWithLineBreaks()
                    ->size('sm')
                    ->wrap(),
                TextColumn::make('fulfilment')
                    ->formatStateUsing(fn (Fulfilment $state) => $state->label())
                    ->description(fn (Order $o) => $o->fulfilment === Fulfilment::Delivery ? collect($o->address)->only(['line1', 'city'])->filter()->join(', ') : null)
                    ->size('sm'),
                TextColumn::make('total')
                    ->money('usd')
                    ->description(fn (Order $o) => $o->payment_method->label($o->fulfilment).($o->payment_status === PaymentStatus::Paid ? ' · Paid' : '')),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (OrderStatus $state) => $state->label())
                    ->color(fn (OrderStatus $state) => match ($state) {
                        OrderStatus::Received => 'warning',
                        OrderStatus::Preparing, OrderStatus::Ready => 'info',
                        OrderStatus::OutForDelivery => 'primary',
                        OrderStatus::Completed => 'success',
                        default => 'gray',
                    }),
            ])
            ->filters([
                TernaryFilter::make('active')
                    ->label('Show')
                    ->trueLabel('Open orders')
                    ->falseLabel('Finished orders')
                    ->placeholder('All orders')
                    ->default(true)
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value]),
                        false: fn (Builder $query) => $query->whereIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value]),
                    ),
                SelectFilter::make('fulfilment')
                    ->options([Fulfilment::Delivery->value => 'Delivery', Fulfilment::Pickup->value => 'Pickup']),
            ])
            ->recordActions([
                Action::make('advance')
                    ->label(fn (Order $o) => match ($o->nextStatus()) {
                        OrderStatus::Preparing => 'Start preparing',
                        OrderStatus::Ready => 'Mark ready',
                        OrderStatus::OutForDelivery => 'Out for delivery',
                        OrderStatus::Completed => $o->fulfilment === Fulfilment::Delivery ? 'Delivered' : 'Collected',
                        default => '',
                    })
                    ->button()
                    ->color('primary')
                    ->visible(fn (Order $o) => $o->nextStatus() !== null && Gate::allows('update', $o))
                    ->action(fn (Order $o) => $o->moveTo($o->nextStatus())),
                Action::make('cancel')
                    ->label('Cancel')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('The customer will see the order as cancelled. Paid card orders are refunded in full.')
                    ->visible(fn (Order $o) => in_array($o->status, [OrderStatus::Received, OrderStatus::Preparing], true) && Gate::allows('cancel', $o))
                    ->action(function (Order $o, CancelOrder $cancel) {
                        try {
                            $cancel->handle($o, 'Cancelled by the team');
                        } catch (\RuntimeException $e) {
                            Notification::make()->title('Couldn’t cancel')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->emptyStateHeading('No open orders')
            ->emptyStateDescription('New orders appear here automatically.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageOrders::route('/'),
        ];
    }
}
