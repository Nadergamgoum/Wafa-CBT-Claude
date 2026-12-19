<?php

namespace App\Filament\Resources\Portal\Periods;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\Period;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class PeriodResource extends Resource
{
    use PortalAdminOnly;

    protected static ?string $model = Period::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Policy periods';

    protected static ?string $modelLabel = 'policy period';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('client_id')->label('Client')->relationship('client', 'name')->required()->native(false),
            TextInput::make('name')->required()->maxLength(120)->placeholder('Policy year 2026'),
            TextInput::make('policy_number')->maxLength(60),
            DatePicker::make('starts_on')->required(),
            DatePicker::make('ends_on')->required()->afterOrEqual('starts_on'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('client.name')->label('Client'),
            TextColumn::make('name')->searchable(),
            TextColumn::make('policy_number'),
            TextColumn::make('starts_on')->date(),
            TextColumn::make('ends_on')->date(),
        ])->filters([SelectFilter::make('client_id')->label('Client')->relationship('client', 'name')])
            ->defaultSort('starts_on', 'desc')->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPeriods::route('/'),
            'create' => Pages\CreatePeriod::route('/create'),
            'edit' => Pages\EditPeriod::route('/{record}/edit'),
        ];
    }
}
