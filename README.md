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

## API (v1)

Send `Authorization: Bearer <token>` on authenticated routes. v1 accepts +975 (Bhutan) phone numbers only.

| Method | Path | Notes |
| --- | --- | --- |
| POST | `/api/v1/auth/otp/request` | Send a sign-in code to `phone`. |
| POST | `/api/v1/auth/otp/verify` | `phone`, `code`, optional `device_name`. Returns a token; creates the member on first sign-in. |
| GET | `/api/v1/me` | The signed-in member. |
| POST | `/api/v1/auth/logout` | Revokes the current token only. |

- A suspended or banned member gets 403 `{"message", "status"}` from verify and from every authenticated route.
- `GET /me` wraps the member in `data`; verify returns it under `user`.
- Until an SMS provider is chosen, codes are written to the log (`php artisan pail`) and the sender refuses to run in production (`OTP_SMS_DRIVER`).
- Honour `resend_in` on the cooldown 429 and do not resend sooner: refused early resends still count toward the 5-per-hour per-phone limit.
- The 5th wrong code already answers with the too-many-attempts message; the client should then request a new code.
- Only the cooldown 429 on `auth/otp/request` carries `resend_in`; other 429s do not.
- Per-IP limits need `trustProxies` configured once the deployment is known. Behind a load balancer every member would otherwise share one IP limit.
- In production, `php artisan schedule:run` must run every minute so expired codes are pruned.

## Stack

- Laravel 13, PHP 8.5
- Filament 5 (staff panel)
- SQLite locally; MySQL or PostgreSQL in production (not decided yet)
- Timezone: Asia/Thimphu
