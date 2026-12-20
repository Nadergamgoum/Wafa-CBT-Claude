<?php

namespace App\Filament\Resources\Portal\ServiceRequests;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\ServiceRequest;
use App\Models\User;
use App\Portal\Requests\RequestTypes;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Client service requests (member additions / deletions, urgent requests, death, life and disability claims).
 * Drafts stay private to their author and never appear here. Nothing in this workflow changes membership, coverage
 * or consumption data.
 */
class ServiceRequestResource extends Resource
{
    use PortalAdminOnly;

    protected static ?string $model = ServiceRequest::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Service requests';

    protected static ?string $modelLabel = 'service request';

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes()->where('status', '!=', 'draft');
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $n = ServiceRequest::query()->withoutGlobalScopes()->open()->count();
        } catch (\Throwable) {
            return null;
        }

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        try {
            return ServiceRequest::query()->withoutGlobalScopes()->open()->where('priority', 'urgent')->exists() ? 'danger' : 'info';
        } catch (\Throwable) {
            return 'info';
        }
    }

    public static function typeOptions(): array
    {
        return collect(array_keys(RequestTypes::all()))->mapWithKeys(fn ($t) => [$t => __('portal.req.types.'.$t.'.title', [], 'en')])->all();
    }

    public static function statusOptions(): array
    {
        return collect(RequestTypes::STATUSES)->mapWithKeys(fn ($s) => [$s => __('portal.req.status.'.$s, [], 'en')])->all();
    }

    public static function statusColor(string $s): string
    {
        return match ($s) {
            'submitted' => 'info', 'under_review', 'in_progress', 'sent_to_insurer' => 'primary', 'info_required' => 'warning',
            'completed' => 'success', 'rejected' => 'danger', default => 'gray',
        };
    }

    public static function canCreate(): bool
    {
        return false; // requests are submitted by clients
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false; // full history is kept
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([ViewEntry::make('request')->hiddenLabel()->view('filament.portal.service-request')]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('reference')->searchable()->weight('bold')->copyable(),
            TextColumn::make('client.name')->label('Client')->searchable(),
            TextColumn::make('type')->formatStateUsing(fn ($state, ServiceRequest $r) => __('portal.req.types.'.$state.'.title', [], 'en')
                .($state === 'urgent' ? ' · '.__('portal.req.options.'.($r->data['underlying'] ?? 'other'), [], 'en') : ''))->wrap(),
            TextColumn::make('subject_name')->label('Employee / member')->searchable(['subject_name', 'subject_member_no', 'subject_staff_no'])
                ->description(fn (ServiceRequest $r) => $r->subject_member_no ?: $r->subject_staff_no)->placeholder('—')->wrap(),
            TextColumn::make('priority')->badge()->color(fn ($state) => $state === 'urgent' ? 'danger' : 'gray')
                ->formatStateUsing(fn ($state) => $state === 'urgent' ? 'Urgent' : 'Normal'),
            TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => self::statusOptions()[$state] ?? $state)->color(fn ($state) => self::statusColor($state)),
            TextColumn::make('assignee.name')->label('Assigned to')->placeholder('Unassigned'),
            TextColumn::make('required_by')->label('Required by')->dateTime('d M Y H:i')->placeholder('—')->toggleable(),
            TextColumn::make('submitted_at')->label('Submitted')->dateTime('d M Y H:i')->sortable(),
            TextColumn::make('client_updated_at')->label('Last update')->since()->sortable(),
        ])->filters([
            SelectFilter::make('client_id')->label('Client')->relationship('client', 'name'),
            SelectFilter::make('type')->options(self::typeOptions()),
            SelectFilter::make('status')->options(array_diff_key(self::statusOptions(), ['draft' => 1]))->multiple(),
            SelectFilter::make('priority')->options(['urgent' => 'Urgent', 'normal' => 'Normal']),
            SelectFilter::make('assigned_to')->label('Assigned to')->options(fn () => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')),
            Filter::make('submitted')->schema([DatePicker::make('from')->label('Submitted from'), DatePicker::make('until')->label('Submitted until')])
                ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $v) => $q->whereDate('submitted_at', '>=', $v))
                    ->when($data['until'] ?? null, fn ($q, $v) => $q->whereDate('submitted_at', '<=', $v))),
        ])->defaultSort(fn (Builder $query) => $query->orderByRaw("CASE WHEN priority = 'urgent' AND status NOT IN ('completed','rejected','cancelled') THEN 0 ELSE 1 END")->orderByDesc('client_updated_at'))
            ->recordActions([ViewAction::make()->label('Open')])->recordUrl(fn (ServiceRequest $r) => self::getUrl('view', ['record' => $r]));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListServiceRequests::route('/'),
            'view' => Pages\ViewServiceRequest::route('/{record}'),
        ];
    }
}
