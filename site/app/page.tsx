import { Button } from '@/components/Button';
import { PhotoSlot } from '@/components/Kari';
import { getShop, listNews, CATEGORY_LABEL } from '@/lib/data';
import Link from 'next/link';

export default async function Home() {
  const shop = await getShop();
  const news = (await listNews()).slice(0, 3);
  return (
    <>
      {/* hero: photo slot + vertical catchphrase. Real photo or video replaces the slot. */}
      <section aria-labelledby="hero" className="relative min-h-[70vh] md:min-h-screen overflow-hidden bg-surface">
        <PhotoSlot label="ヒーロー写真・仮" className="absolute inset-0 border-0" />
        <div className="absolute inset-0" style={{ background: 'linear-gradient(90deg, transparent, rgba(0,0,0,.55))' }} aria-hidden="true" />
        <div className="relative flex min-h-[70vh] md:min-h-screen items-center justify-end px-6 py-12 md:px-16">
          <h1 id="hero" className="tategaki-md font-display text-3xl font-extrabold leading-[1.5] tracking-widest md:text-hero-vertical md:leading-[1.25]">
            <span className="block">【仮】炭火の夜、</span><span className="block">ふだんの先へ。</span>
          </h1>
        </div>
        <div className="absolute bottom-6 left-6 md:left-12 flex gap-3">
          <Button href={shop.bookingUrl} external size="lg">席を予約する</Button>
          <Button href={`tel:+81262195280`} variant="secondary" size="lg">電話する</Button>
        </div>
      </section>

      <section aria-labelledby="concept" className="px-6 py-16 md:px-12 md:py-24">
        <h2 id="concept" className="font-display text-xl font-bold text-accent-text">手前共の噺</h2>
        <p className="mt-4 max-w-prose font-serif leading-loose">{shop.concept}</p>
        <div className="mt-6"><Button href="/about" variant="ghost">お店について</Button></div>
      </section>

      <section aria-labelledby="menu-teaser" className="bg-surface px-6 py-16 md:px-12 md:py-24">
        <h2 id="menu-teaser" className="font-display text-xl font-bold text-accent-text">献立</h2>
        <div className="mt-6 grid gap-6 md:grid-cols-3">
          {['お肉【仮】', 'お飲み物【仮】', 'おすすめ【仮】'].map((t) => (
            <div key={t} className="rounded-lg border border-border bg-surface-raised p-4 shadow-card">
              <PhotoSlot className="aspect-[4/3]" />
              <p className="mt-3 font-display font-bold">{t}</p>
            </div>
          ))}
        </div>
        <div className="mt-6"><Button href="/menu" variant="secondary">献立を見る</Button></div>
      </section>

      <section aria-labelledby="news" className="px-6 py-16 md:px-12 md:py-24">
        <h2 id="news" className="font-display text-xl font-bold text-accent-text">廣報</h2>
        {news.length === 0 ? <p className="mt-4 text-muted">まだお知らせはありません。</p> : (
          <ul className="mt-4">
            {news.map((n) => (
              <li key={n.id} className="flex flex-wrap items-center gap-3 border-b border-border py-3">
                <time dateTime={n.publishedAt} className="text-sm text-muted">{n.publishedAt.replaceAll('-', '.')}</time>
                <span className="rounded-sm bg-surface-raised px-2 text-xs text-accent-text">{CATEGORY_LABEL[n.category]}</span>
                <Link href={`/news/${n.id}`} className="hover:underline">{n.title}</Link>
              </li>
            ))}
          </ul>
        )}
        <div className="mt-6"><Button href="/news" variant="ghost">一覧を見る</Button></div>
      </section>

      <section aria-labelledby="access" className="bg-surface px-6 py-16 md:px-12 md:py-24">
        <h2 id="access" className="font-display text-xl font-bold text-accent-text">所在地</h2>
        <dl className="mt-4 grid max-w-xl grid-cols-[6rem_1fr] gap-y-2">
          <dt className="text-muted">住所</dt><dd>〒{shop.postalCode}<br />{shop.address}</dd>
          <dt className="text-muted">電話</dt><dd><a href={shop.phoneHref} className="underline">{shop.phone}</a></dd>
          {shop.hours.map((h) => (<><dt key={h.label} className="text-muted">{h.label}</dt><dd key={h.label + 'v'}>{h.value}</dd></>))}
          <dt className="text-muted">定休日</dt><dd>{shop.closedDays}</dd>
        </dl>
        <div className="mt-6 flex flex-wrap gap-3">
          <Button href={shop.mapUrl} external variant="secondary">地図を開く</Button>
          <Button href="/contact">お問い合わせ</Button>
        </div>
      </section>
    </>
  );
}
