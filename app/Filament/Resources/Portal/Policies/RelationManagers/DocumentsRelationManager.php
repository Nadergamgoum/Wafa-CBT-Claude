<?php

namespace App\Filament\Resources\Portal\Policies\RelationManagers;

use App\Models\Portal\AuditLog;
use App\Models\Portal\PolicyDocument;
use App\Portal\Requests\Documents;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * V5.2: policy documents with version history. Files are validated and stored privately (never public URLs).
 * Uploading a new version keeps the previous one as history; clients only see the current, published version.
 */
class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Policy documents';

    protected function upload(): FileUpload
    {
        $types = array_keys(config('portal.requests.file_types', []));

        return FileUpload::make('file')->label('File')->required()->storeFiles(false)->maxSize((int) config('portal.requests.max_file_mb', 10) * 1024)
            ->helperText('Allowed: '.strtoupper(implode(', ', $types)).'. Checked and stored privately.');
    }

    protected function store(array $data, ?PolicyDocument $previous = null): void
    {
        $policy = $this->getOwnerRecord();
        $file = $data['file'] ?? null;
        if (! $file instanceof UploadedFile) {
            throw new RuntimeException('No file received');
        }
        DB::transaction(function () use ($policy, $file, $data, $previous) {
            $stored = Documents::storePrivate($file, 'policy-documents', $policy->client_id);
            $doc = PolicyDocument::query()->withoutGlobalScopes()->create($stored + [
                'policy_id' => $policy->id, 'client_id' => $policy->client_id,
                'title_en' => $previous?->title_en ?? trim(strip_tags((string) $data['title_en'])),
                'title_ar' => $previous?->title_ar ?? (trim(strip_tags((string) ($data['title_ar'] ?? ''))) ?: null),
                'version' => $previous ? $previous->version + 1 : 1, 'replaces_id' => $previous?->id, 'is_current' => true,
                'is_published' => (bool) ($data['is_published'] ?? $previous?->is_published ?? false), 'uploaded_by' => auth()->id(),
            ]);
            $previous?->forceFill(['is_current' => false])->save();
            AuditLog::record($previous ? 'policy.document_version' : 'policy.document_added', $policy->client_id,
                ['policy' => $policy->id, 'document' => $doc->id, 'version' => $doc->version, 'admin' => auth()->id()]);
        });
    }

    protected function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->success()->title($ok)->send();
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title(__($e->getMessage(), [], 'en'))->persistent()->send();
        }
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('title_en')
            ->modifyQueryUsing(fn (Builder $query) => $query->withoutGlobalScopes())
            ->columns([
                TextColumn::make('title_en')->label('Title')->wrap()->description(fn (PolicyDocument $d) => $d->original_name),
                TextColumn::make('version')->prefix('v'),
                IconColumn::make('is_current')->label('Current')->boolean(),
                IconColumn::make('is_published')->label('Published')->boolean(),
                TextColumn::make('size')->formatStateUsing(fn ($state, PolicyDocument $d) => $d->sizeLabel()),
                TextColumn::make('created_at')->label('Uploaded')->dateTime('d M Y H:i'),
            ])
            ->filters([TernaryFilter::make('is_current')->label('Current versions')->default(true)])
            ->headerActions([
                Action::make('add')->label('Upload document')->icon('heroicon-o-arrow-up-tray')
                    ->schema([TextInput::make('title_en')->label('Title (English)')->required()->maxLength(200),
                        TextInput::make('title_ar')->label('Title (Arabic)')->maxLength(200)->extraInputAttributes(['dir' => 'rtl']),
                        $this->upload(), Toggle::make('is_published')->label('Published to the client')])
                    ->action(fn (array $data) => $this->run(fn () => $this->store($data), 'Document uploaded')),
            ])
            ->recordActions([
                Action::make('version')->label('New version')->icon('heroicon-o-arrow-path')->visible(fn (PolicyDocument $d) => $d->is_current)
                    ->modalDescription('The current file is kept as history; clients will see the new version.')
                    ->schema([$this->upload()])
                    ->action(fn (PolicyDocument $record, array $data) => $this->run(fn () => $this->store($data, $record), 'New version uploaded')),
                Action::make('publish')->label(fn (PolicyDocument $d) => $d->is_published ? 'Unpublish' : 'Publish')->icon('heroicon-o-eye')
                    ->visible(fn (PolicyDocument $d) => $d->is_current)->requiresConfirmation()
                    ->action(function (PolicyDocument $record) {
                        $record->forceFill(['is_published' => ! $record->is_published])->save();
                        AuditLog::record($record->is_published ? 'policy.document_published' : 'policy.document_unpublished', $record->client_id,
                            ['document' => $record->id, 'admin' => auth()->id()]);
                    }),
                Action::make('download')->label('Download')->icon('heroicon-o-arrow-down-tray')
                    ->action(function (PolicyDocument $record) {
                        AuditLog::record('policy.document_downloaded', $record->client_id, ['document' => $record->id, 'by' => 'admin:'.auth()->id()]);

                        return Documents::streamPrivate($record->path, $record->original_name, $record->mime);
                    }),
            ]);
    }
}
