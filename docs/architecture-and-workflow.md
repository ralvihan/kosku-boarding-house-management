# Architecture and workflow

## Current application

KosKu runs through the Laravel application at the repository root:

- Laravel 13 owns HTTP routes, authentication, authorization, business rules,
  and database access.
- Vue 3 with Inertia owns the browser UI.
- MySQL is the production database. SQLite is supported for disposable local
  development and tests.
- Fortify owns login, registration, password reset, email verification,
  passkeys, and two-factor authentication.
- Laravel storage owns kos photos, profile avatars, payment proofs, promotion
  proofs, and other uploads.

The standalone Go API and standalone Vue SPA have been removed. There is no
second authentication system or second data writer.

## Start locally

```powershell
composer install
npm install
php artisan migrate
composer run dev
```

Open `http://localhost:8000`. Keep `composer run dev` running while developing.

For a new MySQL database:

```bash
mysql -u root -p < docs/sql/schema.sql
```

Do not run `docs/sql/schema.sql` against an existing database. Copy
`.env.example` to `.env`, set `DB_*`, and run migrations.

## Security

- Protected routes use server-side session authentication and CSRF protection.
- API mutations require validation and appropriate authorization.
- Kos-scoped operations verify current `kos_members` membership on every
  request.
- Login, passkey, two-factor, upload, and public endpoints are throttled.
- Platform-admin routes require verified email and 2FA in production.
- Passwords use Laravel hash rules and existing `password_hash` accounts remain
  compatible.
- Upload routes allowlist MIME types and extensions, cap file sizes, generate
  random names, and avoid arbitrary-path downloads.
- Private evidence uses authorization checks and no-store response caching.
- Responses include content type, frame, referrer, permissions, opener, and
  production HSTS security headers.

## Main routes

- `/` — public landing page and kos search.
- `/k/{slug}` — public kos detail.
- `/login`, `/register` — Fortify authentication.
- `/dashboard` — user's kos memberships and applications.
- `/settings/profile`, `/settings/security` — profile and security.
- `/kos/{kosId}/...` — owner, manager, and resident workflows.
- `/admin/kos-requests`, `/admin/kos`, `/admin/promotions` — platform admin.

Legacy bookmark routes `/app`, `/profile`, `/admin`, `/kos/{id}/tenants`,
`/kos/{id}/invoices`, and `/kos/{id}/me` redirect to unified Laravel routes.

## Development checks

```powershell
php artisan test
composer run ci:check
npm run build
```

Every database change must be a reversible Laravel migration. Run migrations
against a disposable database before production deployment. Back up the
database before production migrations and verify rollback or forward-fix steps.
