import type { Metadata } from 'next';
import './globals.css';
import { Shell } from '@/components/Shell';
import { getShop } from '@/lib/data';

// 【仮】 content still on the site: keep it out of search engines until the owner's content is in.
export const metadata: Metadata = {
  robots: { index: false, follow: false },
  title: { default: '霽と褻 -ハレトケ- | 長野市の焼肉', template: '%s | 霽と褻 -ハレトケ-' },
  description: '長野市南千歳の焼肉店、霽と褻（ハレトケ）の公式サイト。【仮】',
};

export default async function RootLayout({ children }: { children: React.ReactNode }) {
  const shop = await getShop();
  return (
    <html lang="ja">
      <head>
        {/* Open fonts (SIL OFL). Self-host before launch. */}
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="" />
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+JP:wght@400;600&family=Noto+Serif+JP:wght@400&family=Shippori+Mincho+B1:wght@700;800&display=swap" />
      </head>
      <body>
        <Shell shop={shop}>{children}</Shell>
      </body>
    </html>
  );
}
