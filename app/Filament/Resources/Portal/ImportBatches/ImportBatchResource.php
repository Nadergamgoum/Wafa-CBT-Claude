<?php

namespace App\Filament\Resources\Portal\ImportBatches;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Period;
use App\Portal\Import\Importer;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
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
        return $schema->columns(2)->components([
            Select::make('client_id')->label('Client')->relationship('client', 'name')->required()->live()
                ->afterStateUpdated(fn ($set) => $set('period_id', null)),
            Select::make('type')->label('Data type')->options(ImportBatch::TYPES)->required()->live(),
            Select::make('period_id')->label('Policy / reporting period')
                ->options(fn ($get) => $get('client_id') ? Period::query()->where('client_id', $get('client_id'))->orderByDesc('starts_on')->pluck('name', 'id') : [])
                ->required(fn ($get) => $get('type') === 'consumption'),
            FileUpload::make('stored_path')->label('Workbook')->disk(Importer::DISK)->directory(Importer::DIR)->visibility('private')
                ->storeFileNamesIn('original_name')->maxSize(40960)->required()->columnSpanFull()
                ->acceptedFileTypes([
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel', 'text/csv',
                    'text/plain', 'text/tab-separated-values', 'application/octet-stream', 'text/html', 'application/xml', 'text/xml',
                ])
                ->helperText('.xlsx, .xls (including tab-separated exports saved as .xls), .csv or .tsv — up to 40 MB. The file is stored privately and never published. Columns are detected from the header row; you can correct the mapping before approving.'),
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
            TextColumn::make('original_name')->label('File')->limit(40),
            TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                'published' => 'success', 'staged' => 'warning', 'failed' => 'danger', default => 'gray',
            })->formatStateUsing(fn ($state) => ImportBatch::STATUSES[$state] ?? $state),
            TextColumn::make('stats.rows_valid')->label('Valid rows')->numeric(),
            TextColumn::make('created_at')->since(),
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
