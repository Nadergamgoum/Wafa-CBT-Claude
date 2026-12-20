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
use App\Portal\People;
use App\Portal\Spreadsheet\XlsxWriter;
use App\Portal\ZeroValue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Client portal pages and JSON endpoints. Every query is scoped to the signed-in user's client
 * (never to an id taken from the request). Consumption data is view-only: there is deliberately no consumption
 * export, download or bulk endpoint. Individual claim records are only returned for one deliberately selected person
 * (15 per page). Employment / membership status is never returned by any client endpoint.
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

    /** Executive overview: whole published dataset, no filters, no individual records. */
    public function dashboard(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);

        return view('portal.executive', $this->context($request));
    }

    /** Detailed Analysis workspace: client-initiated filters and (authorised) employee & family search. */
    public function analysis(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);

        return view('portal.analysis', $this->context($request));
    }

    public function zero(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);

        return view('portal.zero', $this->context($request));
    }

    public function members(Request $request)
    {
        abort_unless($request->user('client')->may('members'), 403);

        return view('portal.members', $this->context($request));
    }

    protected function noData(Request $request, ClaimFilters $filters): ?JsonResponse
    {
        $coverage = Coverage::forClient($request->user('client')->client, isset($filters->values['period']) ? (int) $filters->values['period'] : null);

        // Nothing approved yet for this client / policy: never show zero-valued KPIs as if they were real figures.
        return $coverage['has_data'] ? null : response()->json(['no_data' => true, 'coverage' => $coverage]);
    }

    public function overview(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);
        // The overview is deliberately not filterable (only the policy year, when a client has several).
        $filters = new ClaimFilters($request->user('client'), array_intersect_key($request->input(), ['period' => 1]));

        return $this->noData($request, $filters)
            ?? response()->json((new ClaimAnalytics($filters))->overview() + ['no_data' => false, 'coverage' => Coverage::forClient($request->user('client')->client)]);
    }

    public function summary(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);
        $filters = ClaimFilters::fromRequest($request);

        return $this->noData($request, $filters)
            ?? response()->json((new ClaimAnalytics($filters))->summary() + ['no_data' => false, 'filters' => array_keys($filters->values)]);
    }

    public function options(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);

        return response()->json((new ClaimAnalytics(ClaimFilters::fromRequest($request)))->options());
    }

    public function lookup(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);

        return response()->json(['items' => (new ClaimAnalytics(new ClaimFilters($request->user('client'), [])))
            ->lookup((string) $request->input('field', ''), (string) $request->input('q', ''))]);
    }

    /** Authorised employee search (name, membership or staff number; partial match; all employment statuses). */
    public function people(Request $request)
    {
        $filters = ClaimFilters::fromRequest($request);
        abort_unless($request->user('client')->may('dashboard') && People::available($filters), 403);
        $scope = $request->input('scope') === 'zero' ? 'zero' : 'all';

        return response()->json(['items' => (new People($filters))->search((string) $request->input('q', ''), $scope)]);
    }

    public function person(Request $request)
    {
        $user = $request->user('client');
        $filters = ClaimFilters::fromRequest($request);
        abort_unless($user->may('dashboard') && People::available($filters), 403);
        $people = new People($filters);
        $p = $people->decode((string) $request->input('ref', ''));
        abort_if($p === null, 404);
        $result = $people->person($p);
        abort_if($result === null, 404);
        AuditLog::record('person.viewed', $user->client_id, ['filters' => array_keys($filters->values)]);

        return response()->json($result);
    }

    /** Individual claim records: only for one deliberately selected person, and only with the claim-records permission. */
    public function personClaims(Request $request)
    {
        $user = $request->user('client');
        $filters = ClaimFilters::fromRequest($request);
        abort_unless($user->may('claim_lines') && People::available($filters), 403);
        $people = new People($filters);
        $p = $people->decode((string) $request->input('ref', ''));
        abort_if($p === null, 404);
        $kind = $request->input('kind') === 'zero' ? 'zero' : 'paid';
        $page = (int) $request->input('page', 1);
        if ($page === 1) {
            AuditLog::record('claims.viewed', $user->client_id, ['kind' => $kind, 'filters' => array_keys($filters->values)]);
        }

        return response()->json($people->claims($p, $kind, $page, (string) $request->input('sort', 'date_desc')));
    }

    public function zeroSummary(Request $request)
    {
        abort_unless($request->user('client')->may('dashboard'), 403);
        $filters = ClaimFilters::fromRequest($request);

        return $this->noData($request, $filters) ?? response()->json((new ZeroValue($filters))->summary() + ['no_data' => false]);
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
