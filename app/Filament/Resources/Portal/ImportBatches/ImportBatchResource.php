<?php

namespace App\Filament\Resources\Portal\ImportBatches;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Period;
use App\Portal\Import\Importer;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ImportBatchResource extends Resource
{
    use PortalAdminOnly;

    protected static ?string $model = ImportBatch::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Data imports';

    protected static ?string $modelLabel = 'data import';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        $consumption = fn ($get) => $get('type') === 'consumption';
        $members = fn ($get) => $get('type') === 'members';

        return $schema->columns(2)->components([
            Section::make('1. Client and data type')->columns(2)->columnSpanFull()->schema([
                Select::make('client_id')->label('Client company')->relationship('client', 'name')->required()->live()
                    ->afterStateUpdated(fn ($set) => $set('period_id', null)),
                Select::make('type')->label('Data type')->options(ImportBatch::TYPES)->required()->live(),
            ]),
            Section::make('2. Insurance policy and reporting dates')->columns(2)->columnSpanFull()->visible($consumption)
                ->description('These dates describe the consumption data itself. They are not the policy expiry date.')
                ->schema([
                    Select::make('period_id')->label('Insurance policy')
                        ->options(fn ($get) => $get('client_id') ? Period::query()->where('client_id', $get('client_id'))->orderByDesc('starts_on')->get()
                            ->mapWithKeys(fn ($p) => [$p->id => $p->name.($p->policy_number ? ' · '.$p->policy_number : '').($p->starts_on ? ' ('.$p->starts_on->format('d M Y').' – '.$p->ends_on?->format('d M Y').')' : '')]) : [])
                        ->required($consumption)->live()
                        ->afterStateUpdated(function ($state, $set, $get) {
                            $p = $state ? Period::query()->find($state) : null;
                            if ($p && ! $get('reporting_start')) {
                                $set('reporting_start', $p->starts_on?->toDateString());
                            }
                        })
                        ->helperText('Create the policy first under Client portal → Insurance policies.'),
                    Select::make('import_mode')->label('Upload type')->options(ImportBatch::MODES)->default('incremental')->required($consumption),
                    DatePicker::make('reporting_start')->label('Reporting period start')->required($consumption)->native(false)->displayFormat('d M Y'),
                    DatePicker::make('reporting_end')->label('Reporting period end')->required($consumption)->native(false)->displayFormat('d M Y')->afterOrEqual('reporting_start'),
                    DatePicker::make('data_through')->label('Consumption data through (Data Through)')->required($consumption)->native(false)->displayFormat('d M Y')
                        ->maxDate(now(config('portal.timezone'))->toDateString())
                        ->helperText('The last date this file\'s consumption covers, e.g. 15 Dec 2026. Shown to the client as "Consumption data through". Claims dated after it block publication.'),
                ]),
            Section::make('2. Membership date')->columnSpanFull()->visible($members)->schema([
                DatePicker::make('as_of')->label('Members list as of')->required($members)->native(false)->displayFormat('d M Y')
                    ->maxDate(now(config('portal.timezone'))->toDateString())
                    ->helperText('The date the insurer\'s active-members list refers to. Shown to the client as "Members as of".'),
            ]),
            Section::make('3. File')->columns(2)->columnSpanFull()->schema([
                DateTimePicker::make('source_uploaded_at')->label('File received / uploaded at')->default(fn () => now(config('portal.timezone')))
                    ->timezone(config('portal.timezone'))->seconds(false)->required()
                    ->helperText('When the insurer\'s file was received. Defaults to now.'),
                Textarea::make('notes')->label('Internal notes (optional)')->rows(2)->maxLength(2000)
                    ->helperText('Visible to WAFA admins only.'),
                FileUpload::make('stored_path')->label('Workbook')->disk(Importer::DISK)->directory(Importer::DIR)->visibility('private')
                    ->storeFileNamesIn('original_name')->maxSize(40960)->required()->columnSpanFull()
                    ->acceptedFileTypes([
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel', 'text/csv',
                        'text/plain', 'text/tab-separated-values', 'application/octet-stream', 'text/html', 'application/xml', 'text/xml',
                    ])
                    ->helperText('.xlsx, .xls (including tab-separated exports saved as .xls), .csv or .tsv, up to 40 MB. Stored privately, never published. Nothing reaches the client until you approve it.'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            ViewEntry::make('review')->hiddenLabel()->view('filament.portal.import-review'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')->label('#')->sortable(),
            TextColumn::make('client.name')->label('Client'),
            TextColumn::make('type')->formatStateUsing(fn ($state) => ImportBatch::TYPES[$state] ?? $state),
            TextColumn::make('period.name')->label('Period')->placeholder('—'),
            TextColumn::make('data_through')->label('Data through / as of')->date('d M Y')
                ->state(fn (ImportBatch $r) => $r->data_through ?? $r->as_of)->placeholder('—'),
            TextColumn::make('import_mode')->label('Upload type')->formatStateUsing(fn ($state, ImportBatch $r) => $r->type === 'consumption' ? ($state === 'replace' ? 'Replacement' : 'Incremental') : '—'),
            TextColumn::make('original_name')->label('File')->limit(30),
            TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                'published' => 'success', 'staged' => 'warning', 'failed' => 'danger', default => 'gray',
            })->formatStateUsing(fn ($state) => ImportBatch::STATUSES[$state] ?? $state),
            TextColumn::make('stats.rows_valid')->label('Valid rows')->numeric(),
            TextColumn::make('published_at')->label('Published')->dateTime('d M Y H:i', config('portal.timezone'))->placeholder('—'),
            TextColumn::make('created_at')->label('Uploaded')->since(),
        ])->filters([
            SelectFilter::make('client_id')->label('Client')->relationship('client', 'name'),
            SelectFilter::make('status')->options(ImportBatch::STATUSES),
        ])->defaultSort('id', 'desc')->recordActions([ViewAction::make()]);
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListImportBatches::route('/'),
            'create' => Pages\CreateImportBatch::route('/create'),
            'view' => Pages\ViewImportBatch::route('/{record}'),
        ];
    }
}
