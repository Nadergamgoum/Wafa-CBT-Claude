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
                ['name' => 'HQ', 'aliases' => ['Head Office', 'Headquarters', 'HO']], // HO = HQ confirmed by the client (V5)
                ['name' => 'Assiut', 'aliases' => ['Asyut']],
                ['name' => 'Behaira', 'aliases' => ['Behira', 'Beheira', 'Buhaira']],
                ['name' => '10 Ramadan', 'aliases' => ['10th of Ramadan', '10th Ramadan', 'Tenth of Ramadan']],
                ['name' => 'New Giza', 'aliases' => []],
                ['name' => 'Old Giza', 'aliases' => []],
                ['name' => 'Sadat', 'aliases' => ['Sadat City']],
            ],
            'service_groups' => [
                // "In-Hospital" = hospital procedures and operations (client business meaning, V5).
                ['name' => 'Surgery / Operations', 'aliases' => ['Surgery', 'Operations', 'Surgical Operations', 'In-Hospital']],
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

    /*
    | Readable client-facing labels for the insurer's service (sub-category) values. The source value is never changed;
    | only its display label. "Ambulatory" mixes radiology, laboratory, physiotherapy and other outpatient services, so it
    | is never presented (or allocated) as radiology or laboratory work alone.
    */
    'service_labels' => [
        'In-Hospital' => ['en' => 'In-hospital procedures & operations', 'ar' => 'العمليات والإجراءات داخل المستشفى'],
        'Ambulatory' => ['en' => 'Outpatient services (radiology, labs, physiotherapy & other)', 'ar' => 'الخدمات الخارجية (أشعة وتحاليل وعلاج طبيعي وغيرها)'],
        'Prescription Medicine' => ['en' => 'Medications', 'ar' => 'الأدوية'],
        'Doctors Visit' => ['en' => 'Doctor consultations', 'ar' => 'كشوفات الأطباء'],
        'Dental' => ['en' => 'Dental care', 'ar' => 'طب الأسنان'],
        'Optical' => ['en' => 'Optical care', 'ar' => 'البصريات'],
    ],

    /*
    | Service requests (V5). Types, their client form steps and the statuses each type may use. Per-client overrides
    | (enabled types, required documents) live in portal_clients.service_settings and are edited in Admin.
    */
    'requests' => [
        'max_file_mb' => 10,
        'max_files' => 10,
        // Extension => accepted sniffed MIME types. Executables, scripts, archives and macro-enabled Office files are refused.
        'file_types' => [
            'pdf' => ['application/pdf'],
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'webp' => ['image/webp'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        ],
        // Days after a request is closed before its files may be purged by `portal:requests-retention` (metadata is kept).
        'retention_days' => (int) env('PORTAL_REQUEST_RETENTION_DAYS', 2555),
        // Optional ClamAV daemon socket (unix:///path or tcp://host:port). Shared hosting has none: built-in checks apply.
        'clamav' => env('PORTAL_CLAMAV_SOCKET'),
    ],

    // Time zone used for reporting dates and "last updated" stamps shown to clients and admins.
    'timezone' => 'Africa/Cairo',
];
