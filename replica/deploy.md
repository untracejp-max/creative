# Deploy checklist: 霽と褻 -ハレトケ- official site

Date: 2026-12-11  Commit: d47c5a2 (plus this file)  Go from user: **not yet**
Result: **NOT READY TO DEPLOY.** Nothing was deployed, bought or published.

## Preflight (all must pass)

- [x] e2e suite green: 52 passed, 2 skipped (mobile-only tests on desktop width), 0 failed
- [x] no open S1 or S2 bugs (B-001 and B-002 were S4, both fixed)
- [ ] **parity: must-haves not all done: 4 of 15 fully done**, feature score 60.2. Most of the 11 others are partial because content is placeholder (see below)
- [x] rebrand sweep clean (`sweep.py` exit 0). Limits: it checked the original's names and domain only. Colours were not checked because the reference colours were never measured from CSS (our palette is our own)
- [ ] store listing: not applicable (web only)
- [x] production build passes (`next build`, 10 pages)
- [ ] **privacy policy: only a 【仮】 paragraph inside the contact form. No `/privacy` page, no terms page, processors not listed**
- [x] account deletion: not applicable, visitors have no accounts
- [ ] **favicon is ours. Titles are partly 【仮】. No OG image. No real logo**

### Blockers found by the checks

1. **29 placeholder markers (【仮】) in 8 source files** would go live: hero catchphrase, concept text, menu items and prices, hours (only "17:00〜" is known), closed days, news posts, footer, privacy text, page description.
2. **Contact form does not send email.** It writes to a file on the server disk (`site/.data/inquiries.json`). On most hosts that is read-only or wiped on each deploy, so a visitor would see "送信できませんでした" or the message would be lost. The database, mail and Turnstile are not built (`/replica-backend`).
3. **Booking button URL is a placeholder** (`https://www.tablecheck.com/`), not the shop's TableCheck page.
4. **Photos:** every photo is a grey 「写真・仮」 slot. No logo.
5. **No deploy gate** exists yet that blocks a build containing 【仮】. Add one (below) before the first deploy.
6. **Fonts load from Google Fonts at runtime.** Self-host them (OFL licence allows it) to avoid a third-party request and flash of unstyled text.
7. `.env.example` does not exist yet.

## Production (not started)

- [ ] separate production Supabase project, backups on, `schema.sql` run as a migration
- [ ] env vars set in the host (names to define, none of the values go in the repo): `NEXT_PUBLIC_SUPABASE_URL`, `SUPABASE_SERVICE_ROLE_KEY`, `RESEND_API_KEY`, `CONTACT_TO_EMAIL`, `TURNSTILE_SECRET_KEY`, `NEXT_PUBLIC_TURNSTILE_SITE_KEY`, `CRON_SECRET`
- [ ] Stripe: not used
- [ ] OAuth: not used until the owner `/admin` screen exists
- [ ] email sending domain verified with Resend

## Domain (nothing bought)

The owner picks and buys the domain at any registrar. Then, if hosting on Vercel:

| record | name | value |
| --- | --- | --- |
| A | @ | the apex IP shown in Vercel's domain settings |
| CNAME | www | `cname.vercel-dns.com` |
| TXT | as asked | the verification value Vercel shows |
| TXT (SPF), CNAME/TXT (DKIM) | as given by Resend | from the Resend domain page |
| TXT | `_dmarc` | `v=DMARC1; p=none; rua=mailto:<shop email>` then `quarantine` once reports are clean |

- [ ] canonical host chosen (recommend apex) and the other redirects
- [ ] HTTPS valid (automatic on Vercel, check it)

## Watch (to set up with the user)

- [ ] error tracking (Vercel logs or Sentry), uptime check on `/` and `/contact`, alert to the owner's email
- [ ] analytics: a cookie-free one avoids a cookie banner
- [ ] Search: add the site URL to the shop's Google Maps listing (it currently shows no website) and create `Restaurant` JSON-LD with the same name, address and phone as the listing
- [ ] core flow done on the live site, desktop and phone, by the owner

## Add a deploy gate before the first deploy

A check in CI that fails the build if any of these remain: the text 【仮】 in `site/app`, `site/components`, `site/lib`; the placeholder TableCheck URL; a `PhotoSlot` with a placeholder label. Not written yet.

## What I need from the user to unblock (in order)

1. The owner's content: hours and closed days, menu and prices, concept text, photos, logo, Instagram, the real TableCheck URL.
2. A privacy policy the shop approves, and a short terms/disclaimer page if wanted.
3. The domain, and who owns the Vercel, Supabase and Resend accounts. Claude cannot create accounts, buy the domain or paste live keys.
4. A go from the user once the above is done and the preflight passes.
