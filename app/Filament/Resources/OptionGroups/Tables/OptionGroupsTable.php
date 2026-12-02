<?php

namespace App\Filament\Resources\OptionGroups\Tables;

use App\Models\OptionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OptionGroupsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['choices', 'dishes'])->with('choices'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->weight('bold')
                    ->description(fn (OptionGroup $record) => $record->title)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('rule')
                    ->label('Rule')
                    ->state(fn (OptionGroup $record) => $record->rule())
                    ->badge()
                    ->color(fn (OptionGroup $record) => $record->is_required ? 'primary' : 'gray'),
                TextColumn::make('choices_list')
                    ->label('Choices')
                    ->state(fn (OptionGroup $record) => $record->choices->pluck('name')->join(', '))
                    ->limit(60)
                    ->size('sm'),
                TextColumn::make('dishes_count')
                    ->label('Used by')
                    ->formatStateUsing(fn (int $state) => $state.' '.str('dish')->plural($state))
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('Dishes using this group will stop showing it.'),
            ])
            ->emptyStateHeading('No option groups yet');
    }
}
