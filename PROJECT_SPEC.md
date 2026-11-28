# Project Specification

The complete product specification is implemented incrementally according to the master specification for Game Community CMS. This repository starts with Stage 0 and must not be interpreted as a complete implementation of every later roadmap stage.

## Technical decisions

- Backend: PHP 8.2+, Symfony 7.4, Doctrine ORM planned for Stage 1.
- Frontend: Vue 3, TypeScript, Vite, Pinia planned for later stages.
- Data: PostgreSQL 16.
- Optional cache/queue: Redis.
- Deployment: Docker Compose, Nginx, PHP-FPM.
- License: GNU GPL-3.0-or-later.

## Stage boundaries

Stage 0 is implemented:

- project foundation
- backend and frontend skeletons
- database and proxy configuration
- health checks
- baseline tests
- CI
- licensing and architecture documentation

Stage 1 is implemented:

- Doctrine ORM and PostgreSQL entity mapping
- database migrations
- local account registration, login, logout, profile updates
- email verification and password reset tokens
- secure password hashing
- role and permission entities
- role assignment and account suspension
- settings and audit log APIs
- versioned API routes and pagination
- initial administrator console command

Stage 2 is implemented:

- extension manifests and compatibility validation
- module, plugin, theme, block, and bridge manifest types
- PostgreSQL extension installation state
- install, activate, deactivate, and remove operations
- dependency and compatibility checks
- single-active-theme behavior
- extension event dispatching
- manifest permissions and routes declarations
- administrator extension API and visible Vue manager

Stage 3 is implemented:

- published page and news entities with PostgreSQL migrations
- navigation data and public profile response
- public navigation, page, news, article, and profile API routes
- public Vue homepage with navigation and responsive news cards
- public article/page routing and SEO metadata
- separate `/admin` extension administration route
- draft/published content states and initial published seed content

Stage 4 is implemented:

- versioned WebsiteDocument and PageRevision entities
- structured component tree and responsive/layout/style configuration
- component registry for layout, basic, and dynamic CMS blocks
- autosave-compatible JSON save endpoint
- preview in an isolated iframe
- publish, duplicate, revision, and rollback operations
- separate HTML/CSS/JavaScript editor surfaces
- drag-and-drop and component palette in `/admin/studio`

Stage 5 is implemented:

- Steam OpenID start and backend callback validation
- Steam account duplicate/link prevention
- optional Steam Web API profile retrieval
- GameBridgeInterface and operation logging
- Source A2S server status queries
- CS 1.6, CS:S, TF2, L4D2, and CS2 adapters
- explicit adapter capability declarations
- game server CRUD and query APIs
- visible `/admin/integrations` server and bridge interface

Stage 6 is implemented:

- product catalog with categories, pricing, availability, duration, and delivery rules
- orders and order items with persistent totals
- provider-independent payment interface and manual HMAC adapter
- signed webhook processing with idempotent payment references
- pending/paid/failed/refunded order and payment states
- entitlements and delivery attempts
- reconciliation and retry-preserving delivery
- public `/shop` catalog and `/admin/shop` management UI

Stage 6 and later stages remain to be implemented.

