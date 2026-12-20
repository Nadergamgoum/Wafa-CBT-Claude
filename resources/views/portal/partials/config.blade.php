@php
    $portalConfig = array_merge([
        'mode' => $mode,
        'locale' => app()->getLocale(),
        'currency' => $client->currency ?: 'EGP',
        'identity' => $user->may('member_identity'),
        'claimLines' => $user->may('claim_lines') && $user->may('member_identity'),
        'family' => $user->may('member_identity') && $client->familyEnabled(),
        'analysisUrl' => route('client.analysis'),
        // V5.1: Active Members → "View consumption" opens the authorised Employees & Families view (identifier handed
        // over in sessionStorage, never in the URL).
        'employeesUrl' => $user->may('dashboard') && $user->may('member_identity') ? route('client.employees') : null,
        'endpoints' => ['overview' => route('client.api.overview'), 'summary' => route('client.api.summary'), 'options' => route('client.api.options'),
            'lookup' => route('client.api.lookup'), 'people' => route('client.api.people'), 'person' => route('client.api.person'),
            'claims' => route('client.api.person.claims'), 'families' => route('client.api.families'), 'family' => route('client.api.family'),
            'members' => route('client.api.members'), 'export' => route('client.members.export')],
        'i18n' => ['est' => __('portal.est'), 'view_consumption' => __('portal.view_consumption'), 'exec' => __('portal.exec'), 'an' => __('portal.an'), 'f' => __('portal.f'), 'col' => __('portal.col'),
            'v' => __('portal.v'), 'sort' => __('portal.sort'), 'member_cols' => __('portal.member_cols'),
            'loading' => __('portal.loading'), 'error' => __('portal.error'), 'retry' => __('portal.retry'), 'empty' => __('portal.empty'),
            'any' => __('portal.any'), 'prev' => __('portal.prev'), 'next' => __('portal.next'), 'page_of' => __('portal.page_of'),
            'months' => __('portal.months'), 'all_months' => __('portal.all_months'), 'months_selected' => __('portal.months_selected'),
            'other' => __('portal.other'), 'suppressed_group' => __('portal.suppressed_group'), 'suppressed_title' => __('portal.suppressed_title'),
            'suppressed_text' => __('portal.suppressed_text'), 'no_members' => __('portal.no_members'), 'show_dependents' => __('portal.show_dependents'),
            'hide_dependents' => __('portal.hide_dependents'), 'unlinked' => __('portal.members_unlinked'), 'family_size' => __('portal.family.size'),
            'members_view' => __('portal.members_view'), 'open_analysis' => __('portal.open_analysis')],
    ], $extra ?? []);
    // V5: readable medical-service labels (the original values stay in the data and in WAFA exports).
    foreach (config('portal.service_labels', []) as $raw => $labels) {
        $portalConfig['i18n']['v'][$raw] = $labels[app()->getLocale()] ?? $labels['en'] ?? $raw;
    }
    $portalConfig['endpoints']['requestNew'] = route('client.requests.index');
@endphp
<script type="application/json" id="portal-config">{!! json_encode($portalConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
