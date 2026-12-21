<?php

namespace App\Filament\Resources\Portal\SupportTickets\Pages;

use App\Filament\Resources\Portal\SupportTickets\SupportTicketResource;
use App\Portal\Features;
use Filament\Resources\Pages\ListRecords;

class ListSupportTickets extends ListRecords
{
    protected static string $resource = SupportTicketResource::class;

    public function getSubheading(): ?string
    {
        return 'Support tickets opened by client users. '.(Features::on('support')
            ? 'Support Center Tickets is ON: clients can open tickets.'
            : 'Support Center Tickets is OFF (Feature switches): clients see a preview only and cannot open tickets.');
    }
}
