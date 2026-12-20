// WAFA client portal: Executive dashboard, Consumption analysis, Employees & families, Active members, Service requests.
// Data comes only from the portal's authenticated JSON endpoints (POST + CSRF so that filter values, names and numbers
// never appear in URLs or access logs). Consumption data is view-only: this script has no export for it.
import { cfg } from './portal/core';
import executive from './portal/executive';
import analysis from './portal/analysis';
import members from './portal/members';
import employees from './portal/employees';
import shell from './portal/shell';
import requests from './portal/requests';

shell();
requests();
if (cfg) {
    ({ executive, analysis, zero: analysis, members, employees })[cfg.mode]?.();
}
