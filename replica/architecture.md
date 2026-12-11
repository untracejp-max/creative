# Architecture: 霽と褻 -ハレトケ- official site (a rebuild of showkoclub.jp's structure and UX)

Target: one grill restaurant (焼肉店) in 長野市. The reference site is a brochure with a form. There is no app, no payment and no login for visitors. The architecture is kept small on purpose: **a mostly static site with one form and a small editable-content database.**

Inputs: `replica/recon.md`, `replica/features.csv`. Content the owner has not supplied (tagline, concept text, hours detail, menu, photos, logo) is stored as clearly marked placeholders and swapped later without code changes.

## Stack

| layer | choice | why |
| --- | --- | --- |
| web | Next.js (App Router) + TypeScript, static rendering with revalidation | pages are content; fast on mobile; one codebase for pages and the form route |
| styling | Tailwind, tokens from `/replica-design` | vertical text via `writing-mode: vertical-rl`, left sidebar layout as a shared component |
| database | Postgres on Supabase | holds shop info, menu, news, inquiries; free tier is enough |
| auth | Supabase Auth, one owner account, magic link, used only for the owner's editing screen | visitors never log in. If the owner will edit in Supabase Studio or a Notion-like tool at first, skip auth and add it in milestone 4 |
| payments | none | the shop takes bookings on TableCheck, no online payment on the site |
| booking | link out to TableCheck | already in use per the map listing; do not rebuild |
| email | Resend, sending from the shop's own domain (SPF, DKIM, DMARC set) | the reference site warns that mail to carrier addresses bounces. Reply-to is the guest's address |
| spam | Cloudflare Turnstile plus a honeypot field | replaces the original's hidden token |
| files | Supabase Storage (public bucket `site-images`) | photos swapped in by the owner. Optimised through the Next.js image pipeline |
| video | one muted looping MP4/WebM on the hero with a still poster | the reference hero is autoplay video. It is optional here, since no footage exists yet |
| jobs | none at first. Inquiry mail is sent inline and retried by a Vercel Cron every 10 minutes for rows where `mail_sent_at is null` | one small job instead of a queue |
| hosting | Vercel, on the shop's own domain | zero ops |
| maps | Google Maps embed (iframe) on the access block | public embed, no key needed |

Rejected: a headless CMS (extra cost and learning for one owner), a custom booking system (TableCheck exists), Stripe, any realtime.

## Schema

Tables: 6 (`shop`, `menu_categories`, `menu_items`, `images`, `news_posts`, `inquiries`). Full SQL is in `replica/schema.sql`. Access rules: **row level security**. Public may read published rows. Inquiries have no public policy at all: the server route inserts with the service role after the Turnstile check, and only the owner reads them.

Decisions:
- One shop row (`slug = 'main'`) rather than hard-coded text, so address, phone, hours and the TableCheck URL are edited in one place and used by the header, footer, access block and JSON-LD.
- `images.is_placeholder` marks photo slots that still show a placeholder, so the build can list what the owner owes us.
- `menu_items.price_yen` may be null (ask in store). Money is whole yen, tax-included, since yen has no minor unit. A currency column is kept for completeness.
- News `category` is an enum check (告知 / 催し). A published post must have a date.
- No `user_id` on content: there is a single owner, so ownership is "the owner account", enforced by a policy added in milestone 4. Do not add multi-tenancy.
- Foreign keys: categories and items cascade with the shop and category. An image deleted sets the menu item's image to null.

## API

| method path | does | who | input | output | flow |
| --- | --- | --- | --- | --- | --- |
| GET `/` | home: hero, concept, menu teaser, latest 3 news, access | anyone | none | page | F01, F04 |
| GET `/about` | story page | anyone | none | page | F01 |
| GET `/menu` | menu by category, placeholders until supplied | anyone | none | page | F01 |
| GET `/news` | list, `?category=notice\|event` | anyone | query | page | F03 |
| GET `/news/[id]` | one post | anyone | id | page | F03 |
| GET `/contact` | form | anyone | none | page | F02 |
| POST `/contact/confirm` | validates, shows the review step. Server action, no DB write | anyone | name, phone, email, message, consent, Turnstile token | confirm page or field errors | F02 |
| POST `/contact/send` | final send: re-validate, check Turnstile, insert `inquiries`, send mail to the shop plus an auto-reply to the guest | anyone, rate-limited 5 per hour per IP | confirmed payload | thanks page | F02 |
| GET `/thanks` | thank-you | anyone | none | page | F02 |
| GET `/sitemap.xml`, `/robots.txt` | SEO | anyone | none | XML, text | |
| GET `/api/cron/retry-mail` | resend unsent inquiry mail | Vercel Cron only (secret header) | none | count | F02 |
| owner screens `/admin/*` (milestone 4) | edit shop info, menu, news, images; read inquiries | owner | forms | pages | |

Booking is the outbound link `shop.booking_url` (TableCheck), opened in a new tab from the header, hero and footer. There are no TableCheck webhooks and no calendar embed (the reference's 日取り calendar exists for renting a tea room, which this shop does not do).

Webhooks in: none. Webhooks out: none. Resend delivery webhooks (bounce/complaint) are optional and add later if bounces matter.
Jobs: `retry-mail`, every 10 minutes, resends inquiry notifications with `mail_sent_at is null`, stops after 6 tries and marks nothing as sent.

Only official, public services with the owner's own keys (Resend, Turnstile, Supabase). Nothing is taken from the original site's code or endpoints.

## The parts that bite

- **Japanese vertical text.** Vertical writing, kinsoku line breaking, and mixed Latin and digits in vertical lines. Test on real iOS Safari. Provide a horizontal fallback for narrow screens, as the reference does on mobile.
- **Hero video.** Autoplay needs `muted playsinline`. Low-power mode and data-saver block it, so the poster image must look right alone. Keep the file small (under about 3 MB) and do not load it on slow connections.
- **Email deliverability.** Set SPF, DKIM and DMARC on the shop's domain before launch. Mobile-carrier addresses often reject mail, so show a visible note, as the reference does, and send the shop's copy first. Keep inquiries in the DB so none is lost.
- **Spam and abuse.** Turnstile, honeypot, rate limit, length limits (they are database checks too). Never put the shop's email address in client-side HTML.
- **Personal data.** Name, phone and email are personal information under 個人情報保護法. Show a privacy policy, require consent, store `privacy_consented_at`, and agree a deletion routine (for example delete inquiries older than 12 months) with the owner.
- **Time zones.** Store UTC, display `Asia/Tokyo`. Shop hours are text in JST, not timestamps. There is no daylight saving in Japan.
- **Races and idempotency.** The send route can be double-submitted. Use a one-time token in the confirm step to reject the second submit. No booking collisions exist, since booking lives on TableCheck.
- **Placeholders shipping by accident.** Placeholder text and photos must be visibly tagged in dev and blocked from production by the deploy gate in `/replica-deploy` (`is_placeholder` rows and a `【仮】` text marker). Never invent menu items, prices or claims such as awards, ratings or "女性オーナー" copy. The 4.7 map rating is Google's, so do not reuse it as a claim without a source.
- **Rights.** The reference's photos, videos, copy, logo and brand are not reused. Images are the owner's own or licensed.
- **Search.** Name matching on Google needs `Restaurant` JSON-LD from the `shop` row and the same name, address and phone as the Maps listing (NAP consistency). Link the site from the Maps listing, which currently shows no website.
- **Not needed:** realtime, offline, multi-tenancy, file size beyond image limits (cap uploads at 5 MB).

## Build order

1. **Vertical slice.** Sidebar shell, home with placeholder hero/concept, access block, `shop` table seeded, and contact form to inquiry row and email. Screens S01, S08 to S10. Tables `shop`, `inquiries`, `images`. Routes `/`, `/contact`, `/contact/confirm`, `/contact/send`, `/thanks`.
2. **Must-haves** (features.csv): about page (S02), venue page for the one shop with hours and phone (S03 template), menu page with placeholder items, header/footer, access, TableCheck links, privacy policy text, mobile layout, OGP and `Restaurant` JSON-LD. Tables `menu_categories`, `menu_items`. Routes `/about`, `/menu`.
3. **Should-haves:** news list and article with category filter (S06, S07), latest 3 on home, confirm step polish, Turnstile and rate limit, retry-mail cron. Table `news_posts`. Routes `/news`, `/news/[id]`, `/api/cron/retry-mail`.
4. **Owner editing** (`/admin`): login, edit shop info, menu, news, upload photos to replace placeholders, read inquiries. Policies added to `schema.sql`.
5. **Could-haves:** page transitions and scroll animation, hero video, Instagram link or feed, sitemap polish.
6. **Fixes from replica-entrepreneur:** run it on the reference, and on yakiniku shops in Nagano, once the owner's brief exists.

Skipped on purpose (see features.csv `skip`): the reference's photos, videos, brand, building history, the tea-room calendar, and online booking logic.

## Open items (owner's input)

Tagline and concept text, hours by weekday, closed days, menu and prices, photos and logo, Instagram, the domain, who edits the site, whether a news section is wanted, preferred mood (the reference is dark Japanese-style; a yakiniku shop may want a different feel).
