# Bugs

| ID | sev | title | status |
| --- | --- | --- | --- |
| B-001 | S4 | favicon returns 404 on every page (console error) | fixed in this commit |
| B-002 | S4 | mobile menu overlay is 96% opaque, page text shows through | fixed in this commit |

## B-001 favicon 404 on every page
Steps: open any page, check the console.
Expected: no errors. Actual: "Failed to load resource: 404" for /favicon.ico. Found because the shared test helper fails on console errors (all tests failed first).
Fix: added `site/app/icon.svg` (own mark, not from the original). The existing console-error check is the regression test.

## B-002 menu overlay shows the page behind it
Steps: 390px width, tap メニュー. Expected: a solid panel. Actual: hero text visible through the overlay (screenshot `replica/clone-screens/menu-overlay-sp.png`, taken before the fix).
Failing test first: F01-E4 asserts the computed background has no alpha.
Fix: `bg-bg` (solid) instead of a 96% mix.

## To check (not reproduced, not bugs yet)
- F02-E8: the honeypot path shows the thanks page, but no test proves the row was not stored. Check when the real data layer exists.
- The fake layer writes to `site/.data/inquiries.json` on disk. On a read-only host (for example some serverless setups) sending would fail with the "送信できませんでした" message. Replaced by the real database in `/replica-backend`.
- Vertical text and the hero overlay on iOS Safari.
- Placeholder markers: no automated check yet that 【仮】 cannot reach production (belongs to `/replica-deploy`).
