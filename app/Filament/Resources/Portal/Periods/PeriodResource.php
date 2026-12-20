<?php

namespace App\Filament\Resources\Portal\Periods;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\Period;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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

    protected static ?string $navigationLabel = 'Insurance policies';

    protected static ?string $modelLabel = 'insurance policy';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('client_id')->label('Client')->relationship('client', 'name')->required()->native(false),
            TextInput::make('name')->label('Policy name')->required()->maxLength(120)->placeholder('Medical policy 2026'),
            TextInput::make('policy_number')->maxLength(60),
            DatePicker::make('starts_on')->label('Policy start (inception)')->required()
                ->disabled(fn (?Period $record) => $record?->hasData())
                ->helperText(fn (?Period $record) => $record?->hasData() ? 'Locked: data exists for this policy, so its insurance months cannot change. A renewal is a new policy.' : 'Insurance months run from this day (e.g. 25 Apr → Month 1 = 25 Apr – 24 May).'),
            DatePicker::make('ends_on')->label('Policy end (expiry)')->required()->afterOrEqual('starts_on')
                ->disabled(fn (?Period $record) => $record?->hasData())
                ->helperText('The policy term. Consumption coverage ("Data through") is entered on each data import, not here. Policies of a client may not overlap.'),
            TextInput::make('exception_pool')->label('Exception pool (EGP)')->numeric()->minValue(0)->maxValue(1000000000)
                ->helperText('Contractual pool for company-approved exceptions above the annual individual limits. Reporting only: separate from Offline, nothing is attributed automatically.'),
            Textarea::make('exception_pool_notes')->label('Exception pool notes')->rows(2)->maxLength(1000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('client.name')->label('Client'),
            TextColumn::make('name')->searchable(),
            TextColumn::make('policy_number'),
            TextColumn::make('starts_on')->label('Policy start')->date('d M Y'),
            TextColumn::make('ends_on')->label('Policy expiry')->date('d M Y'),
        ])->filters([SelectFilter::make('client_id')->label('Client')->relationship('client', 'name')])
            ->defaultSort('starts_on', 'desc')->recordActions([
                Action::make('months')->label('Months & workbook')->icon('heroicon-o-calendar')->color('primary')
                    ->url(fn (Period $r) => self::getUrl('months', ['record' => $r])),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPeriods::route('/'),
            'create' => Pages\CreatePeriod::route('/create'),
            'edit' => Pages\EditPeriod::route('/{record}/edit'),
            'months' => Pages\PolicyMonths::route('/{record}/months'),
        ];
    }
}
