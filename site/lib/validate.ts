import type { InquiryInput } from './data';
export type Errors = Partial<Record<keyof InquiryInput | 'consent', string>>;

export function validateInquiry(v: InquiryInput, consent: boolean): Errors {
  const e: Errors = {};
  if (!v.name.trim()) e.name = 'お名前を入力してください。';
  else if (v.name.length > 100) e.name = 'お名前は100文字以内でお願いします。';
  const digits = v.phone.replace(/[^0-9]/g, '');
  if (!v.phone.trim()) e.phone = '電話番号を入力してください。';
  else if (!/^[0-9+\-() ]+$/.test(v.phone) || digits.length < 9 || digits.length > 15) e.phone = '電話番号の形式をご確認ください。（例：026-000-0000）';
  if (!v.email.trim()) e.email = 'メールアドレスを入力してください。';
  else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.email) || v.email.length > 254) e.email = 'メールアドレスの形式をご確認ください。';
  if (!v.message.trim()) e.message = 'お問い合わせ内容を入力してください。';
  else if (v.message.length > 4000) e.message = 'お問い合わせ内容は4000文字以内でお願いします。';
  if (!consent) e.consent = '個人情報の取り扱いへの同意が必要です。';
  return e;
}
