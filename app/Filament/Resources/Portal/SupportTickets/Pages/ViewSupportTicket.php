<?php

namespace App\Filament\Resources\Portal\SupportTickets\Pages;

use App\Filament\Resources\Portal\SupportTickets\SupportTicketResource;
use App\Models\Portal\SupportTicket;
use App\Models\User;
use App\Portal\Support\SupportDesk;
use App\Portal\Support\SupportService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ViewSupportTicket extends ViewRecord
{
    protected static string $resource = SupportTicketResource::class;

    public function getTitle(): string
    {
        return $this->record->reference.' · '.$this->record->subject;
    }

    public function getSubheading(): ?string
    {
        $t = $this->record;

        return $t->client?->name.' · '.SupportDesk::categoryLabel($t->category, 'en').' · '.ucfirst($t->priority).' · '.SupportDesk::statusLabel($t->status, 'en');
    }

    protected function uploads(string $label): FileUpload
    {
        $types = array_keys(config('portal.requests.file_types', []));

        return FileUpload::make('files')->label($label)->multiple()->storeFiles(false)->maxFiles((int) config('portal.requests.max_files', 10))
            ->maxSize((int) config('portal.requests.max_file_mb', 10) * 1024)
            ->helperText('Allowed: '.strtoupper(implode(', ', $types)).' · up to '.config('portal.requests.max_file_mb', 10).' MB each. Files are checked and stored privately.');
    }

    protected function getHeaderActions(): array
    {
        $t = fn (): SupportTicket => $this->record;
        $open = fn () => ! $t()->isClosed();

        return [
            Action::make('reply')->label('Reply to client')->icon('heroicon-o-chat-bubble-left-right')->visible($open)
                ->schema([Textarea::make('body')->label('Message')->required()->rows(5)->maxLength(4000), $this->uploads('Attach documents (visible to the client)')])
                ->action(fn (array $data) => $this->run(fn () => SupportService::respond($t(), auth()->user(), $data['body'], false, $this->files($data)), 'Reply sent')),
            Action::make('info')->label('Request information')->icon('heroicon-o-question-mark-circle')->color('warning')->visible($open)
                ->schema([Textarea::make('body')->label('What the client needs to provide')->required()->rows(3)->maxLength(2000)])
                ->action(fn (array $data) => $this->run(fn () => SupportService::requestInfo($t(), auth()->user(), $data['body']), 'Client asked for information')),
            Action::make('status')->label('Change status')->icon('heroicon-o-arrow-path-rounded-square')->color('info')->visible($open)
                ->schema(fn () => [Select::make('status')->options(array_diff_key(SupportTicketResource::statusOptions(), [$t()->status => 1]))->required()->native(false)])
                ->action(fn (array $data) => $this->run(fn () => SupportService::setStatus($t(), auth()->user(), $data['status']), 'Status updated')),
            Action::make('reopen')->label('Reopen')->icon('heroicon-o-arrow-uturn-left')->color('gray')->visible(fn () => $t()->isClosed())->requiresConfirmation()
                ->action(fn () => $this->run(fn () => SupportService::reopen($t(), auth()->user()), 'Ticket reopened')),
            ActionGroup::make([
                Action::make('assign')->label('Assign')->icon('heroicon-o-user-circle')
                    ->schema([Select::make('user')->label('Assign to')->options(fn () => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => $t()->assigned_to)->native(false)->placeholder('Unassigned')])
                    ->action(fn (array $data) => $this->run(fn () => SupportService::assign($t(), auth()->user(), $data['user'] ? (int) $data['user'] : null), 'Assignment saved')),
                Action::make('assignMe')->label('Assign to me')->icon('heroicon-o-hand-raised')->visible(fn () => $t()->assigned_to !== auth()->id())
                    ->action(fn () => $this->run(fn () => SupportService::assign($t(), auth()->user(), auth()->id()), 'Assigned to you')),
                Action::make('note')->label('Internal note')->icon('heroicon-o-lock-closed')
                    ->modalDescription('Internal notes and their files are never shown to the client.')
                    ->schema([Textarea::make('body')->label('Note')->required()->rows(4)->maxLength(4000), $this->uploads('Internal files')])
                    ->action(fn (array $data) => $this->run(fn () => SupportService::respond($t(), auth()->user(), $data['body'], true, $this->files($data)), 'Note saved')),
                Action::make('close')->label('Close ticket')->icon('heroicon-o-check-circle')->color('success')->visible($open)->requiresConfirmation()
                    ->action(fn () => $this->run(fn () => SupportService::close($t(), auth()->user()), 'Ticket closed')),
            ])->label('More')->icon('heroicon-o-ellipsis-vertical')->button()->color('gray'),
        ];
    }

    protected function files(array $data): array
    {
        return array_values(array_filter((array) ($data['files'] ?? [])));
    }

    protected function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->success()->title($ok)->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->persistent()->send();
        } catch (RuntimeException|HttpException $e) {
            Notification::make()->danger()->title($e->getMessage() ?: 'Not possible')->persistent()->send();
        }
        $this->record->refresh();
    }

    /** Single attachment download (WAFA staff; audited). */
    public function downloadFile(int $id)
    {
        abort_unless(SupportTicketResource::canAccess(), 403);
        $f = $this->record->files()->withoutGlobalScopes()->whereKey($id)->first();
        abort_unless($f, 404);

        return SupportService::download($f, 'admin:'.auth()->id());
    }
}
