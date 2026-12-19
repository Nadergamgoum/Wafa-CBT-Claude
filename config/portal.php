<?php

return [
    /*
    | The corporate client analytics portal (/client) is OFF unless PORTAL_ENABLED=true is set in .env.
    | It is enabled on Stage2 only; Production keeps it off until explicitly approved.
    */
    'enabled' => (bool) env('PORTAL_ENABLED', false),

    // Detail table page sizes and the export ceiling for the Active Members list.
    'members_export_max_rows' => 20000,
];
