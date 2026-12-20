// WAFA client analytics portal (V3): Executive overview, Detailed analysis, Zero-value transactions, Active members.
// Data comes only from the portal's authenticated JSON endpoints (POST + CSRF so that filter values, names and numbers
// never appear in URLs or access logs). Consumption data is view-only: this script has no export for it.
import { cfg } from './portal/core';
import executive from './portal/executive';
import analysis from './portal/analysis';
import members from './portal/members';

if (cfg) {
    ({ executive, analysis, zero: analysis, members })[cfg.mode]?.();
}
