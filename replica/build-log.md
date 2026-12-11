# Build log

Site in `site/` (Next.js 15, Tailwind, fake data layer in `site/lib/data.ts`). Screenshots in `replica/clone-screens/` (reference only, for replica-diff).

| ID | date | status | missing | notes |
| --- | --- | --- | --- | --- |
| shell | 2026-12-11 | done | owner's logo | sidebar (pc), top bar + overlay (sp) with focus trap and Esc |
| S01 home | 2026-12-11 | partial | real hero photo/video, concept text, hours, transit | placeholder content marked 【仮】 |
| S02 about | 2026-12-11 | partial | real text and photo | |
| S05 menu | 2026-12-11 | partial | real menu and prices | prices show "店頭にてお尋ねください【仮】" |
| S06 news | 2026-12-11 | done | real posts | category filter via query |
| S07 news article | 2026-12-11 | done | | 404 page for unknown ids |
| S08 contact | 2026-12-11 | done | Turnstile, rate limit, real mail | validation on client and server, honeypot |
| S09 confirm | 2026-12-11 | done | | one-time token against double submit not yet added |
| S10 thanks | 2026-12-11 | done | | |

Checked: `tsc` and `next build` clean, no console errors, contact flow run end to end (empty, bad phone, confirm, send, thanks). Inquiries go to `site/.data/inquiries.json` (git-ignored).
Not yet: keyboard-only pass on every page, Safari vertical-text check, mobile menu overlay screenshot, S03/S04 (merged into the single-shop home and about pages), real database and email (`/replica-backend`).
Harder than expected: the logo wrapped inside its box, so it is now vertical text.
