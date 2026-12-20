<?php

namespace App\Filament\Resources\Portal\ServiceRequests\Pages;

use App\Filament\Resources\Portal\ServiceRequests\ServiceRequestResource;
use App\Models\Portal\ServiceRequest;
use App\Models\User;
use App\Portal\Requests\Documents;
use App\Portal\Requests\RequestService;
use App\Portal\Requests\RequestTypes;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ViewServiceRequest extends ViewRecord
{
    protected static string $resource = ServiceRequestResource::class;

    public function getTitle(): string
    {
        return $this->record->reference.' · '.__('portal.req.types.'.$this->record->type.'.title', [], 'en');
    }

    public function getSubheading(): ?string
    {
        $r = $this->record;

        return $r->client?->name.' · '.(ServiceRequestResource::statusOptions()[$r->status] ?? $r->status).($r->isUrgent() ? ' · URGENT' : '');
    }

    protected function uploads(string $label = 'Documents'): FileUpload
    {
        $types = array_keys(config('portal.requests.file_types', []));

        return FileUpload::make('files')->label($label)->multiple()->storeFiles(false)->maxFiles((int) config('portal.requests.max_files', 10))
            ->maxSize((int) config('portal.requests.max_file_mb', 10) * 1024)
            ->helperText('Allowed: '.strtoupper(implode(', ', $types)).' · up to '.config('portal.requests.max_file_mb', 10).' MB each. Files are checked and stored privately.');
    }

    protected function getHeaderActions(): array
    {
        $r = fn (): ServiceRequest => $this->record;
        $open = fn () => ! $r()->isClosed();

        return [
            Action::make('reply')->label('Reply to client')->icon('heroicon-o-chat-bubble-left-right')->visible($open)
                ->modalDescription('The client sees this message (from “WAFA team”). Never include diagnoses or ID numbers unless necessary.')
                ->schema([Textarea::make('body')->label('Message')->required()->rows(5)->maxLength(4000), $this->uploads('Attach documents (visible to the client)')])
                ->action(fn (array $data) => $this->run(fn () => RequestService::reply($r(), auth()->user(), $data['body'], $this->files($data)), 'Reply sent')),
            Action::make('docs')->label('Request documents')->icon('heroicon-o-document-plus')->color('warning')->visible($open)
                ->schema([Textarea::make('what')->label('What the client needs to provide')->required()->rows(3)->maxLength(500)
                    ->helperText('Shown to the client as the next action; status becomes “Additional information required”.')])
                ->action(fn (array $data) => $this->run(fn () => RequestService::requestDocuments($r(), auth()->user(), $data['what']), 'Client asked for documents')),
            Action::make('status')->label('Change status')->icon('heroicon-o-arrow-path-rounded-square')->color('info')->visible($open)
                ->schema(fn () => [
                    Select::make('status')->options(collect(RequestTypes::statuses($r()->type))->reject(fn ($s) => $s === $r()->status || $s === 'info_required')
                        ->mapWithKeys(fn ($s) => [$s => ServiceRequestResource::statusOptions()[$s]])->all())->required()->native(false)->live(),
                    Radio::make('outcome')->options(collect(RequestTypes::outcomes($r()->type))->mapWithKeys(fn ($o) => [$o => __('portal.req.outcome.'.$o, [], 'en')
                        .(RequestTypes::OUTCOMES[$o] ? ' (needs the insurer document attached)' : '')])->all())
                        ->visible(fn ($get) => $get('status') === 'completed')->required(fn ($get) => $get('status') === 'completed'),
                    Textarea::make('reason')->label('Reason shown to the client')->rows(2)->maxLength(1000)
                        ->visible(fn ($get) => in_array($get('status'), ['completed', 'rejected', 'cancelled'], true))->required(fn ($get) => $get('status') === 'rejected'),
                    Textarea::make('message')->label('Message to the client (optional)')->rows(3)->maxLength(4000),
                ])
                ->action(fn (array $data) => $this->run(fn () => RequestService::setStatus($r(), auth()->user(), $data['status'], $data['message'] ?? null, $data['outcome'] ?? null, $data['reason'] ?? null), 'Status updated')),
            ActionGroup::make([
                Action::make('assign')->label('Assign')->icon('heroicon-o-user-circle')
                    ->schema([Select::make('user')->label('Assign to')->options(fn () => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => $r()->assigned_to)->native(false)->placeholder('Unassigned')])
                    ->action(fn (array $data) => $this->run(fn () => RequestService::assign($r(), auth()->user(), $data['user'] ? (int) $data['user'] : null), 'Assignment saved')),
                Action::make('assignMe')->label('Assign to me')->icon('heroicon-o-hand-raised')->visible(fn () => $r()->assigned_to !== auth()->id())
                    ->action(fn () => $this->run(fn () => RequestService::assign($r(), auth()->user(), auth()->id()), 'Assigned to you')),
                Action::make('note')->label('Internal note')->icon('heroicon-o-lock-closed')
                    ->modalDescription('Internal notes and their files are never shown to the client.')
                    ->schema([Textarea::make('body')->label('Note')->required()->rows(4)->maxLength(4000), $this->uploads('Internal files')])
                    ->action(fn (array $data) => $this->run(fn () => RequestService::reply($r(), auth()->user(), $data['body'], $this->files($data), true), 'Note saved')),
                Action::make('response')->label('Upload response document')->icon('heroicon-o-arrow-up-tray')
                    ->schema([$this->uploads()->required(), TextInput::make('label')->label('Document label')->maxLength(120)->placeholder('e.g. Insurer response'),
                        Radio::make('visibility')->options(['client' => 'Share with the client', 'internal' => 'Internal only (e.g. insurer correspondence)'])->default('client')->required(),
                        Textarea::make('message')->label('Message to the client (optional)')->rows(2)->maxLength(4000)->visible(fn ($get) => $get('visibility') === 'client')])
                    ->action(fn (array $data) => $this->run(fn () => RequestService::uploadResponse($r(), auth()->user(), array_column($this->files($data), 0), $data['label'] ?? null,
                        $data['visibility'] === 'internal', $data['message'] ?? null), 'Document uploaded')),
                Action::make('bundle')->label('Download all files (ZIP)')->icon('heroicon-o-archive-box-arrow-down')
                    ->visible(fn () => $r()->files()->where('status', 'active')->exists())
                    ->action(fn () => Documents::bundle($r())),
            ])->label('More')->icon('heroicon-o-ellipsis-vertical')->button()->color('gray'),
        ];
    }

    /** @return array<int, array{0:UploadedFile, 1:?string}> */
    protected function files(array $data): array
    {
        return array_map(fn ($f) => [$f, $data['label'] ?? null], array_values(array_filter((array) ($data['files'] ?? []))));
    }

    protected function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->success()->title($ok)->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->persistent()->send();
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title(__($e->getMessage(), [], 'en'))->persistent()->send();
        }
        $this->record->refresh();
    }

    /** Single file download (WAFA staff; audited). */
    public function downloadFile(int $id)
    {
        abort_unless(ServiceRequestResource::canAccess(), 403);
        $f = $this->record->files()->whereKey($id)->first();
        abort_unless($f, 404);

        return Documents::download($f, 'admin:'.auth()->id());
    }
}
