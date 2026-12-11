'use client';
import { useActionState, useEffect, useRef, useState } from 'react';
import { sendInquiry, type SendState } from '@/app/contact/actions';
import { validateInquiry, type Errors } from '@/lib/validate';
import { Button } from './Button';

type Values = { name: string; phone: string; email: string; message: string };
const EMPTY: Values = { name: '', phone: '', email: '', message: '' };
const LABELS: Record<keyof Values, string> = { name: 'お名前', phone: '電話番号', email: 'メールアドレス', message: 'お問い合わせ内容' };

const field = 'w-full rounded-md border bg-surface px-3 py-2.5 text-text placeholder:text-muted focus-visible:outline-accent';

export function ContactForm() {
  const [step, setStep] = useState<'input' | 'confirm'>('input');
  const [v, setV] = useState<Values>(EMPTY);
  const [consent, setConsent] = useState(false);
  const [errors, setErrors] = useState<Errors>({});
  const [state, action, pending] = useActionState<SendState, FormData>(sendInquiry, {});
  const heading = useRef<HTMLHeadingElement>(null);
  const summary = useRef<HTMLDivElement>(null);

  useEffect(() => { if (step === 'confirm') heading.current?.focus(); }, [step]);
  useEffect(() => { if (state.errors) { setErrors(state.errors); setStep('input'); } }, [state]);
  useEffect(() => { if (Object.keys(errors).length) summary.current?.focus(); }, [errors]);

  const set = (k: keyof Values) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => setV({ ...v, [k]: e.target.value });

  function toConfirm(e: React.FormEvent) {
    e.preventDefault();
    const er = validateInquiry(v, consent);
    setErrors(er);
    if (Object.keys(er).length === 0) setStep('confirm');
  }

  const input = (k: 'name' | 'phone' | 'email', type: string, extra: object = {}) => (
    <div>
      <label htmlFor={k} className="block font-semibold">{LABELS[k]}<span className="ml-2 text-sm font-normal text-accent-text">必須</span></label>
      <input id={k} name={k} type={type} value={v[k]} onChange={set(k)} required aria-invalid={!!errors[k]} aria-describedby={errors[k] ? `${k}-err` : undefined}
        className={`${field} ${errors[k] ? 'border-danger' : 'border-border-input'}`} {...extra} />
      {errors[k] && <p id={`${k}-err`} className="mt-1 text-sm text-danger">{errors[k]}</p>}
    </div>
  );

  if (step === 'confirm') {
    return (
      <form action={action} className="max-w-xl space-y-6">
        <h2 ref={heading} tabIndex={-1} className="font-display text-lg font-bold outline-none">内容のご確認</h2>
        <dl className="divide-y divide-border border-y border-border">
          {(Object.keys(LABELS) as (keyof Values)[]).map((k) => (
            <div key={k} className="grid grid-cols-[8rem_1fr] gap-3 py-3"><dt className="text-muted">{LABELS[k]}</dt><dd className="whitespace-pre-wrap break-words">{v[k]}</dd></div>
          ))}
        </dl>
        {(Object.keys(v) as (keyof Values)[]).map((k) => <input key={k} type="hidden" name={k} value={v[k]} />)}
        <input type="hidden" name="consent" value="on" />
        <input type="text" name="website" tabIndex={-1} autoComplete="off" aria-hidden="true" className="hidden" />
        {state.failed && <p role="alert" className="text-danger">送信できませんでした。時間をおいて、もう一度お試しください。お急ぎの場合はお電話ください。</p>}
        <div className="flex flex-wrap gap-3">
          <Button type="button" variant="secondary" onClick={() => setStep('input')} disabled={pending}>戻って直す</Button>
          <Button type="submit" disabled={pending}>{pending ? '送信中…' : 'この内容で送信する'}</Button>
        </div>
      </form>
    );
  }

  const errKeys = Object.keys(errors);
  return (
    <form onSubmit={toConfirm} noValidate className="max-w-xl space-y-6">
      {errKeys.length > 0 && (
        <div ref={summary} tabIndex={-1} role="alert" className="rounded-md border border-danger p-3 text-danger outline-none">入力内容をご確認ください（{errKeys.length}件）。</div>
      )}
      {input('name', 'text', { autoComplete: 'name', maxLength: 100, placeholder: '例）山田 太郎' })}
      {input('phone', 'tel', { autoComplete: 'tel', inputMode: 'tel', placeholder: '例）026-000-0000' })}
      {input('email', 'email', { autoComplete: 'email', maxLength: 254, placeholder: '例）name@example.jp' })}
      <p className="text-sm text-muted">携帯電話のメールアドレスをお使いの場合、迷惑メールの設定でこちらからの返信が届かないことがあります。ご確認ください。</p>
      <div>
        <label htmlFor="message" className="block font-semibold">{LABELS.message}<span className="ml-2 text-sm font-normal text-accent-text">必須</span></label>
        <textarea id="message" name="message" rows={6} value={v.message} onChange={set('message')} required maxLength={4000} aria-invalid={!!errors.message} aria-describedby={errors.message ? 'message-err' : undefined}
          className={`${field} ${errors.message ? 'border-danger' : 'border-border-input'}`} />
        {errors.message && <p id="message-err" className="mt-1 text-sm text-danger">{errors.message}</p>}
      </div>
      <fieldset className="space-y-3">
        <legend className="font-semibold">個人情報の取り扱い</legend>
        <div tabIndex={0} role="region" aria-label="個人情報の取り扱い（スクロールできます）" className="max-h-48 overflow-y-auto rounded-md border border-border bg-surface p-3 text-sm text-muted">
          <p>【仮】いただいた氏名・電話番号・メールアドレス・お問い合わせ内容は、ご質問への回答と必要なご連絡のためだけに使います。法令に基づく場合を除き、ご本人の同意なく第三者に提供しません。保存期間は【仮：12か月】です。正式な文面は店舗で確認のうえ差し替えます。</p>
        </div>
        <label className="flex items-start gap-3"><input type="checkbox" name="consent" checked={consent} onChange={(e) => setConsent(e.target.checked)} aria-invalid={!!errors.consent} aria-describedby={errors.consent ? 'consent-err' : undefined} className="mt-2 size-5 accent-[var(--color-accent)]" />上記の取り扱いに同意します</label>
        {errors.consent && <p id="consent-err" className="text-sm text-danger">{errors.consent}</p>}
      </fieldset>
      <Button type="submit" size="lg">入力内容を確認する</Button>
    </form>
  );
}
