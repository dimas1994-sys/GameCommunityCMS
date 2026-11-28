# Game Community CMS

Game Community CMS is a modular, self-hosted CMS for gaming communities operating Valve games.

## License

The project is licensed under the GNU General Public License v3.0 or later (`GPL-3.0-or-later`). See [LICENSE](LICENSE).

## Stage 0 status

The repository foundation includes the Symfony 7.4 backend, Vue 3/Vite frontend, PostgreSQL and optional Redis Docker services, Nginx reverse proxy configuration, baseline health checks, tests, and CI.

## Stage 1 status

The core system includes Doctrine entities and migrations for users, roles, permissions, settings, and audit logs. It provides local registration/login/logout, account updates, email verification/reset flows, role assignment, account suspension, paginated admin APIs, and an initial administrator command.

Create the initial administrator:

```bash
docker compose exec backend php bin/console app:create-admin \
  --email=admin@example.com \
  --password='replace-with-a-strong-password' \
  --display-name='Administrator'
```

## Stage 2 status

The extension system discovers JSON manifests from `backend/config/extensions/` and exposes install, activate, deactivate, remove, dependency, and compatibility operations through `/api/v1/admin/extensions`. The Vue administration screen provides a visible extension manager after administrator login.

## Stage 3 status

The public homepage is available at `http://localhost:8080/`. Published pages and news come from PostgreSQL. News URLs use `/news/{slug}`, navigation is database-backed, and public profiles are available through `/api/v1/public/profiles/{id}`. The `/admin` route remains the separate extension administration interface.

## Stage 4 status

The Website Studio is available at `http://localhost:8080/admin/studio` for administrators. It provides a component palette, responsive desktop/tablet/mobile preview, HTML/CSS/JavaScript editing, JSON document autosave-compatible storage, publishing, duplication, revisions, and rollback.

## Stage 5 status

Stage 5 provides Steam OpenID authentication callbacks, Steam account linking, Source A2S server status queries, operation logs, and adapters for CS 1.6, Counter-Strike: Source, Team Fortress 2, Left 4 Dead 2, and Counter-Strike 2. Set `STEAM_API_KEY` to enable optional Steam profile retrieval. The integration UI is at `http://localhost:8080/admin/integrations`.

## Stage 6 status

Stage 6 provides products, persistent orders, payment records, HMAC-signed manual webhooks, entitlements, delivery attempts, reconciliation, a public `/shop` catalog, and an `/admin/shop` management screen. Set `PAYMENT_WEBHOOK_SECRET` before accepting signed payment callbacks.

**Do not use the payment flow for real payments:** webhook processing and payment verification have not been sufficiently validated.

## Stage 7 — in progress

The optional forum is available at <http://localhost:8080/forum>. Administrators can create categories, assign sections and configure section access: reading can be public, members-only or administrators-only; posting can be limited to members or administrators. Existing sections default to public reading and member posting. Deleting a category moves its sections to Uncategorized without deleting topics or changing permissions. Administrators can lock topics and hide or restore posts. Topic authors receive in-site notifications when another user replies; notifications for sections they can no longer read are hidden. Search currently covers topic titles, and posts are plain text.

Apply database migrations and rebuild the frontend before using the forum:

```bash
docker compose exec backend php bin/console doctrine:migrations:migrate
npm --prefix frontend run build
```

Administrators can use <http://localhost:8080/admin/community> to keep local ban and mute records, including player identifiers, reasons, optional server, expiration, revocation history, and audit entries. **These are records only:** creating or revoking them does not ban or mute a player on a server or in the forum. No game-server synchronization is implemented.

Administrators can publish manual observations at <http://localhost:8080/admin/statistics>. The public <http://localhost:8080/statistics> page displays per-server leaderboards and observation history. These entries are **manual and unverified**, not synchronized from a game server; their source descriptions are public. Each leaderboard uses the latest observation per exact Steam ID on one server, omits players whose latest observation lacks the selected metric, and does not combine alternative Steam ID formats. Empty metrics are unavailable, not zero. Deleting an observation may restore an older value to the leaderboard.

Per-role forum permissions beyond the three built-in access levels, automatic statistics collection, and game-server ban/mute enforcement remain unimplemented. Steam login has not been verified against the real Steam service.

The forum, moderation and statistics integration tests require a disposable, migrated PostgreSQL test database; they create test accounts and data. Do not point them at a production database.

## Requirements

- Docker Desktop or Docker Engine with Compose v2
- Node.js 22.12+ and npm
- PHP 8.2+ for local backend development
- Composer 2

## Quick start

```bash
cp .env.example .env
npm --prefix frontend install
npm --prefix frontend run build
docker compose up --build
```

Open <http://localhost:8080>. The API health endpoint is available at <http://localhost:8080/api/healthz>.

## Local frontend development

```bash
npm --prefix frontend run dev
```

## Backend development

```bash
cd backend
composer install
php bin/console about
php bin/console lint:container
php bin/phpunit
```

## Docker

The default Compose stack starts PostgreSQL, PHP-FPM, and Nginx. Redis can be started with:

```bash
docker compose --profile with-redis up --build
```
