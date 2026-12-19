<?php

return [
    /*
    | The corporate client analytics portal (/client) is OFF unless PORTAL_ENABLED=true is set in .env.
    */
    'enabled' => (bool) env('PORTAL_ENABLED', false),

    /*
    | Synthetic demonstration data. Only a development/staging copy may set PORTAL_DEMO_DATA=true.
    | When false (Production), the demo seeder refuses to run, demo clients cannot sign in and the
    | "demo data" switch is hidden in Admin, so illustrative figures can never appear as real data.
    */
    'demo_data' => (bool) env('PORTAL_DEMO_DATA', false),

    // Export ceiling for the Active Members list (the only export in the portal).
    'members_export_max_rows' => 20000,

    /*
    | Approved Offline-consumption distribution rules (key => class implementing App\Portal\Offline\Strategy).
    | Deliberately EMPTY: no methodology has been approved, so Offline adjustments can be drafted and previewed
    | but never calculated or published ("Draft — awaiting calculation-rule configuration").
    */
    'offline_strategies' => [],

    // Time zone used for reporting dates and "last updated" stamps shown to clients and admins.
    'timezone' => 'Africa/Cairo',
];
