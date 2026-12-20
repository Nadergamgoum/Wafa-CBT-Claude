<?php

use App\Portal\Offline\ProportionalCapped;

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
    | V4 (approved business rule): monthly proportional split, target service groups, out-of-service members by a
    | verified Deletion Date, annual individual plan limits with redistribution. See App\Portal\Offline\ProportionalCapped.
    | It never applies to months published from a prepared workbook (those already include their Offline addition).
    */
    'offline_strategies' => [
        'proportional_capped' => ProportionalCapped::class,
    ],

    /*
    | Client catalog presets (canonical plans with annual INDIVIDUAL limits in EGP, canonical regions with approved
    | aliases, Offline target service groups). Applied once per client by `php artisan portal:catalog <client> --preset=…`
    | and editable afterwards in Admin. Raw values from the insurer's files are mapped to these in Admin
    | (Portal → Value mappings); only unambiguous names/aliases are approved automatically.
    */
    'catalog_presets' => [
        'kazyon' => [
            'plans' => [
                ['code' => 'A+', 'label' => 'Plan A+', 'limit' => 150000],
                ['code' => 'A', 'label' => 'Plan A', 'limit' => 100000],
                ['code' => 'B+', 'label' => 'Plan B+', 'limit' => 60000],
                ['code' => 'B', 'label' => 'Plan B', 'limit' => 60000],
            ],
            'regions' => [
                ['name' => 'HQ', 'aliases' => ['Head Office', 'Headquarters']],
                ['name' => 'Assiut', 'aliases' => ['Asyut']],
                ['name' => 'Behaira', 'aliases' => ['Behira', 'Beheira', 'Buhaira']],
                ['name' => '10 Ramadan', 'aliases' => ['10th of Ramadan', '10th Ramadan', 'Tenth of Ramadan']],
                ['name' => 'New Giza', 'aliases' => []],
                ['name' => 'Old Giza', 'aliases' => []],
                ['name' => 'Sadat', 'aliases' => ['Sadat City']],
            ],
            'service_groups' => [
                ['name' => 'Surgery / Operations', 'aliases' => ['Surgery', 'Operations', 'Surgical Operations']],
                ['name' => 'Radiology', 'aliases' => ['Radiology', 'Imaging']],
                ['name' => 'Laboratory Tests', 'aliases' => ['Laboratory', 'Lab', 'Lab Tests', 'Laboratory Tests']],
                ['name' => 'Medication / Pharmacy', 'aliases' => ['Prescription Medicine', 'Medication', 'Medicine', 'Pharmacy']],
            ],
            // Claim lines without their own Active-Members match take their verified family's region (only when unique).
            'region_via_family' => true,
        ],
        // Synthetic demonstration catalog (staging demo data only: illustrative limits and regions).
        'demo' => [
            'plans' => [
                ['code' => 'A', 'label' => 'Plan A', 'limit' => 150000],
                ['code' => 'B', 'label' => 'Plan B', 'limit' => 100000],
                ['code' => 'C', 'label' => 'Plan C', 'limit' => 60000],
            ],
            'regions' => [
                ['name' => 'HQ — New Cairo', 'aliases' => []], ['name' => 'Cairo East', 'aliases' => []], ['name' => 'Cairo West', 'aliases' => []],
                ['name' => 'Giza', 'aliases' => []], ['name' => 'Alexandria', 'aliases' => []], ['name' => 'Delta', 'aliases' => []],
                ['name' => 'Canal Zone', 'aliases' => []], ['name' => 'Upper Egypt', 'aliases' => []],
            ],
            'service_groups' => [
                ['name' => 'Surgery / Operations', 'aliases' => ['Surgery', 'Operations', 'Surgical Operations']],
                ['name' => 'Radiology', 'aliases' => ['Radiology', 'Imaging']],
                ['name' => 'Laboratory Tests', 'aliases' => ['Laboratory', 'Lab', 'Lab Tests', 'Laboratory Tests']],
                ['name' => 'Medication / Pharmacy', 'aliases' => ['Prescription Medicine', 'Medication', 'Medicine', 'Pharmacy']],
            ],
            'region_via_family' => true,
        ],
    ],

    // Time zone used for reporting dates and "last updated" stamps shown to clients and admins.
    'timezone' => 'Africa/Cairo',
];
