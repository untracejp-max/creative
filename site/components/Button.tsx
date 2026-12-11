import Link from 'next/link';

type Props = { href?: string; external?: boolean; variant?: 'primary' | 'secondary' | 'ghost'; size?: 'md' | 'lg'; children: React.ReactNode } &
  Omit<React.ButtonHTMLAttributes<HTMLButtonElement>, 'children'>;

const base = 'inline-flex items-center justify-center rounded-md font-semibold transition-colors duration-fast disabled:opacity-50 disabled:cursor-not-allowed border';
const variants = {
  primary: 'bg-accent text-on-accent border-transparent hover:brightness-110',
  secondary: 'bg-transparent text-text border-text hover:bg-surface-raised',
  ghost: 'bg-transparent text-accent-text border-transparent hover:underline',
};
const sizes = { md: 'min-h-[44px] px-5', lg: 'min-h-[52px] px-8' };

export function Button({ href, external, variant = 'primary', size = 'md', children, ...rest }: Props) {
  const cls = `${base} ${variants[variant]} ${sizes[size]}`;
  if (href && external) {
    return <a href={href} target="_blank" rel="noopener noreferrer" className={cls}>{children}<span className="sr-only">（外部サイトが新しいタブで開きます）</span></a>;
  }
  if (href) return <Link href={href} className={cls}>{children}</Link>;
  return <button className={cls} {...rest}>{children}</button>;
}
