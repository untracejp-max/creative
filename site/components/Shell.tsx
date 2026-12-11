'use client';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
import { useEffect, useRef, useState } from 'react';
import type { Shop } from '@/lib/data';
import { Button } from './Button';

const NAV = [
  { href: '/about', label: '手前共' },
  { href: '/menu', label: '献立' },
  { href: '/news', label: '廣報' },
  { href: '/contact', label: '尋ね合わせ' },
];

export function Shell({ shop, children }: { shop: Shop; children: React.ReactNode }) {
  const [open, setOpen] = useState(false);
  const pathname = usePathname();
  const btn = useRef<HTMLButtonElement>(null);
  const panel = useRef<HTMLDivElement>(null);

  useEffect(() => { setOpen(false); }, [pathname]);
  useEffect(() => {
    if (!open) return;
    document.body.style.overflow = 'hidden';
    panel.current?.querySelector<HTMLElement>('a,button')?.focus();
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') { setOpen(false); btn.current?.focus(); }
      if (e.key === 'Tab' && panel.current) {
        const f = panel.current.querySelectorAll<HTMLElement>('a,button');
        const first = f[0], last = f[f.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
    };
    document.addEventListener('keydown', onKey);
    return () => { document.body.style.overflow = ''; document.removeEventListener('keydown', onKey); };
  }, [open]);

  const current = (href: string) => (pathname === href || pathname.startsWith(href + '/') ? 'page' : undefined);

  return (
    <div className="md:grid md:grid-cols-[96px_1fr] min-h-screen">
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:bg-accent focus:text-on-accent focus:px-3">本文へ移動</a>

      {/* sidebar (pc) */}
      <header className="hidden md:flex md:sticky md:top-0 md:h-screen flex-col items-center justify-between bg-sidebar border-r border-border py-5">
        <Link href="/" aria-label={`${shop.name} トップへ`} className="grid h-20 w-11 place-items-center border border-border-input font-display text-base font-extrabold tracking-widest"><span className="tategaki">{shop.name}</span></Link>
        <nav aria-label="メイン" className="flex flex-col items-center gap-5">
          {NAV.map((n, i) => (
            <div key={n.href} className="flex flex-col items-center gap-5">
              {i > 0 && <span aria-hidden="true" className="text-xs text-muted">◆</span>}
              <Link href={n.href} aria-current={current(n.href)} className="tategaki font-display text-lg font-bold tracking-widest hover:text-accent-text aria-[current=page]:text-accent-text aria-[current=page]:underline underline-offset-8">{n.label}</Link>
            </div>
          ))}
        </nav>
        <Button href={shop.bookingUrl} external variant="primary" size="md"><span className="tategaki py-2">予約</span></Button>
      </header>

      {/* top bar (sp) */}
      <header className="md:hidden sticky top-0 z-30 flex h-14 items-center justify-between bg-sidebar border-b border-border px-4">
        <Link href="/" className="font-display text-base font-extrabold">{shop.name}</Link>
        <button ref={btn} type="button" aria-expanded={open} aria-controls="menu-panel" onClick={() => setOpen(true)}
          className="min-h-[44px] min-w-[44px] px-3 font-display font-bold">メニュー</button>
      </header>

      {open && (
        <div id="menu-panel" ref={panel} role="dialog" aria-modal="true" aria-label="メニュー"
          style={{ background: "color-mix(in srgb, var(--color-bg) 96%, transparent)" }} className="fixed inset-0 z-40 flex flex-col items-center justify-center gap-6">
          <button type="button" onClick={() => { setOpen(false); btn.current?.focus(); }} className="absolute right-4 top-3 min-h-[44px] px-3 font-display font-bold">閉じる</button>
          <nav aria-label="メイン（メニュー）" className="flex flex-col items-center gap-6">
            <Link href="/" className="font-display text-xl font-bold">トップ</Link>
            {NAV.map((n) => <Link key={n.href} href={n.href} aria-current={current(n.href)} className="font-display text-xl font-bold aria-[current=page]:text-accent-text">{n.label}</Link>)}
          </nav>
          <Button href={shop.bookingUrl} external size="lg">席を予約する</Button>
        </div>
      )}

      <div className="min-w-0 flex flex-col min-h-screen">
        <main id="main" className="flex-1">{children}</main>
        <footer className="border-t border-border bg-sidebar px-6 py-7 text-sm text-muted md:px-12">
          <p className="font-display text-base font-bold text-text">{shop.name} -{shop.kana}-</p>
          <p>〒{shop.postalCode} {shop.address}</p>
          <p><a href={shop.phoneHref} className="underline">{shop.phone}</a></p>
          <p className="mt-3"><small>© {shop.name}. 【仮】</small></p>
        </footer>
      </div>
    </div>
  );
}
