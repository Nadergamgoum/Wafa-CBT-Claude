<?php

namespace App\Filament\Resources\Portal\Policies;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\Policy;
use App\Portal\Features;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * V5.2: client-visible Policies & Benefits content managed by WAFA (medical and life policies per client, benefits by
 * plan, versioned documents). Nothing reaches a client until the policy is published, the section is ticked as
 * visible, the benefit/document is published, AND Client Policy & Benefits Content is switched on (Feature switches).
 */
class PolicyResource extends Resource
{
    use PortalAdminOnly;

    protected static ?string $model = Policy::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Policies & benefits';

    protected static ?string $modelLabel = 'policy content';

    protected static ?string $pluralModelLabel = 'policies & benefits';

    protected static ?int $navigationSort = 5;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Policy')->columns(2)->columnSpanFull()->schema([
                Select::make('client_id')->label('Client')->relationship('client', 'name')->required()->native(false)->disabledOn('edit'),
                Select::make('kind')->options(Policy::KINDS)->required()->native(false),
                TextInput::make('name_en')->label('Name (English)')->required()->maxLength(160),
                TextInput::make('name_ar')->label('Name (Arabic)')->maxLength(160)->extraInputAttributes(['dir' => 'rtl']),
                TextInput::make('insurer')->label('Insurer')->maxLength(160),
                TextInput::make('insurer_contact')->label('Insurer contact (client-visible)')->maxLength(255),
                TextInput::make('policy_number')->maxLength(80),
                TextInput::make('sort')->numeric()->default(0)->minValue(0)->maxValue(999),
                DatePicker::make('effective_from')->label('Effective from'),
                DatePicker::make('effective_to')->label('Effective to')->afterOrEqual('effective_from'),
            ]),
            Section::make('Descriptions')->columns(2)->columnSpanFull()->schema([
                Textarea::make('overview_en')->label('Overview (English)')->rows(4)->maxLength(5000),
                Textarea::make('overview_ar')->label('Overview (Arabic)')->rows(4)->maxLength(5000)->extraInputAttributes(['dir' => 'rtl']),
                Textarea::make('coverage_en')->label('Coverage information / covered risks (English)')->rows(4)->maxLength(5000),
                Textarea::make('coverage_ar')->label('Coverage information / covered risks (Arabic)')->rows(4)->maxLength(5000)->extraInputAttributes(['dir' => 'rtl']),
            ]),
            Section::make('Client visibility')->columnSpanFull()
                ->description(fn () => 'Only ticked sections of a published policy are shown, and only while Client Policy & Benefits Content is switched on (currently '
                    .(Features::on('policies') ? 'ON' : 'OFF').'). Enter only confirmed contract information.')
                ->schema([
                    CheckboxList::make('visible_sections')->label('Sections the client may see')->options(Policy::SECTIONS)->columns(3),
                    Toggle::make('is_published')->label('Published to the client'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('client.name')->label('Client'),
            TextColumn::make('kind')->badge()->formatStateUsing(fn ($state) => Policy::KINDS[$state] ?? $state),
            TextColumn::make('name_en')->label('Name')->searchable()->wrap(),
            TextColumn::make('insurer')->placeholder('—'),
            TextColumn::make('effective_from')->label('From')->date('d M Y')->placeholder('—'),
            TextColumn::make('effective_to')->label('To')->date('d M Y')->placeholder('—'),
            IconColumn::make('is_published')->label('Published')->boolean(),
        ])->filters([
            SelectFilter::make('client_id')->label('Client')->relationship('client', 'name'),
            SelectFilter::make('kind')->options(Policy::KINDS),
        ])->defaultSort('sort')->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\BenefitsRelationManager::class, RelationManagers\DocumentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPolicies::route('/'),
            'create' => Pages\CreatePolicy::route('/create'),
            'edit' => Pages\EditPolicy::route('/{record}/edit'),
        ];
    }
}
