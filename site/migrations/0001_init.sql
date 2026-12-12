-- Inquiries from the contact form. Times are UTC ISO strings.
create table inquiries (
  id text primary key,
  name text not null check (length(name) between 1 and 100),
  phone text not null check (length(phone) between 6 and 30),
  email text not null check (length(email) between 5 and 254),
  message text not null check (length(message) between 1 and 4000),
  privacy_consented_at text not null,
  status text not null default 'new' check (status in ('new','replied','spam')),
  mail_sent_at text,
  created_at text not null default (strftime('%Y-%m-%dT%H:%M:%fZ','now'))
);
create index inquiries_created_idx on inquiries (created_at desc);
create index inquiries_status_idx on inquiries (status);
