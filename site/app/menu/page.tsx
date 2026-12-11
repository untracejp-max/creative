import { PageHead } from '@/components/PageHead';
import { getMenu } from '@/lib/data';
export const metadata = { title: '献立' };
export default async function Menu() {
  const menu = await getMenu();
  return (
    <>
      <PageHead title="献立" lead="【仮】メニューと価格はお店から確認でき次第、差し替えます。" />
      <div className="max-w-2xl px-6 pb-16 md:px-12">
        {menu.length === 0 ? <p className="text-muted">献立は準備中です。</p> : menu.map((c) => (
          <section key={c.id} aria-labelledby={`c-${c.id}`} className="mb-10">
            <h2 id={`c-${c.id}`} className="font-display text-lg font-bold text-accent-text">{c.name}</h2>
            <ul>{c.items.map((i) => (
              <li key={i.id} className="flex items-baseline justify-between gap-4 border-b border-dotted border-border-input py-2">
                <span>{i.name}<span className="block text-sm text-muted">{i.note}</span></span>
                <span className="shrink-0">{i.priceYen === null ? '店頭にてお尋ねください【仮】' : `¥${i.priceYen.toLocaleString('ja-JP')}`}</span>
              </li>))}</ul>
          </section>))}
      </div>
    </>
  );
}
