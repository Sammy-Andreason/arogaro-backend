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
php artisan reverb:start         # in a second terminal: the WebSocket server for chat (port 8080)
```

`.env.example` broadcasts over Reverb (`BROADCAST_CONNECTION=reverb`); fill in `REVERB_APP_ID`, `REVERB_APP_KEY` and
`REVERB_APP_SECRET` with any local values.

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
| PUT | `/api/v1/me` | Partial; only sent fields change. |
| GET/PUT | `/api/v1/me/preferences` | PUT replaces all three fields. |
| POST | `/api/v1/me/photos` | Multipart field `photo`; jpg/png/webp, 400–4096 px a side, at most 8 MB; re-encoded to JPEG without metadata. Returns `meta.onboarded` (whether the upload completed onboarding). Limited to 10 per minute. |
| DELETE | `/api/v1/me/photos/{id}` | 204; 422 on `photo` when it is an onboarded member's last photo; 404 if not yours. |
| GET | `/api/v1/interests` | |
| GET | `/api/v1/discover` | `page`, `per_page` (default 20, max 50). Ranked public cards with a `match` score; 409 "Finish your profile first." until the profile is complete (checked before validation, so an unfinished member gets 409 even with a bad `per_page`). `meta.total` counts only the ranked pool (at most 500 of the most recently active candidates), so do not show it as the total number of members. |
| POST | `/api/v1/swipes` | `target_id`, `action` (`like` or `pass`). The first swipe on a member is final: 201 with `matched` and, when the other member had liked back, the `match` with their card; a repeat returns 200 with the stored action and ignores the new one. 422 on `target_id` when the member is not in your deck. 409 until the profile is complete. |
| POST | `/api/v1/blocks` | `member_id`. Returns `{data: {member_id, blocked_at}}`. Hides the member from you and you from them, in decks and matches (a match is hidden, not deleted); no unblock in v1. 201, then 200 on a repeat. 422 on `member_id` for yourself or an unknown member. 409 until the profile is complete. |
| POST | `/api/v1/reports` | `member_id`, `reason` (`fake_profile`, `inappropriate_photos`, `harassment`, `scam`, `underage`, `other`), `details` (optional, up to 1,000 characters, required for `other`), `block` (optional; also blocks the member). 201 with `{id, member_id, reason, status, created_at, blocked}`, or 200 with the earlier report while yours with the same reason is still open (a different reason files a new report). Any existing member can be reported, even one you can no longer see. 10 per hour per member, and 422s and repeats count towards that limit. 409 until the profile is complete. A repeat with the same reason keeps the open report as it was (new `details` are not added). |
| GET | `/api/v1/matches` | `page`, `per_page` (default 20, max 50). The signed-in member's matches, newest first, as `{id, matched_at, member}` with the other member's public card. Open to members who haven't finished their profile (they just have none). `meta.total` counts visible matches only. |
| GET | `/api/v1/conversations` | `page`, `per_page` (default 20, max 50). Visible matches with at least one message, latest message first, as `{match_id, matched_at, member, last_message, unread_count}`. 409 until the profile is complete. |
| GET | `/api/v1/matches/{id}/messages` | `before` or `after` (a message id, not both: 422), `per_page` (default 30, max 50). `{data: [message…], meta: {has_more}}`. Without `after`: the newest messages, older than `before` when given, newest first. `after`: the oldest messages newer than it, oldest first (repeat with the last id until `has_more` is false). A message is `{id, match_id, sender_id, type, body, media_url, duration, client_id, sent_at, read_at}`. |
| POST | `/api/v1/matches/{id}/messages` | Multipart for media. `type` `text` with `body` (up to 2,000 characters); `image` with an `image` file (jpg, png or webp, up to 8 MB and 4096 px a side, stored as a JPEG of at most 1600 px with its metadata removed); or `voice` with a `voice` file (AAC in an `.m4a`/MP4 container, up to 3 MB) and `duration` (seconds, 1–120). Optional `client_id` (UUID). 201 `{data: message}`; a repeated `client_id` returns the stored message with 200 (any file sent with the repeat is discarded), and one already used in another conversation is a 422 on `client_id`. `client_id` is stored and echoed lower-cased, so compare it case-insensitively. |
| GET | `/api/v1/matches/{id}/messages/{messageId}/media` | The image (`image/jpeg`) or voice note (`audio/mp4`) of a message in this conversation, at the message's `media_url`. Needs the member's Bearer token (not a public link); answers `Range` requests with 206. 404 for a text message or another conversation's message. |
| POST | `/api/v1/matches/{id}/read` | `up_to` (a message id in this conversation, else 422). Marks the messages you received up to it as read. `{data: {match_id, up_to, read_at, unread_count}}`, where `unread_count` is what arrived after `up_to`. |
| POST | `/api/v1/broadcasting/auth` | Pusher-protocol channel auth for Reverb: `socket_id`, `channel_name`. A member may subscribe only to `private-members.{their id}`; another member's channel is 403, a revoked token 401, a suspended or banned member 403. Shares the 240-per-minute chat-reads limit (lists, mark-read, media). The framework also answers GET on this route. |
| POST | `/api/v1/auth/logout` | Revokes the current token only. |

- A suspended or banned member gets 403 `{"message", "status"}` from verify and from every authenticated route.
- `GET /me` wraps the member in `data`; verify returns it under `user`.
- Until an SMS provider is chosen, codes are written to the log (`php artisan pail`) and the sender refuses to run in production (`OTP_SMS_DRIVER`).
- Honour `resend_in` on the cooldown 429 and do not resend sooner: refused early resends still count toward the 5-per-hour per-phone limit.
- The 5th wrong code already answers with the too-many-attempts message; the client should then request a new code.
- Only the cooldown 429 on `auth/otp/request` carries `resend_in`; other 429s do not.
- Per-IP limits need `trustProxies` configured once the deployment is known. Behind a load balancer every member would otherwise share one IP limit.
- Expired codes are pruned by the scheduler (see the deploy checklist).
- **Onboarding rule.** It needs first name, birthday, gender, who they're interested in, home dzongkhag, purpose and one photo of any status. Once set, it never clears. The app must add a home-dzongkhag screen, which the design lacks.
- **Photo URLs.** Photos are public URLs on the `public` disk, under unguessable names. Pending and rejected files stay reachable until deleted. `php artisan storage:link` is needed, and production storage is still open.
- **Client resizing.** The client must resize photos and chat images to about 1600 px before uploading, because full-size phone photos exceed 4096 px and are refused. HEIC is refused too, so the client must convert to JPEG as well as resize. Re-encoding drops colour profiles (Display-P3 photos look slightly flatter), which is acceptable for v1.
- **Server extensions.** The server needs GD (JPEG, PNG, WebP) and `exif`.
- **Memory.** Decoding a 4096 px upload takes about 64–80 MB, so PHP's `memory_limit` should be at least 256M.
- **Deleting members.** Deleting a member must also delete their photo files; the database cascade does not. The same goes for chat media: the users → matches → messages cascade skips files, so first call `Message::deleteMediaFor($match)` for each `UserMatch::involving($member)` (not `visibleTo`, which skips hidden matches).
- **Owner-only resources.** `UserResource` and `PhotoResource` are for the owner only.
- **Deck ranking.** The ranking is recomputed on every request over the 500 most recently active candidates, so the app should re-request page 1 after swiping through a page rather than asking for page 2.
- **Deck cards.** Cards show only approved photos and the first name.
- **Swipes.** A swipe can't be undone in the MVP; the first action on a member stands.
- **Hidden matches.** Matches with banned or suspended members, or across a block, are hidden from `GET /matches`, not deleted. They reappear if the member is reactivated or the block is removed. A repeat swipe on such a pair reports `matched: false`.
- **Chats.** A conversation is a match. An unknown match, someone else's match, or one hidden by a block, ban or suspension is a 404 `{"message": "This conversation isn't available."}` on every `/matches/{id}/…` route, and it is left out of `GET /conversations`. Chat routes do not count towards the general 60-per-minute limit: sending is limited to 60 per minute, image and voice sends also to 20 per minute, and the lists, mark-read and media downloads to 240 per minute, per member. Media stays on the private disk and is reachable through the members' media route, or by staff for a reported pair, so a block, ban or suspension cuts members' access at once on the server (files the app already downloaded stay in its cache).
- **Real-time.** The app connects to Reverb (`ws(s)://{REVERB_HOST}:{REVERB_PORT}/app/{REVERB_APP_KEY}`, Pusher protocol), authorizes `private-members.{id}` through `/api/v1/broadcasting/auth` with its Bearer token, and listens for two events. The socket only notifies; HTTP stays the source of truth, so on an event (or after reconnecting) the app refetches and de-duplicates by id.
  - `message.sent` `{id, match_id, sender_id}`, to the recipient: catch up from the cursor (next point). No text or media link travels over the socket.
  - Keep one `after` cursor per conversation: the highest message id ever returned by `GET /matches/{match_id}/messages` for that conversation (not the `last_message` of `GET /conversations`); with no cursor yet, fetch without `after`. A `message.sent` event never moves the cursor; it only triggers `GET /matches/{match_id}/messages?after=<cursor>`, repeated with the last id of each page until `has_more` is false. The client's own sent messages are merged by id and never move it either.
  - `messages.read` `{match_id, reader_id, up_to, read_at}`, to the sender, once per mark-read that changed something.
  - Broadcasts are sent synchronously, with a 2-second connect timeout and a 2-second response timeout; a Reverb failure is reported and never fails the request. No push notifications: a closed app learns of new messages when it is next opened.

## Deploy checklist

- Run `php artisan reverb:start` as a second always-running process (Supervisor or the platform's worker), next to the web server.
- Proxy it for `wss` (TLS at the web server or load balancer, forwarding to Reverb's `REVERB_SERVER_HOST`/`REVERB_SERVER_PORT`), so the mobile app connects to its public `wss://` address (host, port 443).
- Point the API server at Reverb's internal address instead: `REVERB_HOST=127.0.0.1`, `REVERB_SCHEME=http` and `REVERB_PORT` set to the port of `reverb:start`. The server's `REVERB_*` host, port and scheme are therefore not the values the app uses.
- Set `BROADCAST_CONNECTION=reverb` and production `REVERB_APP_ID`, `REVERB_APP_KEY` and `REVERB_APP_SECRET` (the app fails to boot without them).
- Run `php artisan schedule:run` every minute (expired sign-in codes are pruned).
- Run `php artisan reverb:restart` on each deploy, so Reverb picks up the new code.
- Raise the open-files limit (`ulimit -n`) for the Reverb process: each connection holds a file descriptor.
- Set `APP_URL` to the public HTTPS address: media and photo links are built from it. If TLS ends at a proxy, configure `trustProxies` (see the per-IP limits note under API).
- `storage/app/private/chat` must be persistent and shared by all web nodes: chat media is served from a local-driver disk path.
- PHP `upload_max_filesize`/`post_max_size` and the web server's body limit must allow 8 MB images and 3 MB voice notes.
- Chat media has no retention or pruning yet.
- Before launch, check a voice note recorded by the real app on iOS and on Android against `chat.voice_mime_types`.

## Stack

- Laravel 13, PHP 8.5
- Filament 5 (staff panel)
- SQLite locally; MySQL or PostgreSQL in production (not decided yet)
- Timezone: Asia/Thimphu
