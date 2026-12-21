<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Portal\ClientUser;
use App\Models\Portal\SupportFile;
use App\Models\Portal\SupportTicket;
use App\Portal\Features;
use App\Portal\Support\SupportDesk;
use App\Portal\Support\SupportService;
use Illuminate\Http\Request;

/**
 * V5.2: client side of the Support Center. The landing page is always reachable (a preview while WAFA has not switched
 * Support Center Tickets on); every other route is behind the portal.feature:support middleware AND re-checked in
 * SupportService. Lookups are scoped to the signed-in user's client and to the tickets the user may see.
 */
class SupportController extends Controller
{
    protected function user(Request $request): ClientUser
    {
        $user = $request->user('client');
        abort_unless($user->may('support'), 403);

        return $user;
    }

    protected function find(ClientUser $user, string $reference): SupportTicket
    {
        abort_unless(preg_match('/^ST-\d{4}-\d{5,6}$/', $reference), 404);

        return SupportTicket::query()->visibleTo($user)->where('reference', $reference)->firstOrFail();
    }

    public function index(Request $request)
    {
        $user = $this->user($request);
        $live = Features::on('support');
        $recent = $live ? SupportTicket::query()->visibleTo($user)->orderByDesc('client_updated_at')->orderByDesc('id')->limit(5)->get() : collect();

        return view('portal.support.index', ['user' => $user, 'client' => $user->client, 'live' => $live, 'recent' => $recent,
            'categories' => SupportDesk::categories(true)]);
    }

    public function mine(Request $request)
    {
        $user = $this->user($request);
        $status = (string) $request->query('status', 'open');
        $q = SupportTicket::query()->visibleTo($user);
        $closed = array_keys(array_filter(SupportDesk::statuses(), fn ($s) => $s['closed']));
        $status === 'closed' ? $q->whereIn('status', $closed) : ($status === 'all' ? null : $q->whereNotIn('status', $closed));

        return view('portal.support.mine', ['user' => $user, 'client' => $user->client, 'status' => $status,
            'tickets' => $q->orderByDesc('client_updated_at')->orderByDesc('id')->paginate(15)->withQueryString()]);
    }

    public function create(Request $request)
    {
        $user = $this->user($request);

        return view('portal.support.create', ['user' => $user, 'client' => $user->client, 'categories' => SupportDesk::categories(true),
            'priority' => SupportDesk::clientPriority()]);
    }

    public function store(Request $request)
    {
        $user = $this->user($request);
        $ticket = SupportService::open($user, $request->only(['category', 'priority', 'subject', 'description']), array_values((array) $request->file('files', [])));

        return redirect()->route('client.support.show', $ticket->reference)->with('portal_status', __('portal.support.opened', ['reference' => $ticket->reference]));
    }

    public function show(Request $request, string $reference)
    {
        $user = $this->user($request);
        $ticket = $this->find($user, $reference);
        $events = $ticket->events()->where('visibility', 'client')->with(['files' => fn ($q) => $q->where('visibility', 'client')])->get();

        return view('portal.support.show', ['user' => $user, 'client' => $user->client, 'ticket' => $ticket, 'events' => $events]);
    }

    public function reply(Request $request, string $reference)
    {
        $user = $this->user($request);
        $ticket = $this->find($user, $reference);
        SupportService::reply($user, $ticket, (string) $request->input('body', ''), array_values((array) $request->file('files', [])));

        return redirect()->route('client.support.show', $ticket->reference)->with('portal_status', __('portal.support.sent'));
    }

    public function file(Request $request, string $reference, int $file)
    {
        $user = $this->user($request);
        $ticket = $this->find($user, $reference);
        $f = SupportFile::query()->where('ticket_id', $ticket->id)->where('visibility', 'client')->findOrFail($file);

        return SupportService::download($f, 'client:'.$user->id);
    }
}
