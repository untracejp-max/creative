import { notFound } from 'next/navigation';
import { Button } from '@/components/Button';
import { PageHead } from '@/components/PageHead';
import { getNews, CATEGORY_LABEL } from '@/lib/data';
export default async function NewsPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  const post = await getNews(id);
  if (!post) notFound();
  return (
    <>
      <PageHead title={post.title} />
      <article className="max-w-2xl px-6 pb-16 md:px-12">
        <p className="text-sm text-muted"><time dateTime={post.publishedAt}>{post.publishedAt.replaceAll('-', '.')}</time>　{CATEGORY_LABEL[post.category]}</p>
        <p className="mt-6 whitespace-pre-wrap font-serif leading-loose">{post.body}</p>
        <div className="mt-10"><Button href="/news" variant="secondary">一覧へ戻る</Button></div>
      </article>
    </>
  );
}
