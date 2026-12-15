# M11.4F F-03 Administrator Overflow Analysis

- **Historical Root Cause Confirmed:** On `feature/patient` (`c639622`), `public/assets/css/admin_dashboard.css` defined `.ad-grid { grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); }`, `.ad-filters { ... minmax(170px, 1fr) }`, and `.ad-stats { ... minmax(190px, 1fr) }` without `min(100%, ...)` clamping. At narrow/tablet widths where the container inner width is below `340px` (or grid items lack `min-width: 0`), `minmax(340px, 1fr)` forces horizontal document overflow.
- **Current Integrated Review Source:** Already includes the M11.4D (`2cc7a4f`) clamp (`minmax(min(100%, 340px), 1fr)` and `.ad-grid > * { min-width: 0; }`) plus `.ui-table-wrap` (`overflow-x: auto; min-width: 0;`) in `public/assets/css/layout.css`.
- **Populated Six-Width Chromium Measurements (`/admin/index.php?view=appointments` with injected long unbreakable names/codes/services):**
  - `1920px`: `scrollWidth=1920`, `clientWidth=1920`, `overflow=false`, `firstOverflow=null`
  - `1440px`: `scrollWidth=1440`, `clientWidth=1440`, `overflow=false`, `firstOverflow=null`
  - `1024px`: `scrollWidth=1024`, `clientWidth=1024`, `overflow=false`, `firstOverflow=null`
  - `768px`: `scrollWidth=768`, `clientWidth=768`, `overflow=false`, `firstOverflow=null`
  - `390px`: `scrollWidth=390`, `clientWidth=390`, `overflow=false`, `firstOverflow=null`
  - `360px`: `scrollWidth=360`, `clientWidth=360`, `overflow=false`, `firstOverflow=null`
- **Decision:** Because the overflow does not reproduce in the integrated review source, no speculative CSS modification was introduced.
