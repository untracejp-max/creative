import { ContactForm } from '@/components/ContactForm';
import { PageHead } from '@/components/PageHead';
import { getShop } from '@/lib/data';
export const metadata = { title: '尋ね合わせ' };
export default async function Contact() {
  const shop = await getShop();
  return (
    <>
      <PageHead title="尋ね合わせ" lead="ご予約は専用ページから承っています。ご質問・貸切のご相談などは、こちらからどうぞ。" />
      <div className="px-6 pb-16 md:px-12">
        <div role="note" className="mb-8 max-w-xl rounded-md border border-accent bg-surface p-4">
          <p className="font-semibold text-accent-text">お急ぎの場合は</p>
          <p className="mt-1 text-sm">お電話（<a className="underline" href={shop.phoneHref}>{shop.phone}</a>）が確実です。席のご予約は「席を予約する」ボタンから。</p>
        </div>
        <ContactForm />
      </div>
    </>
  );
}
