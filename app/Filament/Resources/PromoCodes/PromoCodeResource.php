<?php

namespace App\Filament\Resources\PromoCodes;

use App\Enums\PromoType;
use App\Filament\Resources\PromoCodes\Pages\ManagePromoCodes;
use App\Models\PromoCode;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class PromoCodeResource extends Resource
{
    protected static ?string $model = PromoCode::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?string $navigationLabel = 'Promo codes';

    protected static ?string $navigationParentItem = 'Deals & promos';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('code')
                    ->required()
                    ->maxLength(40)
                    ->alphaDash()
                    ->unique(ignoreRecord: true)
                    ->helperText('What customers type at checkout. Saved in capitals.')
                    ->extraInputAttributes(['style' => 'text-transform: uppercase']),
                TextInput::make('description')
                    ->label('Internal note')
                    ->maxLength(255),
                ToggleButtons::make('type')
                    ->options(collect(PromoType::cases())->mapWithKeys(fn (PromoType $t) => [$t->value => $t->label()])->all())
                    ->default(PromoType::Percent->value)
                    ->inline()
                    ->live()
                    ->required(),
                TextInput::make('value')
                    ->label('Discount')
                    ->numeric()
                    ->required()
                    ->minValue(0.01)
                    ->maxValue(fn (Get $get) => self::isPercent($get('type')) ? 100 : 1000)
                    ->prefix(fn (Get $get) => self::isPercent($get('type')) ? null : Money::sign())
                    ->suffix(fn (Get $get) => self::isPercent($get('type')) ? '%' : null),
                Section::make('Limits')
                    ->description('All optional.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('min_subtotal')->label('Minimum order')->numeric()->minValue(0)->prefix(fn () => Money::sign()),
                        TextInput::make('max_uses')->label('Total uses')->numeric()->integer()->minValue(1),
                        TextInput::make('max_uses_per_customer')->label('Uses per customer')->numeric()->integer()->minValue(1),
                        Toggle::make('is_active')->label('Active')->default(true)->inline(false),
                        DateTimePicker::make('starts_at')->label('Starts')->seconds(false),
                        DateTimePicker::make('ends_at')->label('Ends')->seconds(false)->after('starts_at'),
                    ]),
            ]);
    }

    private static function isPercent(mixed $type): bool
    {
        return $type === PromoType::Percent || $type === PromoType::Percent->value;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->withCount('orders'))
            ->columns([
                TextColumn::make('code')
                    ->weight('bold')
                    ->copyable()
                    ->description(fn (PromoCode $record) => $record->description)
                    ->searchable(),
                TextColumn::make('summary')
                    ->label('Discount')
                    ->state(fn (PromoCode $record) => $record->summary())
                    ->badge(),
                TextColumn::make('limits')
                    ->label('Limits')
                    ->state(fn (PromoCode $record) => collect([
                        $record->min_subtotal ? 'Min '.Money::format((float) $record->min_subtotal) : null,
                        $record->max_uses ? $record->max_uses.' uses' : null,
                        $record->max_uses_per_customer ? $record->max_uses_per_customer.' per customer' : null,
                        $record->ends_at ? 'Ends '.$record->ends_at->format('M j') : null,
                    ])->filter()->join(' · ') ?: 'None')
                    ->size('sm'),
                TextColumn::make('orders_count')
                    ->label('Used')
                    ->sortable(),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (PromoCode $record) => $record->orders_count === 0),
            ])
            ->emptyStateHeading('No promo codes yet');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePromoCodes::route('/'),
        ];
    }
}
