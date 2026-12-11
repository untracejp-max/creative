# Test plan: 霽と褻 site

Target: `site/` (fake data layer). Specs in `site/e2e/`, run with `npx playwright test` (projects: pc 1440x900, sp 390x844). Every test fails on any console error, any 5xx, and (where marked A) on an axe violation. Selectors use roles and labels.
Tested only on our own local build. The original site was not load-tested.

| ID | case | expected | automated |
| --- | --- | --- | --- |
| F01-H1 | open home | name, address, phone link (tel:), booking link opens in a new tab with noopener | yes |
| F01-H2 | open every main page | one h1, no axe violations (A) | yes |
| F01-H3 | menu page | unknown content is marked 【仮】 | yes |
| F01-E1 | unknown URL | 404 page with a way home | yes |
| F01-E2 | all widths | no horizontal scroll on /, /menu, /news, /contact | yes |
| F01-E3 | keyboard | skip link first, then nav reachable | yes |
| F01-E4 | mobile menu | opens, focus trapped, Esc closes and returns focus, overlay opaque | yes (sp) |
| F01-E5 | mobile menu link | navigates and closes the overlay | yes (sp) |
| F02-H1 | inquiry happy path | input, confirm (focus on heading), send, thanks | yes |
| F02-H2 | back from confirm | values kept | yes |
| F02-E1 | empty submit | 5 errors, aria-invalid and aria-describedby set | yes |
| F02-E2 | no consent | blocked with a message | yes |
| F02-E3 | bad phone, bad email | rejected | yes |
| F02-E4 | 4001-char message | rejected | yes |
| F02-E5 | emoji, accents, HTML in input | shown as text, not run | yes |
| F02-E6 | double click on send | one thanks page, no error | yes |
| F02-E7 | refresh on confirm | back to an empty form, no broken page | yes |
| F02-E8 | honeypot filled | accepted silently, not saved | yes (saving not asserted, see to-check) |
| F02-E9 | keyboard only | whole form completable | yes |
| F02-N1 | tampered POST with empty fields | no 5xx | yes |
| F02-A1 | form and confirm step | no axe violations | yes |
| F03-H1 | news list, filter 告知, article, back | works | yes |
| F03-E1 | home news link | opens the article | yes |
| F03-E2 | unknown article id | 404 | yes |
| F03-E3 | junk category in the URL | falls back to all | yes |
| F04-H1 | access block | address, hours, map link (new tab) | yes |
| F04-H2 | footer on every page | address and phone | yes |

Not covered (manual or later):
- Real email delivery, Turnstile, rate limit, database (fake layer today): `/replica-backend`.
- Slow network, offline, two tabs at once, real screen reader, time zones (no time-dependent content yet).
- Safari and iOS rendering of the vertical text.
- Fonts load from Google Fonts in dev; test with the fonts blocked once they are self-hosted.
