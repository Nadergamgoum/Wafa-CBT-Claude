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
     * Privacy defaults: claim/card references, inactive/deletion status, upload metadata and internal fields are hidden.
     */
    public const FIELDS = [
        'consumption' => [
            'claim_date' => ['Claim date', ['visible', 'filterable', 'detail'], false],
            'member_name' => ['Member name', ['visible', 'searchable', 'filterable', 'detail'], true],
            'staff_no' => ['Staff number', ['visible', 'searchable', 'filterable', 'detail'], true],
            'member_no' => ['Member / card number', [], true],
            'relation' => ['Relation', ['visible', 'filterable', 'detail'], false],
            'gender' => ['Gender', ['filterable'], false],
            'plan' => ['Plan', ['visible', 'filterable', 'detail'], false],
            'class' => ['Class', ['visible', 'filterable', 'detail'], false],
            'sub_category' => ['Sub-category', ['visible', 'searchable', 'filterable', 'detail'], false],
            'coverage' => ['Coverage / benefit', ['visible', 'filterable', 'detail'], false],
            'medical_category' => ['Medical category', ['visible', 'filterable', 'detail'], false],
            'icd' => ['ICD code', ['visible', 'searchable', 'filterable', 'detail'], true],
            'diagnosis' => ['Diagnosis', ['visible', 'searchable', 'filterable', 'detail'], true],
            'provider' => ['Provider', ['visible', 'searchable', 'filterable', 'detail'], false],
            'status' => ['Claim status', ['visible', 'filterable', 'detail'], false],
            'member_status' => ['Member status (active / deleted)', [], false],
            'emergency' => ['Emergency flag', ['filterable'], false],
            'chronic' => ['Chronic flag', ['visible', 'filterable'], false],
        ],
        'family' => [
            'member_name' => ['Member name', ['visible', 'searchable', 'detail'], true],
            'staff_no' => ['Staff number', ['visible', 'searchable', 'detail'], true],
            'relation' => ['Relation', ['visible', 'detail'], false],
            'sub_category' => ['Sub-category breakdown', ['visible', 'detail'], false],
            'medical_category' => ['Medical category breakdown', ['visible', 'detail'], false],
            'diagnosis' => ['Diagnosis breakdown', [], true],
        ],
        'members' => [
            'name' => ['Name', ['visible', 'searchable', 'detail'], false],
            'member_no' => ['Member / card number', ['visible', 'searchable', 'detail'], false],
            'staff_no' => ['Staff number', ['visible', 'searchable', 'detail'], false],
            'relation' => ['Relation', ['visible', 'filterable', 'detail'], false],
            'gender' => ['Gender', ['visible', 'filterable', 'detail'], false],
            'age' => ['Age', ['visible', 'detail'], false],
            'plan' => ['Plan', ['visible', 'filterable', 'detail'], false],
            'class' => ['Class', ['visible', 'filterable', 'detail'], false],
            'branch' => ['Branch / location', ['visible', 'filterable', 'detail'], false],
            'start_date' => ['Start date', ['visible', 'detail'], false],
            'expiry_date' => ['Expiry date', [], false],
            'first_eligibility_date' => ['First eligibility date', [], false],
            'is_employee' => ['Employee flag', [], false],
            'endorsement_reason' => ['Endorsement reason', [], false],
        ],
        'members_export' => [
            'member_no' => ['Member / card number', ['export'], false],
            'staff_no' => ['Staff number', ['export'], false],
            'name' => ['Name', ['export'], false],
            'relation' => ['Relation', ['export'], false],
            'gender' => ['Gender', ['export'], false],
            'age' => ['Age', ['export'], false],
            'plan' => ['Plan', ['export'], false],
            'class' => ['Class', ['export'], false],
            'branch' => ['Branch / location', ['export'], false],
            'is_employee' => ['Employee flag', ['export'], false],
            'first_eligibility_date' => ['First eligibility date', ['export'], false],
            'start_date' => ['Start date', ['export'], false],
            'expiry_date' => ['Expiry date', ['export'], false],
            'endorsement_reason' => ['Endorsement reason', [], false],
        ],
    ];

    /** Flags that are meaningful per scope (the admin form only offers these). */
    public const SCOPE_FLAGS = [
        'consumption' => ['visible', 'searchable', 'filterable', 'detail'],
        'family' => ['visible', 'searchable', 'detail'],
        'members' => ['visible', 'searchable', 'filterable', 'detail'],
        'members_export' => ['export'],
    ];

    public function __construct(protected array $config = [])
    {
    }

    public function allows(string $scope, string $field, string $flag): bool
    {
        if (! isset(self::FIELDS[$scope][$field]) || ! in_array($flag, self::SCOPE_FLAGS[$scope], true)) {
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
