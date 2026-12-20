<?php

namespace App\Filament\Resources\Portal\OfflineAdjustments;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\Claim;
use App\Models\Portal\OfflineAdjustment;
use App\Models\Portal\Period;
use App\Portal\Catalog;
use App\Portal\Offline\OfflineAdjustments;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Offline Adjustment Builder (admin only): select a client, policy and insurance months, eligible criteria and target
 * service groups, a fixed total or a percentage; preview who qualifies and the allocation; approve; publish; replace,
 * withdraw or reverse. Without a registered calculation rule a request stays "Draft — awaiting calculation-rule
 * configuration". Months published from a prepared workbook (already including Offline) are refused.
 */
class OfflineAdjustmentResource extends Resource
{
    use PortalAdminOnly;

    protected static ?string $model = OfflineAdjustment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-vertical';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Offline adjustments';

    protected static ?string $modelLabel = 'offline adjustment';

    protected static ?int $navigationSort = 5;

    protected static function distinct(?int $periodId, string $col): array
    {
        return $periodId ? Claim::query()->where('period_id', $periodId)->published()->where('is_estimate', false)->whereNotNull($col)->where($col, '!=', '')
            ->distinct()->orderBy($col)->limit(300)->pluck($col, $col)->all() : [];
    }

    public static function form(Schema $schema): Schema
    {
        $strategies = OfflineAdjustments::strategies();
        $criteria = [];
        foreach (['class' => 'Class', 'plan' => 'Plan', 'relation' => 'Relation', 'member_status' => 'Member status (incl. inactive / deleted)',
            'medical_category' => 'Medical category', 'sub_category' => 'Sub-category', 'coverage' => 'Coverage / benefit', 'provider' => 'Provider'] as $key => $label) {
            $criteria[] = Select::make("criteria.$key")->label($label)->multiple()->searchable()
                ->options(fn ($get) => self::distinct((int) $get('period_id'), OfflineAdjustment::CRITERIA[$key]))
                ->placeholder('All');
        }

        return $schema->columns(2)->components([
            Callout::make($strategies ? 'Approved calculation rule(s) available' : 'Draft — awaiting calculation-rule configuration')
                ->status($strategies ? 'info' : 'warning')->columnSpanFull()
                ->description($strategies
                    ? 'Choose the approved rule below. Estimates are calculated at member + sub-category level, approved, then published as separate estimate lines (actual amounts are never changed).'
                    : 'No Offline-consumption distribution methodology has been approved yet. You can record and preview requests now; they cannot be calculated or published, and nothing reaches the client until a rule is approved and configured.'),
            Section::make('1. Scope')->columns(2)->columnSpanFull()->schema([
                Select::make('period_id')->label('Client · insurance policy')->required()->live()->native(false)
                    ->options(fn () => Period::query()->with('client')->orderByDesc('starts_on')->get()->mapWithKeys(fn ($p) => [$p->id => $p->client?->name.' — '.$p->label()])->all())
                    ->afterStateUpdated(fn ($set) => $set('months', [])),
                TextInput::make('name')->label('Request name')->required()->maxLength(120)->placeholder('e.g. Month 3 in-patient late claims'),
                CheckboxList::make('months')->label('Insurance month(s)')->required()->columns(3)->columnSpanFull()->bulkToggleable()
                    ->options(fn ($get) => collect(Period::query()->find($get('period_id'))?->months() ?? [])->filter(fn ($m) => $m['start'] <= now(config('portal.timezone'))->toDateString())
                        ->mapWithKeys(fn ($m) => [$m['index'] => 'Month '.$m['index'].' · '.Carbon::parse($m['start'])->format('d M').' – '.Carbon::parse($m['end'])->format('d M Y')])->all()),
            ]),
            Section::make('2. Filters (affected records)')->columns(2)->columnSpanFull()->description('Leave a filter empty to include all values. Inactive / deleted members are included unless excluded here.')->schema($criteria),
            Section::make('2b. Target services & replacement')->columns(2)->columnSpanFull()
                ->description('V4 rule: only lines whose medical service is mapped (Portal → Value mappings) to a selected group are eligible, of members out of service by a verified Deletion Date. Ambiguous services stay unmapped until approved.')
                ->schema([
                    CheckboxList::make('criteria.service_groups')->label('Target service groups')->columns(2)
                        ->options(function ($get) {
                            $p = Period::query()->find($get('period_id'));

                            return $p ? collect(Catalog::for($p->client_id)->serviceGroups())->mapWithKeys(fn ($g) => [$g => $g])->all() : [];
                        })
                        ->helperText('Configured in the client catalog. Changing them affects future adjustments only.'),
                    Select::make('criteria.replaces')->label('Replaces published adjustment')->native(false)->placeholder('None')
                        ->options(fn ($get, $record) => OfflineAdjustment::query()->where('period_id', $get('period_id'))->where('status', 'published')
                            ->when($record, fn ($q) => $q->whereKeyNot($record->id))->get()->mapWithKeys(fn ($a) => [$a->id => '#'.$a->id.' '.$a->name])->all())
                        ->helperText('On publication the selected adjustment is withdrawn from the portal in the same step (nothing is added twice).'),
                ]),
            Section::make('3. Adjustment')->columns(2)->columnSpanFull()->schema([
                Radio::make('method')->label('Method')->options(OfflineAdjustment::METHODS)->required()->default('percentage')->live(),
                TextInput::make('value')->label(fn ($get) => $get('method') === 'fixed' ? 'Total amount (EGP)' : 'Percentage of the actual consumption of the selected months (%)')
                    ->numeric()->required()->minValue(0.0001)->maxValue(fn ($get) => $get('method') === 'fixed' ? 100000000 : 1000),
                Select::make('strategy')->label('Approved calculation rule')->options(collect($strategies)->mapWithKeys(fn ($c, $k) => [$k => app($c)->label()])->all())
                    ->placeholder($strategies ? 'Select' : 'None approved yet')->disabled(! $strategies)->native(false)
                    ->helperText('How the amount is distributed over members and sub-categories. Only rules approved by WAFA management can be configured.'),
                Textarea::make('notes')->label('Internal notes')->rows(2)->maxLength(2000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([ViewEntry::make('review')->hiddenLabel()->view('filament.portal.offline-review')]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')->label('#')->sortable(),
            TextColumn::make('client.name')->label('Client'),
            TextColumn::make('period.name')->label('Policy'),
            TextColumn::make('name')->searchable()->limit(40),
            TextColumn::make('months')->state(fn (OfflineAdjustment $r) => 'M'.implode(', M', $r->monthList())),
            TextColumn::make('method')->formatStateUsing(fn ($state, OfflineAdjustment $r) => $state === 'fixed' ? 'EGP '.number_format((float) $r->value, 2) : rtrim(rtrim(number_format((float) $r->value, 4), '0'), '.').' %'),
            TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => OfflineAdjustment::STATUSES[$state] ?? $state)
                ->color(fn ($state) => match ($state) {
                    'published' => 'success', 'approved', 'calculated' => 'info', 'awaiting_rule', 'draft' => 'warning', default => 'gray'
                }),
            TextColumn::make('preview.intended_impact')->label('Intended impact')->numeric(2)->placeholder('—'),
            TextColumn::make('updated_at')->since(),
        ])->filters([
            SelectFilter::make('client_id')->label('Client')->relationship('client', 'name'),
            SelectFilter::make('status')->options(OfflineAdjustment::STATUSES),
        ])->defaultSort('id', 'desc')->recordActions([ViewAction::make()]);
    }

    public static function canEdit($record): bool
    {
        return $record->editable() && $record->status !== 'approved';
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOfflineAdjustments::route('/'),
            'create' => Pages\CreateOfflineAdjustment::route('/create'),
            'view' => Pages\ViewOfflineAdjustment::route('/{record}'),
            'edit' => Pages\EditOfflineAdjustment::route('/{record}/edit'),
        ];
    }
}
