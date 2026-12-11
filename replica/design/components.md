# Components: 霽と褻 site

Roles and values come from `tokens.json`. Use roles (`bg-surface text-muted`), never hex. Icons: Lucide (MIT). No icons or illustrations from the reference site. All copy is written fresh. Text marked 【仮】 is a placeholder.

Global rules: real elements (button, a, label, input), visible focus (2px `accent` ring, 2px offset, never removed), touch targets at least 44px, motion off or opacity-only under `prefers-reduced-motion`, `lang="ja"`, body line height 30px.

```
Shell (sidebar + content)
  variants  pc (96px left sidebar), sp (56px top bar + menu button)
  states    default, menu open
  tokens    bg sidebar, border border, text text
  a11y      <header> + <nav aria-label="メイン">, skip link to <main>
  used on   all (S01-S08)

Sidebar nav
  variants  vertical link list (writing-mode vertical-rl) with diamond separators; "メニュー" button at the bottom
  states    default, hover (accent-text), current (aria-current, accent underline), focus-visible
  tokens    text text, font display 700
  a11y      vertical text keeps DOM order; sp variant is a horizontal list in the drawer
  used on   all

Menu overlay (index)
  variants  full-screen, slide or fade
  states    closed, open, closing
  tokens    bg bg at 96% opacity, text text, motion base
  a11y      focus trap, Esc closes, aria-expanded on the button, body scroll locked, returns focus
  used on   all

Hero (split)
  variants  vertical catchphrase over photo (home), split text panel + photo (inner pages)
  states    default, video playing, video blocked (poster only), photo placeholder
  tokens    font hero-vertical, overlay rgba(0,0,0,.45) on photo
  a11y      text is real text, not an image; decorative video aria-hidden, muted, no controls needed but a pause button when it loops longer than 5s
  used on   S01, S03

Photo slot
  variants  16:9, 4:3, full-height (split), 1:1
  states    placeholder (placeholder bg, 「写真・仮」 label, dashed border), filled
  tokens    bg placeholder, text text, radius sm
  a11y      alt required when filled; placeholder is aria-hidden
  used on   S01-S05

Vertical text block
  variants  tategaki (md and up), horizontal (below md)
  states    default
  tokens    font display or serif, line-height 2
  a11y      horizontal fallback on small screens, language set, no letter spacing hacks for reading order
  used on   S01, S02

Venue info table (店舗情報)
  variants  definition list: 店名, 電話, 営業時間, 定休日, 住所, 予約
  states    filled, pending (value shows 「確認中【仮】」)
  tokens    border border, text-muted for labels
  a11y      <dl>; phone is <a href="tel:">; address links to the map
  used on   S03

Button
  variants  primary (accent), secondary (outline), ghost, link
  sizes     md 44px, lg 52px
  states    default, hover (lighter 8%), active, focus-visible, disabled (50%, not-allowed), loading (spinner, label kept)
  tokens    bg accent, text on-accent, radius md, font sans 600
  a11y      <button> or <a>; external link (TableCheck) opens in a new tab with rel noopener and an "外部サイト" label
  used on   S01, S03, S08

Booking CTA
  variants  header, hero, footer, sticky bottom bar on sp
  states    default, hover, focus
  tokens    Button primary lg
  a11y      same as external link Button
  used on   all

Venue / menu card
  variants  image + title + text; menu item row (name, note, price right aligned)
  states    default, hover (lift, border accent), unpublished (hidden), price missing ("店頭にてお尋ねください【仮】")
  tokens    bg surface, border border, shadow card, radius lg
  a11y      the whole card is one link only where it navigates; otherwise plain
  used on   S01, menu page

News row
  variants  date + category tag (告知 / 催し) + title
  states    default, hover, focus
  tokens    border-b border, tag bg surface-raised text accent-text
  a11y      <time datetime>, link is the title
  used on   S01, S06

Category filter (select)
  variants  native <select> styled, or tab buttons
  states    default, focus, changed
  tokens    border-input, bg surface
  a11y      label "種別"; changing it updates the list without losing focus
  used on   S06

Text input / tel / email / textarea
  variants  single, multiline (min 6 rows)
  states    default, hover, focus (accent ring), filled, error (danger border + message), disabled
  tokens    bg surface, border border-input, radius md, text text
  a11y      <label for>, required marked "必須" in text, error linked by aria-describedby, autocomplete name/tel/email, inputmode tel
  used on   S08

Radio group (inquiry type, kept only if the shop offers more than one)
  variants  vertical list
  states    default, checked, focus, error
  tokens    border-input, accent for the dot
  a11y      <fieldset><legend>, arrow-key navigation native
  used on   S08

Consent checkbox + policy box
  variants  scrollable policy (max height 200px, tabindex 0), checkbox below
  states    unchecked, checked, error (must tick)
  tokens    bg surface, border border
  a11y      checkbox label links to the policy; the box is keyboard scrollable
  used on   S08

Notice box (必ずお読みください)
  variants  info (accent border), warning (warning border)
  states    default
  tokens    border accent, bg surface
  a11y      role="note"; not color alone, has a heading
  used on   S08

Confirm table (review step)
  variants  label/value rows, edit and send buttons
  states    default, sending (buttons loading), error (retry message)
  tokens    border border
  a11y      focus moves to the heading on arrival; "戻って直す" returns with values kept
  used on   S09

Thanks panel
  variants  default
  states    default
  a11y      focus on heading, tells the guest a reply may take time and to check spam folders
  used on   S10

Toast / inline message
  variants  success, error
  states    shown, dismissed (auto after 6s for success only)
  tokens    bg surface-raised, border success or danger
  a11y      role="status" for success, role="alert" for error; never the only signal

Access block
  variants  address, transit text, map embed
  states    default, map blocked (shows the address and an external link)
  tokens    bg surface
  a11y      the iframe has a title; the address is also plain text
  used on   S01

Footer
  variants  links (メニュー, お知らせ, お問い合わせ), SNS, address, copyright
  states    default
  tokens    bg sidebar, border-t border
  used on   all
```

Empty and error states to build: empty news ("まだお知らせはありません"), empty category result, form server error, offline note on the form, 404 page, and the hero with video blocked.
