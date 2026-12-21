<?php

namespace App\Filament\Resources\Portal\Policies\RelationManagers;

use App\Models\Portal\PolicyBenefit;
use App\Portal\Catalog;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** V5.2: covered services, exclusions and limits by plan. Enter confirmed contract terms only. */
class BenefitsRelationManager extends RelationManager
{
    protected static string $relationship = 'benefits';

    protected static ?string $title = 'Benefits, exclusions & limits by plan';

    public function form(Schema $schema): Schema
    {
        $plans = collect(Catalog::for($this->getOwnerRecord()->client_id)->plans())->mapWithKeys(fn ($p) => [$p['code'] => 'Plan '.$p['code']])->all();

        return $schema->columns(2)->components([
            Select::make('plan')->options($plans)->placeholder('All plans')->native(false),
            Select::make('kind')->options(PolicyBenefit::KINDS)->default('covered')->required()->native(false),
            TextInput::make('title_en')->label('Title (English)')->required()->maxLength(200),
            TextInput::make('title_ar')->label('Title (Arabic)')->maxLength(200)->extraInputAttributes(['dir' => 'rtl']),
            Textarea::make('details_en')->label('Details (English)')->rows(3)->maxLength(3000),
            Textarea::make('details_ar')->label('Details (Arabic)')->rows(3)->maxLength(3000)->extraInputAttributes(['dir' => 'rtl']),
            TextInput::make('limit_amount')->label('Limit amount')->numeric()->minValue(0)->maxValue(1000000000),
            TextInput::make('limit_basis')->label('Limit basis')->maxLength(40)->placeholder('e.g. per year'),
            Toggle::make('is_published')->label('Published to the client'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('title_en')->columns([
            TextColumn::make('plan')->placeholder('All plans')->formatStateUsing(fn ($state) => 'Plan '.$state),
            TextColumn::make('kind')->badge()->formatStateUsing(fn ($state) => PolicyBenefit::KINDS[$state] ?? $state),
            TextColumn::make('title_en')->label('Title')->wrap(),
            TextColumn::make('limit_amount')->label('Limit')->numeric(0)->placeholder('—'),
            IconColumn::make('is_published')->label('Published')->boolean(),
        ])->reorderable('sort')->defaultSort('sort')
            ->headerActions([CreateAction::make()])->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
