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
php artisan migrate:fresh --seed # interests, plus demo members and a demo admin when APP_ENV=local
php artisan serve                # then open http://localhost:8000/admin
```

Staff are `admins` records, separate from app members (`users`). Locally, `migrate:fresh --seed`
creates a demo admin: `admin@arogaro.test` / `password`. To add another staff login, run
`php artisan make:filament-user`; it resolves its model through the panel's `admin` guard, so it creates an `Admin`.

The mobile API lives at `/api/v1` and authenticates with Sanctum bearer tokens (members only; staff get no tokens).
Tokens are deleted when a member is suspended or banned.

## Stack

- Laravel 13, PHP 8.5
- Filament 5 (staff panel)
- SQLite locally; MySQL or PostgreSQL in production (not decided yet)
- Timezone: Asia/Thimphu
