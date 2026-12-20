<?php

namespace App\Filament\Resources\Portal\ServiceRequests\Pages;

use App\Filament\Resources\Portal\ServiceRequests\ServiceRequestResource;
use App\Models\Portal\ServiceRequest;
use App\Portal\Requests\RequestTypes;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListServiceRequests extends ListRecords
{
    protected static string $resource = ServiceRequestResource::class;

    public function getSubheading(): ?string
    {
        return 'Requests submitted by client users. Replies and status changes are shown to the client; internal notes, assignments and internal files never are. A request never changes membership, coverage or consumption data by itself.';
    }

    public function getTabs(): array
    {
        $count = fn (callable $f) => $f(ServiceRequest::query()->withoutGlobalScopes()->where('status', '!=', 'draft'))->count();
        $open = fn (Builder $q) => $q->whereNotIn('status', array_merge(RequestTypes::CLOSED, ['draft']));

        return [
            'open' => Tab::make('Open')->badge($count($open))->modifyQueryUsing(fn (Builder $query) => $open($query)),
            'new' => Tab::make('New')->badge($count(fn ($q) => $q->where('status', 'submitted')))->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'submitted')),
            'urgent' => Tab::make('Urgent')->badge($count(fn ($q) => $open($q)->where('priority', 'urgent')))->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $open($query)->where('priority', 'urgent')),
            'awaiting' => Tab::make('Awaiting client documents')->badge($count(fn ($q) => $q->where('status', 'info_required')))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'info_required')),
            'mine' => Tab::make('Assigned to me')->modifyQueryUsing(fn (Builder $query) => $open($query)->where('assigned_to', auth()->id())),
            'completed' => Tab::make('Completed')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'completed')),
            'closed' => Tab::make('Rejected / cancelled')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['rejected', 'cancelled'])),
            'all' => Tab::make('All'),
        ];
    }
}
