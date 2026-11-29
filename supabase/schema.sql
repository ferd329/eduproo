create table if not exists public.profiles (
  id uuid primary key references auth.users (id) on delete cascade,
  email text not null unique,
  full_name text not null,
  role text not null default 'estudiante' check (role in ('admin', 'estudiante')),
  status text not null default 'activo' check (status in ('activo', 'inactivo')),
  created_at timestamptz not null default now()
);

create unique index if not exists profiles_one_student_only
  on public.profiles (role)
  where role = 'estudiante';

alter table public.profiles enable row level security;
revoke all on public.profiles from anon, authenticated;
grant select on public.profiles to authenticated;

drop policy if exists profiles_read_own on public.profiles;
create policy profiles_read_own
  on public.profiles
  for select
  to authenticated
  using (id = (select auth.uid()));

create or replace function public.handle_new_edupro_user()
returns trigger
language plpgsql
security definer
set search_path = ''
as $$
begin
  insert into public.profiles (id, email, full_name, role)
  values (
    new.id,
    lower(new.email),
    coalesce(nullif(trim(new.raw_user_meta_data ->> 'name'), ''), split_part(new.email, '@', 1)),
    'estudiante'
  );
  return new;
end;
$$;

drop trigger if exists on_edupro_auth_user_created on auth.users;
create trigger on_edupro_auth_user_created
  after insert on auth.users
  for each row execute procedure public.handle_new_edupro_user();

-- Create the administrator in Supabase Auth first, then promote their profile:
-- update public.profiles set role = 'admin' where email = lower('admin@example.com');
-- Promote the admin before registering the single student account.
