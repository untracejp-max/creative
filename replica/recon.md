# Recon map: 商工クラブ (showkoclub.jp) (Web)

Scope: the whole public site. It is small: brochure, 3 venue pages, news, one contact form. There is no app, login or booking.
For: the user's own shop 霽と褻（ハレトケ）. The site structure and UX of 商工クラブ are the reference; the clone uses the shop's own content and brand.

Target shop (public Google Maps listing, read 2026-12-11):
- Category: 焼肉店. Rating 4.7. Listed as women-owned (女性オーナー).
- Address: 〒380-0823 長野県長野市南千歳1丁目6−2 ワシザワビル 1階 101
- Phone: +81 26-219-5280
- Booking: "席を予約する" links to TableCheck (tablecheck.com). So the shop takes online bookings, unlike 商工クラブ.
- Hours: only "opens 17:00" was visible. Weekly hours, closed days, menu and prices are not seen.
- Website: none registered on the listing, so this would be the shop's first official site.
- Still needed from the owner: hours and closed days, menu, concept copy, photos, logo, mood, Instagram or other SNS.
Date: 2026-12-11

Method: public HTML text and form structure only, read at human pace (about 9 pages). No JS bundles read, no API calls logged, no login. Reference screenshots are in `replica/screens/` (see Gaps).

## Sources

| # | source | URL | notes |
| --- | --- | --- | --- |
| 1 | home | https://showkoclub.jp/ | concept, venue cards, latest 3 news, access |
| 2 | about | https://showkoclub.jp/about/ | history of the 料理谷 house |
| 3 | venue: 古町 千 | https://showkoclub.jp/gourmet/sen/ | yakitori counter, hours, phone |
| 4 | venue: .know | https://showkoclub.jp/gourmet/know/ | innovative fusion, hours, phone |
| 5 | venue: 妙味庵 | https://showkoclub.jp/gourmet/myomian/ | tea room for hire, usage notes |
| 6 | news list | https://showkoclub.jp/news/ | category filter (告知 / 催し) |
| 7 | news article | https://showkoclub.jp/news/131/ | example article |
| 8 | contact | https://showkoclub.jp/contact/ | form with privacy policy |
| 9 | Instagram | https://www.instagram.com/showkoclub/ | linked only, not read |

Not found: help center, pricing, changelog, app store listing. Not applicable to a brochure site.
Linked but with no page found: 宿泊処 (二階の宿「料理谷邸 葛籠」) is only a "ページを見る" teaser on the home page. `/gourmet/sekigashi` and `/xml/` also appear, not read (`/xml/` is probably a sitemap or feed).

## Core loop

A visitor lands on the atmospheric home page, reads the concept, picks a venue, and either phones the venue or sends an inquiry form. The site sells the mood and the visit. It takes no bookings or payments.

## Screens

| ID | screen | route / how to reach | purpose | key components | states seen |
| --- | --- | --- | --- | --- | --- |
| S01 | Home | `/` | concept, entry to every venue, latest news, access | full-screen video hero (mv.mp4), index/menu overlay, concept block with video objects, venue cards x3 (千, .know, 妙味庵), 料理谷庭園 text block, 宿泊処 teaser, news strip (latest 3), access block (address, tram, car, parking), footer | filled. Loading and mobile not recorded. |
| S02 | About 手前共 | `/about/` | history of the 料理谷 house and the 2021 reopening | long vertical Japanese text, hero image | filled |
| S03 | Venue 古町 千 | `/gourmet/sen/` | yakitori counter | title, tagline, overview, info table (name, phone, hours by weekday/Sat/Sun, closed days, Instagram), sibling-venue list | filled |
| S04 | Venue .know | `/gourmet/know/` | innovative fusion | same template as S03 | filled |
| S05 | Venue 妙味庵 | `/gourmet/myomian/` | tea room for hire | same template, plus usage-guide table (equipment, paid options), an inquiry button, and an embedded Google Calendar "日取り" (month view, week starts Monday, Asia/Tokyo, prev/next navigation, no title or tabs, Japanese-holiday calendar overlaid; read-only, no booking) | filled |
| S06 | News list 廣報 | `/news/` | all posts | category select (all / 告知 / 催し), post rows (date, category, title, "ページを見る") | filled. Empty filter result not recorded. |
| S07 | News article | `/news/{id}/` (e.g. 131) | one post | date, category, title, body, "一覧へ戻る" | filled |
| S08 | Contact 尋ね合わせ | `/contact/` | inquiry to 商工クラブ or 妙味庵 | notice (千 and .know are NOT handled here), radio type, name, phone, email, comment, privacy-policy text and consent checkbox, confirm button | form (empty). Validation error, confirm and thanks steps not seen; they are inferred from `action="./?mode=check"`. |
| S09 | Contact confirm | `/contact/?mode=check` | review before send | inferred, not seen | guess |
| S10 | Contact thanks | after send | thank-you | inferred, not seen | guess |
| S11 | 宿泊処 page | linked from the home page, URL not found | lodging teaser | not seen | not recorded |

Fixed on every page: header with logo and index menu, footer with the venue links, 廣報, 尋ね合わせ and Instagram.

## Flows

```
F01 Visitor learns the concept and picks a venue
    S01 -> S03 | S04 | S05
    happy path clicks: 1 (home card to venue)
    edge: mobile menu, video autoplay blocked, slow connection

F02 Visitor contacts 商工クラブ or 妙味庵
    S05 (or footer) -> S08 -> S09 -> S10
    happy path clicks: 3 to the form (venue page, form, confirm), then send
    edge: privacy not ticked, bad email (the page warns that carrier mail can bounce), 千 and .know are redirected to phone or SNS

F03 Visitor reads the news
    S01 news strip or footer -> S06 -> (filter 告知 / 催し) -> S07 -> back to S06
    happy path clicks: 2
    edge: no posts in a category

F04 Visitor finds the location
    S01 access block (address, tram lines, car, parking)
    happy path clicks: 0 (scroll)
```

Number to beat for any visit: venue info in 1 click, inquiry in 3.

## Components

| component | variants | states | used on |
| --- | --- | --- | --- |
| Header + index menu overlay | closed, open | default, open | all |
| Footer nav | | default | all |
| Video hero / video objects | mv, concept, obj1, obj2 | autoplay, poster fallback (guess) | S01 |
| Venue card | 3 venues | default, hover (guess) | S01 |
| Venue info table | with or without usage guide | filled | S03-S05 |
| Sibling-venue list | | default | S03-S05 |
| News row | category tag 告知 / 催し | default | S01, S06 |
| Category select | all / 告知 / 催し | default, changed | S06 |
| Text input, tel, email, textarea | | default, focus, error (guess) | S08 |
| Radio group (inquiry type) | | default, selected | S08 |
| Consent checkbox + scrollable policy text | | unchecked, checked | S08 |
| Primary button | "入力内容を確認する" | default, disabled (guess) | S08 |
| Embedded Google Calendar (iframe, read-only availability) | month view | default; events were not visible in our capture | S05 |
| Vertical Japanese text block | | | S01, S02 |

Typography is Japanese and period-flavoured (traditional kanji such as 廣報 and 尋ね合わせ, tategaki-style line breaks). The site's CSS was not read.

## Inferred data model

```
Venue       id, slug (sen | know | myomian), name, tagline, overview,
            phone (nullable), hours (text per day type), closed_days,
            instagram_url, accepts_form_inquiries (bool), sort_order
            evidence: S03, S04, S05 info tables, S08 notice
            confidence: high

NewsPost    id, published_at, category (告知 | 催し), title, body
            evidence: S06, S07 (ids 96, 131, 142 seen in links)
            confidence: high (the body is probably rich text)

Inquiry     id, type (club | myomian), name, phone, email, comment,
            privacy_consented (bool), created_at
            evidence: S08 form fields name=c_type/c_name/c_phone/c_email/c_comment/c_privacy
            confidence: high (fields), medium (stored vs email only)

PageContent id, slug, body (about, concept, access)
            evidence: S01, S02
            confidence: guess (may be static HTML)
```

Relationships: Venue is displayed on S01 and S03-S05. NewsPost has no author or venue link seen. Inquiry is delivered by email to the club (probably not stored). A hidden `token` field suggests CSRF or double-submit protection.

## Feature matrix

See `features.csv`. Must: 15, should: 6, could: 5, skip: 7.

## Out of scope (cannot or should not be cloned)

- Photography, video (mv.mp4, concept videos) and the copy. They belong to the owner, so the clone needs its own.
- The building, its history, the 料理谷 name and the 国登録有形文化財 status.
- The brand, logo, 暖簾 design and the venue operators' content (千, .know, 妙味庵).
- Their Instagram feed and followers.
- The real venues' menus, bookings and phone lines. The original takes no online bookings, so there is nothing to clone.

## Size

Screens 8 seen (+3 inferred), flows 4, entities 3-4. Hard parts: (1) the autoplay video hero and its mobile and performance behaviour, (2) vertical-text typography in Japanese with good line breaking, (3) the inquiry form with confirm step, spam protection and reliable email delivery (the original warns about carrier mail filtering). Size: **S** (a weekend). Add one more weekend if a news CMS is wanted.

## Gaps

- Reference screenshots (PC 1440x900 and mobile 390x844, above the fold) are in `replica/screens/` as S01-S08 `-pc` / `-sp`. They are reference only, git-ignored and never shipped.
- Screenshots were retaken with the web fonts and jsdelivr allowed, so type matches the live site. Google Tag Manager stays blocked (analytics only).
- Venue pages (S03-S05) on PC: a split screen with the venue logo, tagline and vertical in-page anchors (概要 / 店舗情報) on a textured white panel on the left, a full-height interior photo on the right, and a scroll indicator at the bottom.
- Seen in the screenshots: on PC a dark navy vertical sidebar on the left (logo at the top, vertical-text links 手前共 / 料理屋連中 / 廣報, 索引 at the bottom) and a hero with the vertical catchphrase 「清く、正しく、謎めかしく」 over a dark lantern photo. Contact (mobile): white page, bowler-hat gentleman logo, bold display heading, serif body text and a red-outlined notice box. These add detail to S01 and S08 above.
- CSS and design tokens were not read. `/replica-design` should work from the screenshots.
- The embedded calendar frame rendered (S05-calendar-pc/sp.png) but its event data comes from a Google API host that stays blocked, so which dates are marked is unseen. Clone it as a Google Calendar embed, or as a simple own-data availability calendar.
- Hover states, S09, S10, S11 and the form validation errors were not seen.
- No terms-of-use page was found. Public reading only, no account, so no terms conflict.
