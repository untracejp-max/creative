import { PageHead } from '@/components/PageHead';
import { PhotoSlot } from '@/components/Kari';
import { getShop } from '@/lib/data';
export const metadata = { title: '手前共の噺' };
export default async function About() {
  const shop = await getShop();
  return (
    <>
      <PageHead title="手前共の噺" />
      <div className="grid gap-8 px-6 pb-16 md:grid-cols-2 md:px-12">
        <div className="font-serif leading-loose"><p>{shop.concept}</p><p className="mt-4">【仮】お店の成り立ち、店主の経歴、お肉の仕入れ先、火の入れ方。オーナーから伺った内容を、ここに書きます。</p></div>
        <PhotoSlot className="aspect-[4/3]" label="店内写真・仮" />
      </div>
    </>
  );
}
