<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Portal\AuditLog;
use App\Models\Portal\Member;
use App\Portal\ClaimAnalytics;
use App\Portal\ClaimFilters;
use App\Portal\Coverage;
use App\Portal\FamilyQuery;
use App\Portal\MemberQuery;
use App\Portal\Spreadsheet\XlsxWriter;
use Illuminate\Http\Request;

/**
 * Client portal pages and JSON endpoints. Every query is scoped to the signed-in user's client
 * (never to an id taken from the request). Consumption data is view-only: there is deliberately
 * no consumption export, download or bulk endpoint, and drill-down pages are capped at 25 rows.
 */
class PortalController extends Controller
{
    protected function context(Request $request): array
    {
        $user = $request->user('client');
        $client = $user->client;

        return [
            'user' => $user,
            'client' => $client,
            'periods' => $client->periods()->get(['id', 'name', 'policy_number', 'starts_on', 'ends_on']),
            'coverage' => Coverage::forClient($client),
            'membersInfo' => Coverage::members($client),
        ];
    }

    public function dashboard(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);

        return view('portal.dashboard', $this->context($request) + ['mode' => 'dashboard']);
    }

    public function consumptions(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);

        return view('portal.dashboard', $this->context($request) + ['mode' => 'consumptions']);
    }

    public function members(Request $request)
    {
        abort_unless($request->user('client')->may('members'), 403);

        return view('portal.members', $this->context($request));
    }

    public function summary(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);
        $filters = ClaimFilters::fromRequest($request);

        $coverage = Coverage::forClient($request->user('client')->client, isset($filters->values['period']) ? (int) $filters->values['period'] : null);
        if (! $coverage['has_data']) {
            // Nothing approved yet for this client / policy: never show zero-valued KPIs as if they were real figures.
            return response()->json(['no_data' => true, 'coverage' => $coverage, 'filters' => array_keys($filters->values)]);
        }

        return response()->json((new ClaimAnalytics($filters))->summary() + ['no_data' => false, 'coverage' => $coverage, 'filters' => array_keys($filters->values)]);
    }

    public function options(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);

        return response()->json((new ClaimAnalytics(ClaimFilters::fromRequest($request)))->options());
    }

    public function claims(Request $request)
    {
        $user = $request->user('client');
        abort_unless($user->may('claim_lines'), 403);
        $filters = ClaimFilters::fromRequest($request);
        $result = (new ClaimAnalytics($filters))->lines((int) $request->input('page', 1), (int) $request->input('per_page', 25), (string) $request->input('sort', 'date_desc'));
        if ((int) $request->input('page', 1) === 1) {
            AuditLog::record('claims.viewed', $user->client_id, ['filters' => array_keys($filters->values)]);
        }

        return response()->json($result);
    }

    public function memberList(Request $request)
    {
        abort_unless($request->user('client')->may('members'), 403);
        $q = new MemberQuery($request->user('client'), $request->input());
        $page = (int) $request->input('page', 1);
        $result = ($q->values['view'] ?? 'list') === 'family' ? $q->families($page) : $q->page($page);

        return response()->json($result + ['view' => $q->values['view'] ?? 'list', 'options' => $q->options(), 'stats' => $q->stats(),
            'filterable' => array_values(array_filter(MemberQuery::FILTERS, fn ($f) => $q->fields->allows('members', $f, 'filterable')))]);
    }

    /** Consumption Family View: families ranked by combined consumption (identity permission + verified linkage only). */
    public function families(Request $request)
    {
        $user = $request->user('client');
        $filters = ClaimFilters::fromRequest($request);
        abort_unless($user->may('dashboard') && FamilyQuery::available($filters), 403);
        $search = $request->input('family_q');

        return response()->json((new FamilyQuery($filters))->families((int) $request->input('page', 1), is_string($search) ? $search : null));
    }

    public function family(Request $request)
    {
        $user = $request->user('client');
        $filters = ClaimFilters::fromRequest($request);
        abort_unless($user->may('dashboard') && FamilyQuery::available($filters), 403);
        $result = (new FamilyQuery($filters))->family((string) $request->input('key'));
        abort_if($result === null, 404);
        AuditLog::record('family.viewed', $user->client_id, ['filters' => array_keys($filters->values)]);

        return response()->json($result);
    }

    /** The ONLY export in the portal: the signed-in client's own Active Members list (filtered), as .xlsx. */
    public function exportMembers(Request $request)
    {
        $user = $request->user('client');
        abort_unless($user->may('members_export'), 403);
        $q = new MemberQuery($user, $request->input());
        $count = $q->query()->count();
        abort_if($count > config('portal.members_export_max_rows'), 422, 'Too many rows; narrow the filters.');

        $cols = $q->exportColumns();
        abort_if($cols === [], 422, 'No columns are enabled for export.');
        $headers = array_map(fn ($c) => __('portal.member_cols.'.$c), $cols);
        $tmp = tempnam(sys_get_temp_dir(), 'mbr');
        XlsxWriter::write($tmp, 'Active members', $headers, $q->query()->orderBy('name')->lazy(1000)->map(
            fn (Member $m) => array_map(fn ($c) => match ($c) {
                'is_employee' => $m->is_employee === null ? null : ($m->is_employee ? 'Y' : 'N'),
                'start_date', 'first_eligibility_date', 'expiry_date' => $m->{$c}?->format('Y-m-d'),
                default => $m->{$c},
            }, $cols)
        ));
        AuditLog::record('members.exported', $user->client_id, ['rows' => $count, 'filters' => array_keys($q->values)]);
        $name = 'active-members-'.str($user->client->slug)->slug().'-'.now()->format('Ymd-His').'.xlsx';

        return response()->download($tmp, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }
}
