<?php

namespace App\Filament\Resources\OptionGroups\Schemas;

use App\Enums\SelectionType;
use App\Support\Money;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;

class OptionGroupForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Group')->columns(2)->schema([
                    TextInput::make('name')
                        ->label('Admin name')
                        ->helperText('Only staff see this, e.g. “Pizza size”.')
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(60),
                    TextInput::make('title')
                        ->label('Heading customers see')
                        ->placeholder('Choose your size')
                        ->required()
                        ->maxLength(60),
                    TextInput::make('hint')
                        ->label('Hint under the heading')
                        ->placeholder('Pick up to 3')
                        ->maxLength(80)
                        ->columnSpanFull(),
                    ToggleButtons::make('selection')
                        ->label('How customers choose')
                        ->options(SelectionType::options())
                        ->default(SelectionType::Single->value)
                        ->inline()
                        ->live()
                        ->required(),
                    TextInput::make('max_choices')
                        ->label('Most they can pick')
                        ->numeric()->minValue(1)->maxValue(20)
                        ->placeholder('No limit')
                        ->visible(fn (Get $get) => $get('selection') === SelectionType::Multiple->value || $get('selection') === SelectionType::Multiple),
                    Toggle::make('is_required')
                        ->label('Customer must choose'),
                    Toggle::make('is_free')
                        ->label('Removals (hide prices)')
                        ->helperText('For “No onions” style choices.'),
                ]),

                Section::make('Choices')->schema([
                    Repeater::make('choices')
                        ->hiddenLabel()
                        ->relationship()
                        ->orderColumn('position')
                        ->reorderableWithDragAndDrop()
                        ->defaultItems(1)
                        ->addActionLabel('Add choice')
                        ->compact()
                        ->table([
                            TableColumn::make('Name')->markAsRequired(),
                            TableColumn::make('Adds')->width('9rem'),
                            TableColumn::make('Note')->width('12rem'),
                            TableColumn::make('Pre-selected')->width('7rem')->alignment(Alignment::Center),
                            TableColumn::make('Available')->width('7rem')->alignment(Alignment::Center),
                        ])
                        ->schema([
                            TextInput::make('name')->required()->maxLength(60),
                            TextInput::make('price')
                                ->numeric()->minValue(0)->default(0)
                                ->prefix(fn () => Money::sign()),
                            TextInput::make('note')
                                ->placeholder('Optional')
                                ->maxLength(60),
                            Toggle::make('is_default'),
                            Toggle::make('is_available')->default(true),
                        ]),
                ]),
            ]);
    }
}
