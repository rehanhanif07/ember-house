<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Models\Category;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(60),
                TextInput::make('description')
                    ->helperText('Short line under the category heading on the menu.')
                    ->maxLength(160),
                Toggle::make('is_visible')
                    ->label('Show on website')
                    ->helperText('Hidden categories stay saved but customers can’t see them.')
                    ->default(true),
                Section::make('When it’s served')
                    ->description('Leave empty to serve all day, every day. Applies to every dish in the category.')
                    ->columns(2)
                    ->schema([
                        TimePicker::make('available_from')->label('From')->seconds(false),
                        TimePicker::make('available_until')->label('Until')->seconds(false),
                        CheckboxList::make('available_days')
                            ->label('Days')
                            ->options(self::DAYS)
                            ->columns(7)
                            ->columnSpanFull()
                            ->helperText('Tick none for every day.'),
                    ]),
            ]);
    }

    public static function servedLabel(Category $category): string
    {
        $days = $category->available_days ?: [];
        $dayLabel = match (true) {
            $days === [] || count($days) === 7 => '',
            array_values(array_map('intval', $days)) === [1, 2, 3, 4, 5] => 'Weekdays ',
            default => implode(', ', array_map(fn ($d) => self::DAYS[(int) $d] ?? $d, $days)).' ',
        };

        if (! $category->available_from && ! $category->available_until) {
            return $dayLabel === '' ? 'All day' : trim($dayLabel).', all day';
        }

        $fmt = fn (?string $t) => $t ? date('g:i a', strtotime($t)) : null;

        return $dayLabel.trim(($fmt($category->available_from) ?? 'opening').' – '.($fmt($category->available_until) ?? 'close'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->reorderable('position')
            ->defaultSort('position')
            ->modifyQueryUsing(fn ($query) => $query->withCount('dishes'))
            ->columns([
                TextColumn::make('name')
                    ->weight('bold')
                    ->description(fn (Category $record) => $record->description)
                    ->searchable(),
                TextColumn::make('dishes_count')
                    ->label('Dishes')
                    ->formatStateUsing(fn (int $state) => $state.' '.str('dish')->plural($state)),
                TextColumn::make('served')
                    ->label('Served')
                    ->state(fn (Category $record) => self::servedLabel($record)),
                ToggleColumn::make('is_visible')
                    ->label('Show on website'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->tooltip(fn (Category $record) => $record->dishes_count > 0 ? 'Move dishes out to delete' : null),
            ])
            ->emptyStateHeading('No categories yet')
            ->emptyStateDescription('Add one, then put dishes in it.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCategories::route('/'),
        ];
    }
}
