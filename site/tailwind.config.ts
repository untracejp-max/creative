import type { Config } from 'tailwindcss';

// Components use roles (bg-surface text-muted), never raw hex.
const config: Config = {
  content: ['./app/**/*.{ts,tsx}', './components/**/*.{ts,tsx}'],
  theme: {
    extend: {
      colors: {
        bg: 'var(--color-bg)',
        surface: 'var(--color-surface)',
        'surface-raised': 'var(--color-surface-raised)',
        sidebar: 'var(--color-sidebar)',
        border: 'var(--color-border)',
        'border-input': 'var(--color-border-input)',
        text: 'var(--color-text)',
        muted: 'var(--color-text-muted)',
        accent: 'var(--color-accent)',
        'on-accent': 'var(--color-on-accent)',
        'accent-text': 'var(--color-accent-text)',
        paper: 'var(--color-paper)',
        'on-paper': 'var(--color-on-paper)',
        'on-paper-muted': 'var(--color-on-paper-muted)',
        danger: 'var(--color-danger)',
        success: 'var(--color-success)',
        warning: 'var(--color-warning)',
        placeholder: 'var(--color-placeholder)',
      },
      fontFamily: {
        display: 'var(--font-display)',
        serif: 'var(--font-serif)',
        sans: 'var(--font-sans)',
      },
      fontSize: {
        xs: ['12px', '20px'], sm: ['14px', '24px'], base: ['16px', '30px'],
        lg: ['20px', '34px'], xl: ['28px', '40px'], display: ['48px', '60px'],
        'hero-vertical': ['72px', '88px'],
      },
      spacing: { 0: '0', 1: '4px', 2: '8px', 3: '12px', 4: '16px', 5: '24px', 6: '32px', 7: '48px', 8: '64px', 9: '96px' },
      borderRadius: { sm: '2px', md: '4px', lg: '8px' },
      boxShadow: { card: 'var(--shadow-card)', pop: 'var(--shadow-pop)' },
      transitionDuration: { fast: '120ms', base: '240ms', slow: '600ms' },
      screens: { sm: '640px', md: '960px', lg: '1280px' },
      width: { sidebar: '96px' },
      maxWidth: { content: '1120px' },
    },
  },
};
export default config;
