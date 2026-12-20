<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Portal\ClientUser;
use App\Models\Portal\PortalNotification;
use App\Models\Portal\ServiceRequest;
use App\Portal\Requests\Documents;
use App\Portal\Requests\RequestService;
use App\Portal\Requests\RequestTypes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/**
 * Client side of Service Requests. Every lookup is scoped to the signed-in user's client and to what the user may see
 * (own requests; all submitted requests of the organisation for Client Administrators). Files are only delivered
 * through short-lived signed links that ALSO require the signed-in, authorised user.
 */
class RequestController extends Controller
{
    protected function user(Request $request): ClientUser
    {
        $user = $request->user('client');
        abort_unless($user->may('requests'), 403);

        return $user;
    }

    protected function find(ClientUser $user, string $reference): ServiceRequest
    {
        abort_unless(preg_match('/^SR-\d{4}-\d{5,6}$/', $reference), 404);

        return ServiceRequest::query()->visibleTo($user)->where('reference', $reference)->firstOrFail();
    }

    /** Service hub: request cards, a compact summary and the latest updates. */
    public function hub(Request $request)
    {
        $user = $this->user($request);
        if (! RequestTypes::live()) {
            // V5.1: the cards are shown as "Coming soon"; nothing can be started, saved or sent.
            return view('portal.requests.soon', ['user' => $user, 'client' => $user->client, 'types' => RequestTypes::enabled($user->client)]);
        }

        return view('portal.requests.hub', ['user' => $user, 'client' => $user->client, 'types' => RequestTypes::enabled($user->client),
            'summary' => RequestService::summary($user)]);
    }

    public function index(Request $request)
    {
        $user = $this->user($request);
        $status = (string) $request->query('status', 'open');
        $q = ServiceRequest::query()->visibleTo($user)->with('submitter:id,name');
        match ($status) {
            'awaiting' => $q->where('status', 'info_required'),
            'drafts' => $q->where('status', 'draft'),
            'closed' => $q->whereIn('status', RequestTypes::CLOSED),
            'all' => null,
            default => $q->open(),
        };
        $requests = $q->orderByDesc('client_updated_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('portal.requests.index', ['user' => $user, 'client' => $user->client, 'requests' => $requests,
            'status' => in_array($status, ['open', 'awaiting', 'drafts', 'closed', 'all'], true) ? $status : 'open',
            'types' => RequestTypes::enabled($user->client), 'summary' => RequestService::summary($user)]);
    }

    public function create(Request $request, string $type)
    {
        $user = $this->user($request);
        abort_unless(RequestTypes::exists($type) && in_array($type, RequestTypes::enabled($user->client), true), 404);

        return $this->form($user, $type, null, (array) $request->old('data', []));
    }

    protected function form(ClientUser $user, string $type, ?ServiceRequest $r, array $data)
    {
        $data = $data ?: ($r?->data ?? []);
        if (! $r && $user->client && ($pre = request()->query('member'))) {
            $data['member'] = (string) $pre;
        }

        return view('portal.requests.form', ['user' => $user, 'client' => $user->client, 'type' => $type, 'def' => RequestTypes::get($type),
            'settings' => RequestTypes::settings($user->client, $type), 'request' => $r, 'data' => $data,
            'files' => $r ? $r->files()->where('visibility', 'client')->where('status', 'active')->get() : collect()]);
    }

    public function store(Request $request, string $type)
    {
        $user = $this->user($request);

        return $this->persist($request, $user, $type, null);
    }

    public function update(Request $request, string $reference)
    {
        $user = $this->user($request);
        $r = $this->find($user, $reference);
        abort_unless($r->canClientEdit() && (int) $r->submitted_by === (int) $user->id, 403);

        return $this->persist($request, $user, $r->type, $r);
    }

    protected function persist(Request $request, ClientUser $user, string $type, ?ServiceRequest $r)
    {
        $request->validate(['data' => 'array', 'files' => 'array|max:'.config('portal.requests.max_files', 10), 'files.*' => 'file',
            'labels' => 'array', 'labels.*' => 'nullable|string|max:120', 'action' => 'required|in:draft,submit']);
        $files = [];
        foreach ((array) $request->file('files', []) as $i => $f) {
            if ($f) {
                $files[] = [$f, $request->input("labels.$i")];
            }
        }
        $data = array_map(fn ($v) => is_scalar($v) ? (string) $v : null, (array) $request->input('data', []));
        try {
            $saved = RequestService::save($user, $type, $data, $files, $request->input('action') === 'submit', $r);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['form' => __($e->getMessage())]);
        }

        return redirect()->route('client.requests.show', $saved->reference)
            ->with('portal_status', $saved->isDraft() ? __('portal.req.flash.draft_saved') : __('portal.req.flash.submitted', ['reference' => $saved->reference]))
            ->with('portal_submitted', ! $saved->isDraft());
    }

    public function show(Request $request, string $reference)
    {
        $user = $this->user($request);
        $r = $this->find($user, $reference);
        if ($r->canClientEdit() && (int) $r->submitted_by === (int) $user->id && $request->query('edit')) {
            return $this->form($user, $r->type, $r, (array) $request->old('data', []));
        }
        PortalNotification::query()->where('client_user_id', $user->id)->where('request_id', $r->id)->whereNull('read_at')->update(['read_at' => now()]);
        $sign = fn ($f) => URL::temporarySignedRoute('client.requests.file', now()->addMinutes(10), ['reference' => $r->reference, 'file' => $f->id]);

        return view('portal.requests.show', ['user' => $user, 'client' => $user->client, 'r' => $r, 'def' => RequestTypes::get($r->type),
            'timeline' => RequestService::clientTimeline($r), 'sign' => $sign,
            'files' => $r->files()->where('visibility', 'client')->get(), 'fields' => RequestService::answers($r)]);
    }

    public function reply(Request $request, string $reference)
    {
        $user = $this->user($request);
        $r = $this->find($user, $reference);
        $request->validate(['body' => 'nullable|string|max:4000', 'files' => 'array|max:'.config('portal.requests.max_files', 10), 'files.*' => 'file',
            'labels' => 'array', 'labels.*' => 'nullable|string|max:120']);
        $files = [];
        foreach ((array) $request->file('files', []) as $i => $f) {
            if ($f) {
                $files[] = [$f, $request->input("labels.$i")];
            }
        }
        try {
            RequestService::clientReply($r, $user, $request->input('body'), $files);
        } catch (RuntimeException $e) {
            return back()->withErrors(['body' => __($e->getMessage())]);
        }

        return redirect()->to(route('client.requests.show', $r->reference).'#timeline')->with('portal_status', __('portal.req.flash.reply_sent'));
    }

    public function cancel(Request $request, string $reference)
    {
        $user = $this->user($request);
        $r = $this->find($user, $reference);
        $request->validate(['reason' => 'nullable|string|max:1000']);
        try {
            RequestService::cancel($r, $user, $request->input('reason'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['form' => __($e->getMessage())]);
        }

        return redirect()->route('client.requests.show', $r->reference)->with('portal_status', __('portal.req.flash.cancelled'));
    }

    public function file(Request $request, string $reference, int $file)
    {
        abort_unless($request->hasValidSignature(), 403);
        $user = $this->user($request);
        $r = $this->find($user, $reference);
        $f = RequestService::file($r, $file, true);
        abort_unless($f, 404);

        return Documents::download($f, 'client:'.$user->id);
    }

    public function memberSearch(Request $request)
    {
        $user = $this->user($request);
        abort_unless($user->may('members') || $user->may('member_identity') || $user->may('requests'), 403);

        return response()->json(['items' => RequestService::searchMembers($user, (string) $request->input('q', ''))]);
    }

    public function notifications(Request $request)
    {
        $user = $request->user('client');
        $items = PortalNotification::query()->where('client_user_id', $user->id)->with('request:id,reference,type,status')->latest('id')->paginate(20);

        return view('portal.requests.notifications', ['user' => $user, 'client' => $user->client, 'items' => $items]);
    }

    public function readAll(Request $request)
    {
        PortalNotification::query()->where('client_user_id', $request->user('client')->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }
}
