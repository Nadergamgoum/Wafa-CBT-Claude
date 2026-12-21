<?php

namespace App\Filament\Resources\Portal\SupportTickets;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\SupportTicket;
use App\Models\User;
use App\Portal\Support\SupportDesk;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * V5.2: Support Center tickets from client users (general support, distinct from insurance service requests).
 * Replies and status changes are shown to the client; internal notes, assignments and internal files never are.
 */
class SupportTicketResource extends Resource
{
    use PortalAdminOnly;

    protected static ?string $model = SupportTicket::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lifebuoy';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Support tickets';

    protected static ?string $modelLabel = 'support ticket';

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes();
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $closed = array_keys(array_filter(SupportDesk::statuses(), fn ($s) => $s['closed']));
            $n = SupportTicket::query()->withoutGlobalScopes()->whereNotIn('status', $closed)->count();
        } catch (\Throwable) {
            return null;
        }

        return $n ? (string) $n : null;
    }

    public static function statusOptions(): array
    {
        return array_map(fn ($s) => $s['en'], SupportDesk::statuses());
    }

    public static function categoryOptions(): array
    {
        return array_map(fn ($c) => $c['en'].($c['active'] ? '' : ' (inactive)'), SupportDesk::categories());
    }

    public static function priorityOptions(): array
    {
        return array_combine(SupportDesk::PRIORITIES, array_map('ucfirst', SupportDesk::PRIORITIES));
    }

    public static function statusColor(string $s): string
    {
        $d = SupportDesk::statuses()[$s] ?? null;

        return match (true) {
            $d === null => 'gray', $s === 'new' => 'info', $d['client_action'] => 'warning', $d['closed'] => 'success', default => 'primary',
        };
    }

    public static function canCreate(): bool
    {
        return false; // tickets are opened by clients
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
        return $schema->columns(1)->components([ViewEntry::make('ticket')->hiddenLabel()->view('filament.portal.support-ticket')]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('reference')->searchable()->weight('bold')->copyable(),
            TextColumn::make('client.name')->label('Client')->searchable(),
            TextColumn::make('subject')->searchable()->wrap()->limit(80),
            TextColumn::make('category')->formatStateUsing(fn ($state) => SupportDesk::categoryLabel($state, 'en')),
            TextColumn::make('priority')->badge()->formatStateUsing(fn ($state) => ucfirst($state))
                ->color(fn ($state) => match ($state) {
                    'urgent' => 'danger', 'high' => 'warning', default => 'gray'
                }),
            TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => SupportDesk::statusLabel($state, 'en'))->color(fn ($state) => self::statusColor($state)),
            TextColumn::make('assignee.name')->label('Assigned to')->placeholder('Unassigned'),
            TextColumn::make('created_at')->label('Opened')->dateTime('d M Y H:i')->sortable(),
            TextColumn::make('client_updated_at')->label('Last update')->since()->sortable(),
        ])->filters([
            SelectFilter::make('client_id')->label('Client')->relationship('client', 'name'),
            SelectFilter::make('category')->options(fn () => self::categoryOptions()),
            SelectFilter::make('priority')->options(fn () => self::priorityOptions()),
            SelectFilter::make('status')->options(fn () => self::statusOptions())->multiple(),
            SelectFilter::make('assigned_to')->label('Assigned to')->options(fn () => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')),
        ])->defaultSort('client_updated_at', 'desc')
            ->recordActions([ViewAction::make()->label('Open')])->recordUrl(fn (SupportTicket $t) => self::getUrl('view', ['record' => $t]));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSupportTickets::route('/'),
            'view' => Pages\ViewSupportTicket::route('/{record}'),
        ];
    }
}
