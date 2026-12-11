import { Button } from '@/components/Button';
export default function NotFound() {
  return (<div className="px-6 py-24 md:px-12"><h1 className="font-display text-xl font-bold">ページが見つかりません</h1><p className="mt-3 text-muted">お探しのページは移動したか、存在しません。</p><div className="mt-6"><Button href="/">トップへ戻る</Button></div></div>);
}
