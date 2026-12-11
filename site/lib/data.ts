// Fake data layer. Same signatures the Supabase version will have (see replica/schema.sql),
// so swapping it in changes no screen code. Everything marked 【仮】 is a placeholder.
import { promises as fs } from 'node:fs';
import path from 'node:path';

export type Shop = {
  name: string; kana: string; tagline: string; concept: string;
  postalCode: string; address: string; phone: string; phoneHref: string;
  hours: { label: string; value: string }[]; closedDays: string;
  bookingUrl: string; mapUrl: string; instagramUrl: string | null;
};
export type NewsPost = { id: string; category: 'notice' | 'event'; title: string; body: string; publishedAt: string };
export type MenuCategory = { id: string; name: string; items: { id: string; name: string; note: string; priceYen: number | null }[] };
export type InquiryInput = { name: string; phone: string; email: string; message: string };

export const CATEGORY_LABEL = { notice: '告知', event: '催し' } as const;

const shop: Shop = {
  name: '霽と褻',
  kana: 'ハレトケ',
  tagline: '【仮】炭火の前で、ふだんと特別のあいだへ。',
  concept: '【仮】ここに、お店の想いと焼肉へのこだわりが入ります。オーナーの言葉に差し替えます。',
  postalCode: '380-0823',
  address: '長野県長野市南千歳1丁目6−2 ワシザワビル 1階 101',
  phone: '026-219-5280',
  phoneHref: 'tel:+81262195280',
  hours: [{ label: '営業時間', value: '17:00〜（【仮】閉店時間は確認中）' }],
  closedDays: '【仮】確認中',
  bookingUrl: 'https://www.tablecheck.com/', // 【仮】本番ではお店の TableCheck ページの URL に差し替える
  mapUrl: 'https://maps.app.goo.gl/bo38d1pdvzCaNcZt8',
  instagramUrl: null,
};

const news: NewsPost[] = [
  { id: '1', category: 'notice', title: '【仮】公式サイトを公開しました', body: '【仮】お知らせの本文が入ります。オーナーから内容をいただいて差し替えます。', publishedAt: '2026-12-11' },
  { id: '2', category: 'event', title: '【仮】冬の限定メニューのご案内', body: '【仮】催しの本文が入ります。', publishedAt: '2026-12-01' },
];

const menu: MenuCategory[] = [
  { id: 'meat', name: '【仮】お肉', items: [
    { id: 'm1', name: '【仮】おすすめ盛り合わせ', note: '【仮】内容は確認中です', priceYen: null },
    { id: 'm2', name: '【仮】タン塩', note: '【仮】', priceYen: null },
  ] },
  { id: 'drink', name: '【仮】お飲み物', items: [{ id: 'd1', name: '【仮】ドリンク各種', note: '【仮】', priceYen: null }] },
];

export async function getShop() { return shop; }
export async function listNews(category?: string) {
  return news.filter((n) => !category || n.category === category).sort((a, b) => b.publishedAt.localeCompare(a.publishedAt));
}
export async function getNews(id: string) { return news.find((n) => n.id === id) ?? null; }
export async function getMenu() { return menu; }

// Writes to .data/inquiries.json (git-ignored). Real version: insert into `inquiries` and send mail.
export async function saveInquiry(input: InquiryInput) {
  const dir = path.join(process.cwd(), '.data');
  await fs.mkdir(dir, { recursive: true });
  const file = path.join(dir, 'inquiries.json');
  let rows: unknown[] = [];
  try { rows = JSON.parse(await fs.readFile(file, 'utf8')); } catch { /* first write */ }
  rows.push({ ...input, privacyConsentedAt: new Date().toISOString(), createdAt: new Date().toISOString() });
  await fs.writeFile(file, JSON.stringify(rows, null, 2));
}
