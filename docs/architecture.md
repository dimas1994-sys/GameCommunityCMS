# Stage 0 Architecture

## Runtime

The public entry point is Nginx. `/api/*` requests are forwarded to Symfony PHP-FPM; other requests serve the built Vue application.

## Backend

The Symfony application is kept in `backend/`. It uses its standard modular monolithic structure and exposes `/healthz` through the API gateway.

## Frontend

The Vue 3 application is kept in `frontend/` and built by Vite. Stage 0 serves static build output through Nginx.

## Data

PostgreSQL is provisioned by Docker Compose. Doctrine entities and migrations are deferred to Stage 1.

## Future extension boundaries

Core services, plugins, themes, game integrations, shop, and public community modules will remain separate application areas rather than direct dependencies on each other.

## Stage 1 core model

Doctrine owns the relational model for users, roles, permissions, settings, and audit logs. Authentication state is represented by Symfony Security tokens and server sessions. API routes are versioned below `/api/v1`; protected administration routes require `ROLE_ADMIN`. Password verification/reset and email verification tokens are stored only as SHA-256 hashes or Symfony password hashes, never as plaintext passwords.

## Stage 2 extension model

Extension manifests are explicit JSON documents under `backend/config/extensions/`. `ExtensionManager` validates them, records installation in PostgreSQL, validates active dependencies, dispatches Symfony events, and enforces one active theme. PHP entrypoints are declarations of trusted executable code, not an isolation boundary.

## Stage 3 public website

The public frontend reads published pages, news, and navigation through `/api/v1/public/*`. Administration content routes are separate under `/api/v1/admin/content`. Vue routes `/`, `/news`, `/news/{slug}`, and custom page URLs share the public shell, while `/admin` renders the administration shell.

## Stage 4 Website Studio

Website documents and revisions are stored as structured JSON in PostgreSQL. The studio API exposes component registry, document CRUD, publish, duplicate, revision, and rollback operations. Preview runs in a sandboxed iframe and does not execute JavaScript inside the administration application.

## Stage 5 integrations

Steam OpenID callbacks are validated by sending the complete response back to Steam. Steam profiles are optional and require `STEAM_API_KEY`. Game bridge operations implement `GameBridgeInterface` and explicitly declare supported capabilities. Source-query adapters perform A2S status queries; privilege, ban, mute, and player-list operations require dedicated HTTP or SourceMod/SourcePawn bridges and are not falsely represented as supported.

## Stage 6 shop architecture

The shop separates Product, Order, Payment, Entitlement, and DeliveryAttempt records. Payment providers implement `PaymentProviderInterface`; manual webhooks are HMAC-SHA256 verified and duplicate provider references are processed idempotently. Paid orders create entitlements. Reconciliation queues server delivery separately and records retries, preserving entitlement state if a game server is offline.
