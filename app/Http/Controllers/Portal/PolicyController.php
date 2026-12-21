<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Portal\AuditLog;
use App\Models\Portal\Policy;
use App\Models\Portal\PolicyDocument;
use App\Portal\Catalog;
use App\Portal\Features;
use App\Portal\Requests\Documents;
use Illuminate\Http\Request;

/**
 * V5.2: Policies & Benefits. The page is always reachable: it shows the client's confirmed plans (names and annual
 * limits WAFA configured in the plan catalog) and a preview of the medical and life sections. Policy content, benefits
 * and documents appear only when WAFA has published them AND switched Client Policy & Benefits Content on; nothing is
 * invented for missing information.
 */
class PolicyController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user('client');
        abort_unless($user->may('policies'), 403);
        $client = $user->client;
        $live = Features::on('policies');
        $plans = Catalog::for($client)->plans();
        // Highest limit first; for equal limits the "+" tier comes before its base plan (B+ before B).
        $key = fn ($p) => [-($p['limit'] ?? 0), rtrim($p['code'], '+'), str_ends_with($p['code'], '+') ? 0 : 1];
        usort($plans, fn ($a, $b) => $key($a) <=> $key($b));
        $policies = collect();
        if ($live) {
            $policies = Policy::query()->where('client_id', $client->id)->published()->orderBy('sort')->orderBy('id')
                ->with(['benefits' => fn ($q) => $q->where('is_published', true), 'documents' => fn ($q) => $q->where('is_current', true)->where('is_published', true)])
                ->get()->groupBy('kind');
        }

        return view('portal.policies.index', ['user' => $user, 'client' => $client, 'live' => $live, 'plans' => $plans, 'policies' => $policies]);
    }

    public function document(Request $request, int $document)
    {
        $user = $request->user('client');
        abort_unless($user->may('policies'), 403);
        $doc = PolicyDocument::query()->where('client_id', $user->client_id)->where('is_current', true)->where('is_published', true)->findOrFail($document);
        $policy = Policy::query()->where('client_id', $user->client_id)->findOrFail($doc->policy_id);
        abort_unless($policy->shows('documents'), 404);
        AuditLog::record('policy.document_downloaded', $doc->client_id, ['policy' => $policy->id, 'document' => $doc->id, 'by' => 'client:'.$user->id]);

        return Documents::streamPrivate($doc->path, $doc->original_name, $doc->mime);
    }
}
