# KosKu

![Laravel](https://img.shields.io/badge/Laravel-13-EF3B2D?logo=laravel&logoColor=white)
![Vue.js](https://img.shields.io/badge/Vue.js-3-4FC08D?logo=vuedotjs&logoColor=white)
![MySQL](https://img.shields.io/badge/Database-MySQL-4479A1?logo=mysql&logoColor=white)
![Project status](https://img.shields.io/badge/Status-In_Development-blue)

### A better way to find and manage boarding houses.

KosKu brings boarding house discovery and property operations into one platform. Residents can find a place that fits their needs, while owners and staff manage daily operations with less friction.

## The platform

- **Discover** — Explore listings, compare amenities, read reviews, and find stays near key locations.
- **Manage** — Oversee properties, rooms, residents, tenancy, billing, and payments.
- **Connect** — Share announcements and handle resident requests in one place.
- **Grow** — Promote listings and track engagement with performance insights.

Built for **residents, property owners, management teams, and platform administrators**.

## Technology

**Application:** Laravel 13 · Vue 3 · Inertia · MySQL/SQLite

The Go API and standalone Vue SPA have been removed. All public pages,
authentication, authorization, uploads, billing, chat, notifications,
promotions, tenancy management, and administration now run through
the Laravel application at the repository root.

## Development

```powershell
composer install
npm install
php artisan migrate
composer run dev
```

Open `http://localhost:8000`.

Laravel Fortify owns login, registration, password reset, email verification,
session authentication, passkeys, and two-factor authentication. Protected
API and page requests use Laravel CSRF, session middleware, authorization,
throttling, validation, and role/Kos scoping.

See [docs/architecture-and-workflow.md](docs/architecture-and-workflow.md).

---

KosKu is an ongoing project focused on making boarding house living easier to find and simpler to manage.
