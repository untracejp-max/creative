'use server';
import { redirect } from 'next/navigation';
import { saveInquiry, type InquiryInput } from '@/lib/data';
import { validateInquiry, type Errors } from '@/lib/validate';

export type SendState = { errors?: Errors; failed?: boolean };

// Re-validates on the server (never trust the confirm step), then saves and redirects.
// Real version: Turnstile check, rate limit, DB insert, Resend mail to the shop and an auto-reply.
export async function sendInquiry(_prev: SendState, form: FormData): Promise<SendState> {
  if (String(form.get('website') ?? '') !== '') redirect('/thanks'); // honeypot: pretend success
  const v: InquiryInput = {
    name: String(form.get('name') ?? ''), phone: String(form.get('phone') ?? ''),
    email: String(form.get('email') ?? ''), message: String(form.get('message') ?? ''),
  };
  const errors = validateInquiry(v, form.get('consent') === 'on');
  if (Object.keys(errors).length) return { errors };
  try { await saveInquiry(v); } catch { return { failed: true }; }
  redirect('/thanks');
}
