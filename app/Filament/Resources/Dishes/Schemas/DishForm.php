<?php

namespace App\Filament\Resources\Dishes\Schemas;

use App\Enums\Allergen;
use App\Enums\DishStatus;
use App\Enums\DishTag;
use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Dish;
use App\Models\OptionGroup;
use App\Support\Money;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DishForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Group::make()->columnSpan(2)->schema([
                    Section::make('Details')->columns(2)->schema([
                        TextInput::make('name')->required()->maxLength(80)->columnSpanFull(),
                        Select::make('category_id')
                            ->label('Category')
                            ->relationship('category', 'name', fn ($query) => $query->orderBy('position'))
                            ->required()
                            ->preload(),
                        TextInput::make('prep_minutes')
                            ->label('Ready in')
                            ->numeric()->minValue(1)->maxValue(240)
                            ->suffix('min'),
                        Textarea::make('description')->rows(3)->maxLength(400)->columnSpanFull(),
                        TextInput::make('price')
                            ->required()
                            ->numeric()->minValue(0)
                            ->prefix(fn () => Money::sign())
                            ->disabled(fn (?Dish $record) => $record?->dealItems()->exists() ?? false)
                            ->helperText(fn (?Dish $record) => $record?->dealItems()->exists() ? 'Set in Deals & promos.' : 'Starting price. Option choices add on top.'),
                        TextInput::make('compare_at_price')
                            ->label('Original price')
                            ->numeric()->minValue(0)
                            ->prefix(fn () => Money::sign())
                            ->disabled(fn (?Dish $record) => $record?->dealItems()->exists() ?? false)
                            ->helperText('Deals: what it costs separately. Shows “Save $X”.')
                            ->gt('price'),
                    ]),

                    Section::make('Options & sizes')
                        ->description('Choices customers make in the dish popup, in this order. Manage the groups under Menu → Options & sizes.')
                        ->schema([
                            Select::make('optionGroups')
                                ->hiddenLabel()
                                ->multiple()
                                ->relationship('optionGroups', 'name', fn ($query) => $query->whereNull('option_groups.deal_item_id'))
                                ->getOptionLabelFromRecordUsing(fn (OptionGroup $record) => $record->name.' — '.$record->rule())
                                ->preload()
                                ->searchable()
                                ->saveRelationshipsUsing(fn (Dish $record, ?array $state) => $record->syncOptionGroups($state ?? [])),
                        ]),

                    Section::make('Allergens')->schema([
                        CheckboxList::make('allergens')
                            ->hiddenLabel()
                            ->options(Allergen::options())
                            ->columns(4),
                        Textarea::make('allergen_note')
                            ->label('Allergen note shown to customers')
                            ->placeholder('Contains gluten, dairy and egg. All meat is halal.')
                            ->rows(2)
                            ->maxLength(255),
                    ]),
                ]),

                Group::make()->columnSpan(1)->schema([
                    Section::make('Photo')->schema([
                        FileUpload::make('image_path')
                            ->hiddenLabel()
                            ->image()
                            ->disk('public')
                            ->directory('menu')
                            ->visibility('public')
                            ->imageEditor()
                            ->maxSize(4096)
                            ->helperText('JPG or PNG, landscape works best. Max 4 MB.'),
                    ]),

                    Section::make('On the menu')->schema([
                        ToggleButtons::make('status')
                            ->hiddenLabel()
                            ->options(DishStatus::options())
                            ->colors(collect(DishStatus::cases())->mapWithKeys(fn (DishStatus $s) => [$s->value => $s->color()])->all())
                            ->default(DishStatus::Available->value)
                            ->required(),
                        CheckboxList::make('tags')
                            ->label('Badges')
                            ->options(DishTag::options()),
                        Toggle::make('is_special')
                            ->label('Chef’s special')
                            ->helperText('Featured at the top of the menu. Turning this on replaces the current special.'),
                    ]),

                    Section::make('Availability')
                        ->description('Leave empty to sell whenever you’re open.')
                        ->collapsed(fn (?Dish $record) => ! ($record?->available_from || $record?->available_until || $record?->available_days))
                        ->schema([
                            Grid::make(2)->schema([
                                TimePicker::make('available_from')->label('From')->seconds(false),
                                TimePicker::make('available_until')->label('Until')->seconds(false),
                            ]),
                            CheckboxList::make('available_days')
                                ->label('Days')
                                ->options(CategoryResource::DAYS)
                                ->columns(4)
                                ->helperText('Tick none for every day.'),
                            TextInput::make('availability_label')
                                ->label('Label on the menu')
                                ->placeholder('Dinner only · from 5 pm')
                                ->maxLength(60),
                        ]),
                ]),
            ]);
    }
}
