import Link from 'next/link';
import { PageHead } from '@/components/PageHead';
import { listNews, CATEGORY_LABEL } from '@/lib/data';
export const metadata = { title: '廣報' };
export default async function NewsList({ searchParams }: { searchParams: Promise<{ category?: string }> }) {
  const { category } = await searchParams;
  const cat = category === 'notice' || category === 'event' ? category : undefined;
  const posts = await listNews(cat);
  const tabs = [{ v: undefined, l: 'すべて' }, { v: 'notice', l: '告知' }, { v: 'event', l: '催し' }] as const;
  return (
    <>
      <PageHead title="廣報" />
      <nav aria-label="種別" className="flex gap-2 px-6 pb-4 md:px-12">
        {tabs.map((t) => (
          <Link key={t.l} href={t.v ? `/news?category=${t.v}` : '/news'} aria-current={cat === t.v ? 'page' : undefined}
            className="min-h-[44px] rounded-md border border-border-input px-4 py-2 aria-[current=page]:bg-accent aria-[current=page]:text-on-accent">{t.l}</Link>
        ))}
      </nav>
      <div className="max-w-2xl px-6 pb-16 md:px-12">
        {posts.length === 0 ? <p className="text-muted">この種別のお知らせはまだありません。</p> : (
          <ul>{posts.map((n) => (
            <li key={n.id} className="flex flex-wrap items-center gap-3 border-b border-border py-3">
              <time dateTime={n.publishedAt} className="text-sm text-muted">{n.publishedAt.replaceAll('-', '.')}</time>
              <span className="rounded-sm bg-surface-raised px-2 text-xs text-accent-text">{CATEGORY_LABEL[n.category]}</span>
              <Link href={`/news/${n.id}`} className="hover:underline">{n.title}</Link>
            </li>))}</ul>)}
      </div>
    </>
  );
}
