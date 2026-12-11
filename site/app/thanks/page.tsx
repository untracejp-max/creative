import { Button } from '@/components/Button';
import { PageHead } from '@/components/PageHead';
export const metadata = { title: '送信しました' };
export default function Thanks() {
  return (
    <>
      <PageHead title="送信しました" />
      <div className="max-w-xl px-6 pb-16 md:px-12">
        <p>お問い合わせを受け付けました。内容を確認のうえ、折り返しご連絡します。</p>
        <p className="mt-3 text-sm text-muted">返信が届かない場合は、迷惑メールフォルダをご確認ください。携帯電話のアドレスでは、ドメイン指定受信の設定が必要なことがあります。お急ぎの場合はお電話ください。</p>
        <div className="mt-8"><Button href="/">トップへ戻る</Button></div>
      </div>
    </>
  );
}
