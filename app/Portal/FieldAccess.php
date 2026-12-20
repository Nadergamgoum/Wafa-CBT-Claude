<?php

namespace App\Portal;

/**
 * Admin-controlled visibility of client-facing fields, per screen ("scope"). Enforced server-side: a field that is not
 * visible is never selected or returned, a field that is not filterable/searchable is ignored in filters and search,
 * and members exports only contain export-enabled columns. Hiding a field never removes rows, so totals stay exact.
 * Identity fields additionally require the user's member-identity permission (enforced by the callers).
 */
class FieldAccess
{
    public const FLAGS = ['visible' => 'Visible', 'searchable' => 'Searchable', 'filterable' => 'Filterable', 'detail' => 'In detail views', 'export' => 'In export'];

    public const SCOPES = [
        'consumption' => 'Consumption Explorer (dashboard, charts, records)',
        'family' => 'Employee & Family details',
        'members' => 'Active Members list',
        'members_export' => 'Active Members export',
    ];

    /**
     * field => [label, default flags, identity?]. Flags not listed default to false.
     * Privacy defaults: technical codes (ICD, coverage, claim status) are hidden; employee status, upload metadata and
     * claim references are not client fields at all (see NEVER_CLIENT).
     */
    public const FIELDS = [
        'consumption' => [
            'claim_date' => ['Claim / service date', ['visible', 'filterable', 'detail'], false],
            'member_name' => ['Employee / member name', ['visible', 'searchable', 'detail'], true],
            'staff_no' => ['Staff / employee number', ['visible', 'searchable', 'detail'], true],
            'member_no' => ['Membership number', ['visible', 'searchable', 'detail'], true],
            'relation' => ['Relationship (principal / spouse / child)', ['visible', 'detail'], false],
            'gender' => ['Gender', [], false],
            'plan' => ['Benefit plan (canonical)', ['visible', 'filterable', 'detail'], false],
            'region' => ['Region (via the Active Members list)', ['visible', 'filterable', 'detail'], false],
            'sub_category' => ['Medical service (sub-category)', ['visible', 'searchable', 'filterable', 'detail'], false],
            'provider' => ['Medical provider', ['visible', 'searchable', 'filterable', 'detail'], false],
            'diagnosis' => ['Diagnosis description (readable)', ['visible', 'filterable', 'detail'], true],
            'medical_category' => ['Related condition group', [], false],
            'coverage' => ['Coverage / benefit code (internal)', [], false],
            'icd' => ['ICD code (technical)', [], true],
            'status' => ['Claim status (insurer, technical)', [], false],
            'emergency' => ['Emergency flag', [], false],
            'chronic' => ['Chronic flag', [], false],
        ],
        'family' => [
            'member_name' => ['Member name', ['visible', 'searchable', 'detail'], true],
            'staff_no' => ['Staff number', ['visible', 'searchable', 'detail'], true],
            'member_no' => ['Membership number', ['visible', 'detail'], true],
            'relation' => ['Relationship', ['visible', 'detail'], false],
            'sub_category' => ['Medical service breakdown', ['visible', 'detail'], false],
            'provider' => ['Provider breakdown', ['visible', 'detail'], false],
            'diagnosis' => ['Diagnosis breakdown (readable)', ['visible', 'detail'], true],
            'medical_category' => ['Related condition group breakdown', [], false],
        ],
        'members' => [
            'name' => ['Name', ['visible', 'searchable', 'detail'], false],
            'member_no' => ['Membership number', ['visible', 'searchable', 'detail'], false],
            'staff_no' => ['Staff number', ['visible', 'searchable', 'detail'], false],
            'relation' => ['Relationship', ['visible', 'filterable', 'detail'], false],
            'gender' => ['Gender', ['visible', 'filterable', 'detail'], false],
            'age' => ['Age', ['visible', 'detail'], false],
            'plan' => ['Benefit plan (canonical)', ['visible', 'filterable', 'detail'], false],
            'region' => ['Region (canonical)', ['visible', 'filterable', 'detail'], false],
            'start_date' => ['Start date', ['visible', 'detail'], false],
            'expiry_date' => ['Expiry date', [], false],
            'first_eligibility_date' => ['First eligibility date', [], false],
            'is_employee' => ['Employee flag', [], false],
        ],
        'members_export' => [
            'member_no' => ['Membership number', ['export'], false],
            'staff_no' => ['Staff number', ['export'], false],
            'name' => ['Name', ['export'], false],
            'relation' => ['Relationship', ['export'], false],
            'gender' => ['Gender', ['export'], false],
            'age' => ['Age', ['export'], false],
            'plan' => ['Benefit plan (canonical)', ['export'], false],
            'region' => ['Region (canonical)', ['export'], false],
            'is_employee' => ['Employee flag', ['export'], false],
            'first_eligibility_date' => ['First eligibility date', ['export'], false],
            'start_date' => ['Start date', ['export'], false],
            'expiry_date' => ['Expiry date', ['export'], false],
        ],
    ];

    /**
     * Never client-facing, whatever an admin configures (V3 business rule): employee/membership status (active,
     * deleted, inactive, out of service), deletion dates and endorsement reasons stay internal to WAFA Admin. V4: the
     * insurance class and the raw branch / reference code are internal too (clients see the canonical Plan and Region),
     * as are the original / offline amount split and the Offline rules.
     */
    public const NEVER_CLIENT = ['member_status', 'deletion_date', 'endorsement_reason', 'status_reason', 'amount_original', 'amount_offline',
        'class', 'branch', 'plan_code', 'region_source', 'source_region', 'is_estimate', 'offline_adjustment_id'];

    /** Flags that are meaningful per scope (the admin form only offers these). */
    public const SCOPE_FLAGS = [
        'consumption' => ['visible', 'searchable', 'filterable', 'detail'],
        'family' => ['visible', 'searchable', 'detail'],
        'members' => ['visible', 'searchable', 'filterable', 'detail'],
        'members_export' => ['export'],
    ];

    public function __construct(protected array $config = []) {}

    public function allows(string $scope, string $field, string $flag): bool
    {
        if (in_array($field, self::NEVER_CLIENT, true) || ! isset(self::FIELDS[$scope][$field]) || ! in_array($flag, self::SCOPE_FLAGS[$scope], true)) {
            return false;
        }
        // A hidden field is hidden everywhere: it can never be searched, filtered or shown in detail views (no leaks).
        if ($flag !== 'visible' && in_array('visible', self::SCOPE_FLAGS[$scope], true) && ! $this->allows($scope, $field, 'visible')) {
            return false;
        }
        $set = $this->config[$scope][$field][$flag] ?? null;
        if ($set !== null) {
            return (bool) $set;
        }

        return in_array($flag, self::FIELDS[$scope][$field][1], true);
    }

    /** @return list<string> fields of the scope having the flag */
    public function fields(string $scope, string $flag): array
    {
        return array_values(array_filter(array_keys(self::FIELDS[$scope] ?? []), fn ($f) => $this->allows($scope, $f, $flag)));
    }

    public static function isIdentity(string $scope, string $field): bool
    {
        return (bool) (self::FIELDS[$scope][$field][2] ?? false);
    }

    /** Full effective matrix (defaults merged with overrides), for the admin form. */
    public function matrix(): array
    {
        $out = [];
        foreach (self::FIELDS as $scope => $fields) {
            foreach ($fields as $field => $_) {
                foreach (self::SCOPE_FLAGS[$scope] as $flag) {
                    $out[$scope][$field][$flag] = $this->allows($scope, $field, $flag);
                }
            }
        }

        return $out;
    }

    /** Keep only known scope/field/flag keys (input from the admin form). */
    public static function sanitize(array $input): array
    {
        $out = [];
        foreach (self::FIELDS as $scope => $fields) {
            foreach ($fields as $field => $_) {
                foreach (self::SCOPE_FLAGS[$scope] as $flag) {
                    if (isset($input[$scope][$field][$flag])) {
                        $out[$scope][$field][$flag] = (bool) $input[$scope][$field][$flag];
                    }
                }
            }
        }

        return $out;
    }
}
