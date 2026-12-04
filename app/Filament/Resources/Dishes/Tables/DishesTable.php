<?php

namespace App\Filament\Resources\Dishes\Tables;

use App\Enums\DishStatus;
use App\Models\Category;
use App\Models\Dish;
use App\Support\Money;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

class DishesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['category', 'optionGroups']))
            ->defaultGroup(
                Group::make('category.name')
                    ->label('Category')
                    ->titlePrefixedWithLabel(false)
                    ->collapsible()
                    ->orderQueryUsing(fn ($query, string $direction) => $query->orderBy(
                        Category::query()->select('position')->whereColumn('categories.id', 'dishes.category_id'),
                        $direction,
                    )),
            )
            ->groupingSettingsHidden()
            ->defaultSort('position')
            ->reorderable('position')
            ->paginated([25, 50, 'all'])
            ->defaultPaginationPageOption(50)
            ->columns([
                ImageColumn::make('image_path')
                    ->label('')
                    ->disk('public')
                    ->imageSize(48)
                    ->extraImgAttributes(['class' => 'rounded-lg object-cover']),
                TextColumn::make('name')
                    ->label('Dish')
                    ->weight('bold')
                    ->description(fn (Dish $record) => str($record->description)->limit(70))
                    ->wrap()
                    ->grow()
                    ->extraAttributes(['style' => 'min-width: 13rem'])
                    ->searchable()
                    ->sortable(),
                TextColumn::make('price')
                    ->label('Price')
                    ->formatStateUsing(fn (Dish $record) => ($record->optionGroups->isNotEmpty() ? 'from ' : '').Money::format((float) $record->price))
                    ->description(fn (Dish $record) => $record->dealSaving() ? 'Save '.Money::format($record->dealSaving()) : null)
                    ->sortable(),
                TextColumn::make('optionGroups.name')
                    ->label('Options')
                    ->listWithLineBreaks()
                    ->limitList(3)
                    ->expandableLimitedList()
                    ->placeholder('No options')
                    ->size('sm'),
                TextColumn::make('availability_label')
                    ->label('Served')
                    ->placeholder('Whenever open')
                    ->size('sm'),
                SelectColumn::make('status')
                    ->label('Status')
                    ->options(DishStatus::options())
                    ->selectablePlaceholder(false),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->relationship('category', 'name', fn ($query) => $query->orderBy('position'))
                    ->preload(),
                SelectFilter::make('status')
                    ->options(DishStatus::options()),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()->iconButton(),
                ActionGroup::make([
                    RestoreAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('No dishes yet');
    }
}
