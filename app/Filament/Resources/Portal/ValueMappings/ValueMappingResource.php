<?php

namespace App\Filament\Resources\Portal\ValueMappings;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\AuditLog;
use App\Models\Portal\ValueMapping;
use App\Portal\Catalog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Admin-approved mapping of raw source values (plan, region / branch reference, medical service) to the client's
 * canonical catalog. Raw values are kept; amounts never change. A value is applied only once it is Approved.
 */
class ValueMappingResource extends Resource
{
    use PortalAdminOnly;

    protected static ?string $model = ValueMapping::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Value mappings';

    protected static ?string $modelLabel = 'value mapping';

    protected static ?int $navigationSort = 6;

    public static function canCreate(): bool
    {
        return false; // values are recorded from the data (Sync), never typed in
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    /** @return array<string, string> */
    public static function canonicalOptions(ValueMapping $m): array
    {
        $c = Catalog::for($m->client_id);
        $list = match ($m->kind) {
            'plan' => array_column($c->plans(), 'label', 'code'),
            'region' => array_combine($c->regions(), $c->regions()) ?: [],
            default => array_combine($c->serviceGroups(), $c->serviceGroups()) ?: [],
        };

        return $list;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('client.name')->label('Client'),
            TextColumn::make('kind')->formatStateUsing(fn ($state) => Catalog::KINDS[$state] ?? $state)->badge()->color('gray'),
            TextColumn::make('source_value')->label('Value in the files')->searchable()->wrap(),
            TextColumn::make('claim_lines')->label('Claim lines')->numeric()->sortable(),
            TextColumn::make('members')->label('Members')->numeric()->sortable(),
            TextColumn::make('suggested')->label('Rule suggestion')->placeholder('—'),
            TextColumn::make('canonical')->label('Mapped to')->placeholder('— unmapped —')->weight('bold'),
            TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => ValueMapping::STATUSES[$state] ?? $state)
                ->color(fn ($state) => match ($state) {
                    'approved' => 'success', 'review' => 'warning', default => 'gray'
                }),
            TextColumn::make('origin')->color('gray'),
            TextColumn::make('notes')->color('gray')->limit(50)->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            SelectFilter::make('client_id')->label('Client')->relationship('client', 'name'),
            SelectFilter::make('kind')->options(Catalog::KINDS),
            SelectFilter::make('status')->options(ValueMapping::STATUSES),
        ])->defaultSort(fn ($q) => $q->orderBy('kind')->orderByRaw("CASE status WHEN 'review' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")->orderByDesc('claim_lines')->orderByDesc('members'))
            ->recordActions([
                Action::make('decide')->label('Review')->icon('heroicon-o-pencil-square')
                    ->fillForm(fn (ValueMapping $r) => ['canonical' => $r->canonical ?? $r->suggested, 'status' => $r->status === 'review' ? 'approved' : $r->status, 'notes' => $r->notes])
                    ->schema(fn (ValueMapping $r) => [
                        Select::make('status')->options(ValueMapping::STATUSES)->required()->native(false)->live(),
                        Select::make('canonical')->label('Canonical value')->options(self::canonicalOptions($r))->native(false)
                            ->required(fn ($get) => $get('status') === 'approved')
                            ->helperText($r->kind === 'plan' ? 'A plus-tier is never the same plan as its base tier (A+ ≠ A, B+ ≠ B).' : 'Only map when the value unambiguously means this canonical value.'),
                        Textarea::make('notes')->rows(2)->maxLength(500),
                    ])
                    ->modalDescription(fn (ValueMapping $r) => 'Raw value: “'.$r->source_value.'” · '.number_format($r->claim_lines).' claim line(s), '.number_format($r->members).' member(s). Amounts never change; derived fields are rebuilt.')
                    ->action(function (ValueMapping $r, array $data) {
                        $approved = $data['status'] === 'approved';
                        $r->update(['status' => $data['status'], 'canonical' => $approved ? $data['canonical'] : null, 'origin' => 'admin',
                            'approved_by' => $approved ? auth()->id() : null, 'approved_at' => $approved ? now() : null, 'notes' => $data['notes'] ?? null]);
                        AuditLog::record('mapping.decided', $r->client_id, ['mapping' => $r->id, 'kind' => $r->kind, 'status' => $r->status, 'canonical' => $r->canonical, 'admin' => auth()->id()]);
                        Catalog::refresh($r->client_id, 'mapping decided', auth()->id());
                        Notification::make()->success()->title('Saved — derived plan / region fields rebuilt')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListValueMappings::route('/')];
    }
}
