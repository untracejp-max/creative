## Parity: 51.4 / 100

features 60.2  (27 counted, must-haves 4 of 15 done)
layout   15.9  (10 screens compared)

Not shippable yet: 11 must-have features are not done.

## By area, weakest first
- social                         0.0  (1 features)
- seo                           25.0  (2 features)
- home                          50.0  (4 features)
- content                       50.0  (1 features)
- venues                        50.0  (5 features)
- contact                       61.1  (7 features)
- navigation                    75.0  (2 features)
- design                        75.0  (2 features)
- news                         100.0  (3 features)

## Missing, in build order
- [must] contact: Email delivery to the club, no  (SPF/DKIM needed; the original warns about carrier mail filters)
- [must] contact: Notice that two venues are not handled by the form, partial  (phone or SNS only; replaced by a "call for urgent" note)
- [must] contact: Privacy policy text and required consent, partial  (policy text is 【仮】)
- [must] content: About / history page, partial  (S02; page built, text is 【仮】)
- [must] home: Access block (address tram car parking), partial  (address, phone, map link; transit and parking unknown)
- [must] home: Concept section with vertical Japanese text, partial  (line-break handling matters; placeholder text, horizontal on mobile)
- [must] home: Home page with full-screen video hero, partial  (autoplay muted; needs a poster fallback; photo slot instead of video; vertical catchphrase is 【仮】)
- [must] home: Venue cards linking to venue pages, partial  (3 venues; menu teaser cards instead (one shop))
- [must] navigation: Footer with venue links and Instagram, partial  (no Instagram yet)
- [must] venues: Hours by weekday / Saturday / Sunday shown per venue, partial  (free text per day type; only 17:00 open known; rest 【仮】)
- [must] venues: Venue page template (overview + info table), partial  (no separate page for a single shop; info table content lives in the home access block and about page)
- [should] venues: Availability calendar on the tea room page (Google Calendar embed), no  (read-only; owner updates via Google Calendar)
- [should] contact: Spam protection (hidden token), partial  (honeypot done; Turnstile and rate limit pending (backend))
- [could] design: Page transitions and scroll animation, no  (not verified)
- [could] seo: Sitemap / feed (/xml/), no  (not read)
- [could] social: Instagram link, no
- [could] venues: Lodging (宿泊処) page, no  (teaser only; page not found)
- [could] seo: OGP and meta tags, partial  (title and description set; OGP image pending)

## Left out on purpose (not scored)
- The original's photos and videos: owned by the venue; use your own
- Cultural property status and history copy: facts about the real building
- Logo and 暖簾 brand: the owner's; rebrand via /replica-brand
- Instagram feed content: not cloneable
- Venue operators' real phone lines and inquiries: belong to the real business

## Yours, not in the original (not scored)
- Online table booking (link out to TableCheck)
- Menus and prices

## Screens
- replica/clone-screens/S01-sp.png           5.7
- replica/clone-screens/S06-sp.png          11.0
- replica/clone-screens/S07-sp.png          12.8
- replica/clone-screens/S07-pc.png          13.1
- replica/clone-screens/S06-pc.png          13.6
- replica/clone-screens/S08-pc.png          14.3
- replica/clone-screens/S02-sp.png          16.2
- replica/clone-screens/S08-sp.png          23.6
- replica/clone-screens/S01-pc.png          24.6
- replica/clone-screens/S02-pc.png          24.6

## How to read these numbers (our notes)

- **The layout score (15.9) is low on purpose.** The target is a different shop with its own colours, copy and photos, a dark palette and one venue instead of three. The score only measures whether information sits in the same places. It is not a goal. The screens compared are home (S01), about (S02), news list and article (S06, S07) and contact (S08). The original's venue pages (S03 to S05) have no clone counterpart, since there is one shop, so they were not compared. The clone's menu page was left out because the original has none.
- **Most "missing" must-haves are partial because of placeholder content, not missing code.** The page, layout and behaviour exist; the text, photos and hours are 【仮】 until the owner supplies them. Real gaps in code: email delivery, Turnstile and rate limit, a single-shop info page, Instagram.
- **Overall 51.4** is the average of features 60.2 and layout 15.9, as the tool computes it. Do not read it as "half a clone". Features are the number that matters: 60.2.

## Behaviour differences

| flow | original does | clone does | fix or keep |
| --- | --- | --- | --- |
| F01 find a venue | one click from home to a venue page (3 venues) | home shows the shop's info directly (0 clicks), menu is one click | keep, fewer clicks |
| F02 contact | form for two of the venues; says the others are phone or SNS only; confirm step; then thanks | one shop, no type choice; confirm and thanks; urgent matters point to the phone; booking goes to TableCheck | keep. Real mail delivery still missing |
| F02 errors | not seen in full | field errors in plain text with focus on the first problem; server re-checks; honeypot | keep |
| F03 news | list, category filter, article | same, plus a clear empty state and a 404 | keep |
| F04 location | access text and transit directions on the home page | address, phone, hours and a map link; transit and parking not yet known | fix when the owner gives directions |
| booking | phone only (not seen online) | outbound link to TableCheck (URL is a placeholder) | keep; set the real URL |
| hero | autoplay video | photo slot, no video yet | build when footage exists |
| accessibility | not measured | axe clean on 7 pages, keyboard flow tested, 390px and 1440px | keep |

## Verdict

**Not shippable.**
- Must-haves: 4 of 15 fully done, 11 partial or missing (see above).
- No open S1 or S2 bugs (2 S4 bugs found and fixed).
- Blockers to ship: real contact email, the owner's real text, hours and photos, the privacy policy text, the TableCheck URL.
- Not yet "better than the original": `/replica-entrepreneur` has not run, and the original's visitor complaints have not been read.

## Top five to build next

1. Real inquiry backend: database insert, Resend mail to the shop plus an auto-reply, Turnstile, rate limit (`/replica-backend`).
2. Owner's content: hours and closed days, menu and prices, concept text, photos, logo, Instagram. Replace every 【仮】.
3. The real TableCheck URL on the booking buttons.
4. Privacy policy text that the shop has approved.
5. A deploy gate that fails if any 【仮】 or placeholder photo is still live (`/replica-deploy`), plus self-hosted fonts and an OGP image.
