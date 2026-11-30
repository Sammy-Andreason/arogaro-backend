# AroGaro Backend

Laravel backend for AroGaro, a dating app for Bhutan. It contains:

- **Staff panel** (Filament) at `/admin`, used by the AroGaro team for moderation, reports, bans and match weights.
- **App API** at `/api`, used by the Flutter mobile app. Not built yet.

The MVP is matchmaking only. See `docs/mvp-matchmaking.md` in the main AroGaro project.

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan make:filament-user   # create a staff login
php artisan serve                # then open http://localhost:8000/admin
```

## Stack

- Laravel 13, PHP 8.5
- Filament 5 (staff panel)
- SQLite locally; MySQL or PostgreSQL in production (not decided yet)
- Timezone: Asia/Thimphu
