-- 霽と褻 official site. Postgres (Supabase). Times are timestamptz in UTC.
-- Access rules: row level security. Public may read published rows only.
-- The only public write is an inquiry insert, and it goes through a server
-- route with the service role, so no anonymous insert policy exists.

create table shop (
  id uuid primary key default gen_random_uuid(),
  slug text not null unique default 'main',
  name text not null,                      -- 霽と褻 -ハレトケ-
  tagline text,                            -- placeholder until the owner supplies it
  concept_body text,                       -- placeholder
  postal_code text not null,
  address text not null,
  phone text not null,
  booking_url text,                        -- TableCheck link
  instagram_url text,
  hours jsonb not null default '[]',       -- [{"label":"毎日","open":"17:00","close":null,"note":"仮"}]
  closed_days text,                        -- free text, pending
  map_embed_url text,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);

create table menu_categories (
  id uuid primary key default gen_random_uuid(),
  shop_id uuid not null references shop(id) on delete cascade,
  name text not null,
  sort_order int not null default 0,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on menu_categories (shop_id, sort_order);

create table menu_items (
  id uuid primary key default gen_random_uuid(),
  category_id uuid not null references menu_categories(id) on delete cascade,
  name text not null,
  description text,
  price_yen integer check (price_yen is null or price_yen >= 0), -- tax-included yen, null = ask in store
  currency text not null default 'JPY',
  image_id uuid,
  is_published boolean not null default false,
  sort_order int not null default 0,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index on menu_items (category_id, sort_order);

create table images (
  id uuid primary key default gen_random_uuid(),
  storage_path text,                       -- null = placeholder slot
  alt text not null default '',
  slot text,                               -- e.g. hero, concept, interior_1
  is_placeholder boolean not null default true,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create unique index on images (slot) where slot is not null;
alter table menu_items add constraint menu_items_image_fk
  foreign key (image_id) references images(id) on delete set null;
create index on menu_items (image_id);

create table news_posts (
  id uuid primary key default gen_random_uuid(),
  shop_id uuid not null references shop(id) on delete cascade,
  category text not null check (category in ('notice','event')),  -- 告知 / 催し
  title text not null,
  body text not null,
  published_at timestamptz,
  status text not null default 'draft' check (status in ('draft','published')),
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now(),
  constraint published_has_date check (status <> 'published' or published_at is not null)
);
create index on news_posts (shop_id, status, published_at desc);

create table inquiries (
  id uuid primary key default gen_random_uuid(),
  shop_id uuid not null references shop(id) on delete cascade,
  name text not null check (char_length(name) between 1 and 100),
  phone text not null check (char_length(phone) between 6 and 30),
  email text not null check (char_length(email) between 5 and 254),
  message text not null check (char_length(message) between 1 and 4000),
  privacy_consented_at timestamptz not null,
  status text not null default 'new' check (status in ('new','replied','spam')),
  mail_sent_at timestamptz,                -- null = notification not delivered yet, retry
  created_at timestamptz not null default now()
);
create index on inquiries (shop_id, created_at desc);
create index on inquiries (status);

-- RLS
alter table shop enable row level security;
alter table menu_categories enable row level security;
alter table menu_items enable row level security;
alter table images enable row level security;
alter table news_posts enable row level security;
alter table inquiries enable row level security;

create policy public_read_shop on shop for select using (true);
create policy public_read_menu_categories on menu_categories for select using (true);
create policy public_read_menu_items on menu_items for select using (is_published);
create policy public_read_images on images for select using (true);
create policy public_read_news on news_posts for select using (status = 'published' and published_at <= now());
-- inquiries: no public policy. Reads and writes use the service role or the owner's login only.
-- Owner writes: add policies for the single owner user once auth is turned on (see architecture.md).
