<?php

namespace App\Portal\Requests;

use App\Models\Portal\Client;
use App\Portal\Catalog;
use App\Portal\Features;

/**
 * Service-request catalogue: the six request types, their form steps and fields (only the fields relevant to a type are
 * shown), the statuses each type may use, and the per-client settings (enabled types, document checklist).
 *
 * Field definition: [type, required, extra]. Types: text, textarea, date, datetime, select, member, plan, region.
 * extra: options (select), show_if [field => [values]], max, past (date must not be in the future), future (datetime),
 * manual (member: allow entering a person who is not in the Active Members list).
 * Labels come from lang/{en,ar}/portal.php → req.fields / req.options. Nothing here decides coverage or eligibility.
 */
class RequestTypes
{
    public const STATUSES = ['draft', 'submitted', 'under_review', 'info_required', 'in_progress', 'sent_to_insurer', 'completed', 'rejected', 'cancelled'];

    /** Statuses that end a request (no further client action). */
    public const CLOSED = ['completed', 'rejected', 'cancelled'];

    /** Outcomes recorded on completion. Insurer outcomes require an attached insurer document (evidence). */
    public const OUTCOMES = [
        'processed' => false,                // administrative request processed by WAFA
        'insurer_approved' => true,
        'insurer_partially_approved' => true,
        'insurer_declined' => true,
        'closed_no_insurer_decision' => false,
    ];

    protected const PERSON_NEW = [
        'full_name' => ['text', true, ['max' => 160]],
        'relation' => ['select', true, ['options' => ['employee', 'spouse', 'child']]],
        'principal' => ['member', true, ['show_if' => ['relation' => ['spouse', 'child']]]],
        'staff_no' => ['text', false, ['max' => 40, 'show_if' => ['relation' => ['employee']]]],
        'gender' => ['select', true, ['options' => ['male', 'female']]],
        'date_of_birth' => ['date', true, ['past' => true]],
    ];

    protected const COVERAGE = [
        'effective_date' => ['date', true, []],
        'plan' => ['plan', true, []],
        'region' => ['region', false, []],
    ];

    protected const DELETION = [
        'deletion_date' => ['date', true, []],
        'reason' => ['select', true, ['options' => ['resignation', 'termination', 'retirement', 'death', 'end_of_dependency', 'other']]],
        'reason_other' => ['text', true, ['max' => 160, 'show_if' => ['reason' => ['other']]]],
    ];

    protected const POLICY = [
        'policy_kind' => ['select', true, ['options' => ['group_life', 'medical', 'other', 'unknown']]],
        'policy_reference' => ['text', false, ['max' => 80]],
    ];

    protected const CLAIMANT = [
        'claimant_name' => ['text', false, ['max' => 160]],
        'claimant_relation' => ['text', false, ['max' => 60]],
        'claimant_contact' => ['text', false, ['max' => 120]],
    ];

    public static function all(): array
    {
        $addition = self::PERSON_NEW + self::COVERAGE;

        return [
            'member_addition' => [
                'icon' => 'add', 'sensitive' => false,
                'steps' => ['person' => self::PERSON_NEW, 'coverage' => self::COVERAGE + ['notes' => ['textarea', false, ['max' => 2000]]]],
                'documents' => ['id_copy', 'relationship_proof', 'employment_letter'],
                'require_documents' => false,
            ],
            'member_deletion' => [
                'icon' => 'remove', 'sensitive' => false,
                'steps' => ['person' => ['member' => ['member', true, []]], 'details' => self::DELETION + ['notes' => ['textarea', false, ['max' => 2000]]]],
                'documents' => ['deletion_letter'],
                'require_documents' => false,
            ],
            'urgent' => [
                'icon' => 'urgent', 'sensitive' => false,
                'steps' => [
                    'urgency' => [
                        'underlying' => ['select', true, ['options' => ['member_addition', 'member_deletion', 'insurance_approval', 'other']]],
                        'urgency_reason' => ['textarea', true, ['max' => 1000]],
                        'required_by' => ['datetime', true, ['future' => true]],
                    ],
                    'person' => self::when(['underlying' => ['member_addition']], $addition)
                        + ['member' => ['member', true, ['show_if' => ['underlying' => ['member_deletion', 'insurance_approval']]]]]
                        + self::when(['underlying' => ['member_deletion']], self::DELETION),
                    'details' => ['provider' => ['text', false, ['max' => 160, 'show_if' => ['underlying' => ['insurance_approval']]]],
                        'details' => ['textarea', true, ['max' => 4000]]],
                ],
                'documents' => ['supporting_document', 'medical_report'],
                'require_documents' => false,
            ],
            'death_claim' => [
                'icon' => 'claim_doc', 'sensitive' => true, 'group' => 'life',
                'steps' => [
                    'person' => ['member' => ['member', true, ['manual' => true]]],
                    'event' => ['date_of_death' => ['date', true, ['past' => true]]] + self::POLICY,
                    'claimant' => self::CLAIMANT + ['notes' => ['textarea', false, ['max' => 2000]]],
                ],
                'documents' => ['death_certificate', 'id_copy', 'claimant_id', 'employer_letter'],
                'require_documents' => true,
            ],
            'life_claim' => [
                'icon' => 'life', 'sensitive' => true, 'group' => 'life', 'offered' => false,
                'steps' => [
                    'person' => ['member' => ['member', true, ['manual' => true]]],
                    'event' => ['event_type' => ['select', true, ['options' => ['death', 'terminal_illness', 'total_permanent_disability', 'other']]],
                        'event_date' => ['date', true, ['past' => true]]] + self::POLICY,
                    'claimant' => self::CLAIMANT + ['details' => ['textarea', true, ['max' => 4000]]],
                ],
                'documents' => ['claim_form', 'medical_report', 'id_copy', 'claimant_id'],
                'require_documents' => true,
            ],
            'disability_claim' => [
                'icon' => 'disability', 'sensitive' => true, 'group' => 'life',
                'steps' => [
                    'person' => ['member' => ['member', true, ['manual' => true]]],
                    'event' => ['event_date' => ['date', true, ['past' => true]],
                        'disability_type' => ['select', false, ['options' => ['temporary_total', 'permanent_partial', 'permanent_total', 'not_specified']]]] + self::POLICY,
                    'details' => ['details' => ['textarea', true, ['max' => 4000]], 'notes' => ['textarea', false, ['max' => 2000]]],
                ],
                'documents' => ['medical_report', 'disability_assessment', 'incident_report', 'claim_form'],
                'require_documents' => true,
            ],
        ];
    }

    protected static function when(array $cond, array $fields): array
    {
        return array_map(fn ($f) => [$f[0], $f[1], ['show_if' => $cond + (($f[2] ?? [])['show_if'] ?? [])] + ($f[2] ?? [])], $fields);
    }

    public static function exists(string $type): bool
    {
        return isset(self::all()[$type]);
    }

    public static function get(string $type): array
    {
        return self::all()[$type] ?? throw new \InvalidArgumentException('Unknown request type');
    }

    /** Flat field list of a type: key => definition. */
    public static function fields(string $type): array
    {
        $out = [];
        foreach (self::get($type)['steps'] as $fields) {
            $out += $fields;
        }

        return $out;
    }

    /** Statuses WAFA may set for a type (claims may be sent to an insurer; administrative requests usually are too). */
    public static function statuses(string $type): array
    {
        return array_values(array_diff(self::STATUSES, ['draft']));
    }

    public static function isClaim(string $type): bool
    {
        return in_array($type, ['death_claim', 'life_claim', 'disability_claim'], true);
    }

    public static function outcomes(string $type): array
    {
        return self::isClaim($type)
            ? ['insurer_approved', 'insurer_partially_approved', 'insurer_declined', 'closed_no_insurer_decision']
            : ['processed', 'insurer_approved', 'insurer_declined', 'closed_no_insurer_decision'];
    }

    /** Per-client settings: enabled types and document checklists (WAFA Admin → Clients → Service requests). */
    public static function settings(Client $client, string $type): array
    {
        $def = self::get($type);
        $s = $client->service_settings['types'][$type] ?? [];

        return [
            'enabled' => (bool) ($s['enabled'] ?? true),
            'documents' => array_values(array_filter((array) ($s['documents'] ?? []))) ?: array_map(fn ($d) => __('portal.req.docs.'.$d), $def['documents']),
            'require_documents' => (bool) ($s['require_documents'] ?? $def['require_documents']),
            'instructions' => (string) ($s['instructions'] ?? ''),
        ];
    }

    /** Settings group holding the global WAFA Admin switch for client service requests (V5.1). */
    public const FEATURES = 'portal_features';

    /**
     * Whether clients may use service requests at all (WAFA Admin → Client portal → Request settings). Off by default:
     * the Services page then shows the request cards as "Coming soon" and every request URL, API and POST is refused on
     * the server. Workflows, data and Admin tools stay in place, so switching it on needs no rebuild or redeploy.
     */
    public static function live(): bool
    {
        return Features::on('requests');
    }

    /**
     * Types a client may start: offered to clients (V5.2: the generic life insurance claim is kept in the engine for
     * existing records and possible later use, but not offered, because Death and Disability claims cover it) and
     * enabled for this client.
     */
    public static function enabled(Client $client): array
    {
        return array_values(array_filter(array_keys(self::all()), fn ($t) => (self::get($t)['offered'] ?? true) && self::settings($client, $t)['enabled']));
    }

    /** V5.2: client-facing grouping of the request cards. */
    public static function grouped(array $types): array
    {
        $out = [];
        foreach ($types as $t) {
            $out[self::get($t)['group'] ?? 'membership'][] = $t;
        }

        return array_filter(array_replace(['membership' => [], 'life' => []], $out));
    }

    /** Whether a field is shown for the given answers. */
    public static function visible(array $def, array $data): bool
    {
        foreach ($def[2]['show_if'] ?? [] as $field => $values) {
            if (! in_array((string) ($data[$field] ?? ''), $values, true)) {
                return false;
            }
        }

        return true;
    }

    /** Options of a select / plan / region field for a client (value => label). */
    public static function options(Client $client, string $key, array $def): array
    {
        return match ($def[0]) {
            'plan' => collect(Catalog::for($client)->plans())->mapWithKeys(fn ($p) => [$p['code'] => __('portal.v.'.$p['label']) !== 'portal.v.'.$p['label'] ? __('portal.v.'.$p['label']) : $p['label']])->all()
                ?: ['unknown' => __('portal.req.options.unknown')],
            'region' => collect(Catalog::for($client)->regions())->mapWithKeys(fn ($r) => [$r => __('portal.v.'.$r) !== 'portal.v.'.$r ? __('portal.v.'.$r) : $r])->all(),
            'select' => collect($def[2]['options'] ?? [])->mapWithKeys(fn ($o) => [$o => __('portal.req.options.'.$o)])->all(),
            default => [],
        };
    }

    /**
     * Validation rules for the answers. Drafts only check formats; submission also enforces required visible fields.
     * Member fields carry an opaque picker token (resolved by RequestService), or a manual name when allowed.
     */
    public static function rules(Client $client, string $type, array $data, bool $submit): array
    {
        $rules = [];
        foreach (self::fields($type) as $key => $def) {
            [$kind, $required, $extra] = $def + [2 => []];
            $shown = self::visible($def, $data);
            $req = $submit && $required && $shown ? 'required' : 'nullable';
            $name = "data.$key";
            $rules[$name] = match ($kind) {
                'text' => [$req, 'string', 'max:'.($extra['max'] ?? 160)],
                'textarea' => [$req, 'string', 'max:'.($extra['max'] ?? 4000)],
                'date' => array_filter([$req, 'date', 'after:1900-01-01', ! empty($extra['past']) ? 'before_or_equal:today' : null, 'before:2100-01-01']),
                'datetime' => array_filter([$req, 'date', ! empty($extra['future']) && $submit ? 'after:now' : null, 'before:2100-01-01']),
                'select', 'plan', 'region' => [$req, 'string', 'in:'.implode(',', array_map(fn ($v) => str_replace(',', '', (string) $v), array_keys(self::options($client, $key, $def))))],
                'member' => [! empty($extra['manual']) ? 'nullable' : $req, 'string', 'max:1000'],
                default => ['nullable'],
            };
            if ($kind === 'member' && ! empty($extra['manual'])) {
                // Either a picked member or a manually entered name (+ optional staff number).
                $rules["data.{$key}_name"] = [$submit && $required && $shown ? "required_without:data.$key" : 'nullable', 'string', 'max:160'];
                $rules["data.{$key}_staff_no"] = ['nullable', 'string', 'max:40'];
            }
        }

        return $rules;
    }
}
