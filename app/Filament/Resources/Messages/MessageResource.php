<?php

namespace App\Filament\Resources\Messages;

use App\Filament\Resources\Messages\Pages\ManageMessages;
use App\Models\ContactMessage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

/** What people sent from the contact page, and broken links they reported. */
class MessageResource extends Resource
{
    protected static ?string $model = ContactMessage::class;

    protected static ?string $slug = 'messages';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $navigationLabel = 'Messages';

    protected static ?string $navigationParentItem = 'Customers';

    protected static ?string $modelLabel = 'message';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->weight('bold')
                    ->description(fn (ContactMessage $record) => collect([$record->email, $record->phone])->filter()->join(' · '))
                    ->searchable(['name', 'email', 'phone', 'message', 'order_number']),
                TextColumn::make('topic')
                    ->state(fn (ContactMessage $record) => $record->topicLabel())
                    ->description(fn (ContactMessage $record) => $record->order_number)
                    ->badge()
                    ->color('gray'),
                TextColumn::make('message')->wrap()->grow(),
                TextColumn::make('created_at')
                    ->label('Received')
                    ->dateTime('M j, g:i a', config('ember.timezone'))
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('handled_at')
                    ->label('Show')
                    ->nullable()
                    ->trueLabel('Done')
                    ->falseLabel('To answer')
                    ->placeholder('All messages')
                    ->default(false),
                SelectFilter::make('topic')->options([...ContactMessage::TOPICS, ContactMessage::BROKEN_LINK => 'Broken link']),
            ])
            ->recordActions([
                Action::make('reply')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn (ContactMessage $record) => $record->email !== null)
                    ->url(fn (ContactMessage $record) => 'mailto:'.rawurlencode((string) $record->email).'?subject='.rawurlencode('Your message to Ember House')),
                Action::make('done')
                    ->label(fn (ContactMessage $record) => $record->handled_at ? 'Reopen' : 'Mark as done')
                    ->icon(Heroicon::OutlinedCheck)
                    ->action(function (ContactMessage $record) {
                        Gate::authorize('update', $record);
                        $record->forceFill(['handled_at' => $record->handled_at ? null : now()])->save();
                    }),
            ])
            ->emptyStateHeading('No messages to answer')
            ->emptyStateDescription('Messages from the contact page appear here.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageMessages::route('/'),
        ];
    }
}
