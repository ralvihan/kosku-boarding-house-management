<div align="center">
  <img src="public/favicon.svg" alt="KosKu logo" width="120" />
  <h1>KosKu</h1>
  <p><strong>Find a boarding house and manage your rental in one place.</strong></p>
</div>

## About

KosKu is a web app for finding *kos* (boarding houses) and managing the rental from start to finish. It connects people looking for a room with owners and managers, and keeps rooms, residents, bills, and communication in one system.

KosKu does not rent out rooms itself. The rental is between the owner and the resident, and KosKu helps record and manage it.

## Features

- **Discovery**: search and filter boarding houses, with prices, facilities, rules, location, photos, and reviews.
- **Rooms and residents**: room types, room status, resident invites, rental extensions, and room transfers.
- **Billing**: invoices, payment proof uploads, partial payments, payment relief requests, receipts, and due date reminders.
- **Communication**: announcements, chat, notifications, reviews, and reports.
- **Promotion**: paid promotion packages with views and click statistics.
- **Administration**: boarding house approval, appeals, and promotion review.
- **Security**: email verification, two-factor authentication, and passkeys.

## Roles

| Role | What they do |
| --- | --- |
| User | Browse boarding houses or register a new one |
| Resident | View bills, pay, and send requests |
| Owner | Manage the boarding house, rooms, members, and promotions |
| Manager | Help the owner run daily operations |
| Administrator | Review registrations, appeals, and promotions |

## Tech stack

Laravel 13, Inertia.js, Vue 3, TypeScript, Tailwind CSS 4, and Leaflet.

## Getting started

Requirements: PHP 8.3+, Composer, Node.js, and a database.

```bash
git clone https://github.com/ralvihan/kosku-boarding-house-management.git
cd kosku-boarding-house-management
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Set your database in `.env`, then run:

```bash
php artisan migrate --seed
php artisan serve
```

In a second terminal:

```bash
npm run dev
```
