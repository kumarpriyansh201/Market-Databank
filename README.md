# Market Databank

Market Databank is a Laravel portfolio application for exploring market datasets, price observations, Indian mandi data, analytics, reports, and an AI-assisted research interface. It is intended for educational and portfolio demonstration—not investment advice or a licensed commercial market-data service.

> **Deployment status:** This repository has no claimed live deployment URL. The current release is a locally verified application; production hosting remains gated on infrastructure, privacy/legal review, provider licensing, and final operational checks. Do not use the included demonstration rows as factual market observations.

## Features

- **Role-aware accounts:** Viewer, Contributor, and Admin roles with verified-email access controls, Google OAuth, profile/password flows, and audit events.
- **Dataset management:** Browse and filter approved market data, save datasets, create/edit submissions, import CSV/XLSX batches, review provenance, and export only where authorization and provider terms permit.
- **Analytics:** Chart.js trend, product, location, category, and demand/supply views. Demonstration data is excluded by default and is explicitly opt-in where supported.
- **Market pages:** Market asset identities, latest available quotes, history where provider/key support exists, watchlists, alerts, attribution, and license-aware display/export restrictions.
- **Agriculture:** AGMARKNET observations through India’s data.gov.in API, with source attribution, market/commodity filtering, observation dates, INR per quintal units, and guarded contributor submissions.
- **News:** Publisher-attributed RSS headlines linking to original publishers; summaries are excerpts, not a substitute for the source article.
- **Gemini AI Assistant:** Persisted conversations, grounded dataset/market tools, and authorization/licensing checks. A compatible AI provider may be configurable; availability depends on operator configuration and provider terms.
- **Reports:** Private report uploads, approval workflows, and CSV/PDF report generation.
- **Interface:** Responsive light/dark UI with Bootstrap, Font Awesome, Chart.js, and Manrope/Space Grotesk bundled into the Vite build.

## Technology

- Laravel 12 / PHP `^8.2` (locally verified with XAMPP PHP 8.2.12)
- MariaDB/MySQL (locally reported MariaDB 10.4.32; provision a supported maintained version for deployment)
- Vite 7, Node.js (locally verified with Node 22.20.0), npm
- Eloquent, Laravel migrations, Blade, PHPUnit 11, OpenSpout, DomPDF, Laravel Socialite
- Frontend packages are locally bundled; application runtime pages do not need Bootstrap, Font Awesome, Chart.js, or Google Fonts CDNs.

## Architecture

```mermaid
flowchart LR
    B[Browser / Blade + Vite] --> R[Laravel routes and middleware]
    R --> C[Controllers]
    C --> S[Domain services]
    S --> M[Eloquent models]
    M --> D[(MariaDB / MySQL)]
    S --> G[Google OAuth and SMTP]
    S --> A[Configured AI provider]
    S --> P[Market, agriculture, FX, metals and RSS providers]
    C --> F[Private reports and user uploads]
```

### Main role boundaries

| Role | Typical capabilities |
| --- | --- |
| **Viewer** | Browse permitted datasets and market information, save datasets, use watchlists and alerts where allowed. |
| **Contributor** | Viewer capabilities plus submit/manage own datasets, import data, and use analytics. Submissions may require review. |
| **Admin** | Manage accounts and reference data, review submissions/reports, inspect audit records, and configure/toggle providers. |

Actual access is enforced by Laravel middleware, policies, ownership checks, account state, and email-verification gates; this summary is not a substitute for route authorization.

### Database overview

```mermaid
erDiagram
    USERS ||--o{ MARKET_DATA : submits
    USERS ||--o{ REPORTS : uploads
    USERS ||--o{ IMPORT_BATCHES : creates
    USERS ||--o{ AI_CONVERSATIONS : owns
    AI_CONVERSATIONS ||--o{ AI_MESSAGES : contains
    USERS ||--o{ MARKET_WATCHLISTS : follows
    MARKET_ASSETS ||--o{ MARKET_WATCHLISTS : listed_in
    MARKET_ASSETS ||--o{ EXTERNAL_MARKET_QUOTES : quoted_as
    MARKET_ASSETS ||--o{ EXTERNAL_PRICE_HISTORIES : historical_series
    USERS ||--o{ PRICE_ALERTS : configures
    MARKET_ASSETS ||--o{ PRICE_ALERTS : alerts_on
    CATEGORIES ||--o{ MARKET_DATA : classifies
    PRODUCTS ||--o{ MARKET_DATA : measures
    LOCATIONS ||--o{ MARKET_DATA : locates
    USERS {
        bigint id PK
        string email
        string role
        timestamp email_verified_at
    }
    MARKET_DATA {
        bigint id PK
        bigint user_id FK
        bigint category_id FK
        bigint product_id FK
        bigint location_id FK
        string provenance_type
        string measurement_unit
        string status
    }
    MARKET_ASSETS {
        bigint id PK
        string symbol
        string exchange
        string primary_provider
    }
```

The repository contains additional tables for reviews, imports, tags, audit events, mandi prices, notifications, providers, news, and application settings. See `database/migrations/` for the authoritative schema.

## Integrations and data provenance

The application contains adapters/configuration for:

- **Market data:** Twelve Data, Finnhub, Alpha Vantage, Binance public endpoints, and CoinGecko, subject to per-provider capability and license gates.
- **Agriculture:** data.gov.in / AGMARKNET (NDSAP/GODL attribution is displayed by the application).
- **Reference/spot data:** Frankfurter/ECB reference rates and Gold-API spot observations.
- **News:** Publisher RSS feeds with attribution and links to original stories.
- **Identity and messaging:** Google OAuth and the operator-configured SMTP service.
- **AI:** Gemini is the primary documented integration; compatible providers may be configured. Prompts and relevant context may be transmitted to the selected provider.

Provider availability, freshness, quotas, permitted display, export, commercial use, and AI transmission differ by source and account tier. A configured API key is not a redistribution license. Production defaults fail closed for unverified commercial permissions; retain those gates unless the relevant rights are confirmed. The presence of Terms/Privacy pages does not change provider contracts.

Seeded demonstration entries are labeled `demonstration`; legacy numeric values are preserved rather than “corrected” without source evidence. They are not factual observations. Analytics and AI omit them by default unless a user explicitly opts in. Missing provenance is reported honestly rather than fabricated.

## Installation (new local environment)

### Requirements

- PHP 8.2+ with the PHP extensions required by Laravel, DomPDF, and PDO MySQL
- Composer
- MariaDB/MySQL and a database/user you are authorized to use
- Node.js and npm

### Setup

1. Clone the repository and install dependencies:

   ```powershell
   composer install
   npm ci
   ```

2. Create `.env` from `.env.example` **only for a new local environment**, then set the local application URL and database values. Do not copy credentials into source control or this README. Do not replace an existing `.env` or rotate an existing `APP_KEY` as part of an update.

3. Create/configure an authorized database. Before migrating any database containing records, take and verify a restricted backup. Review the migration list first; do not run `migrate:fresh`, `db:wipe`, or destructive seeders against existing data.

4. For a genuinely new application installation only, generate its key once and apply the additive migrations:

   ```powershell
   php artisan key:generate
   php artisan migrate
   ```

5. Build the frontend and create the public storage link if avatar storage is enabled:

   ```powershell
   npm run build
   php artisan storage:link
   ```

6. Start the development server:

   ```powershell
   php artisan serve
   ```

   For frontend hot reload in a separate terminal, use `npm run dev`.

### Relevant environment variable names

Set only the integrations you intend to use. The following names are documented by the application; values belong in the local secret store / ignored `.env`, never in Git:

`APP_ENV`, `APP_DEBUG`, `APP_URL`, `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `SESSION_DRIVER`, `SESSION_SECURE_COOKIE`, `SESSION_ENCRYPT`, `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, `GEMINI_API_KEY`, `GEMINI_MODEL`, `OPENAI_API_KEY`, `OPENAI_MODEL`, `GROQ_API_KEY`, `GROQ_MODEL`, `OLLAMA_BASE_URL`, `OLLAMA_MODEL`, `COINGECKO_DEMO_API_KEY`, `GOLD_API_KEY`, `FINNHUB_API_KEY`, `TWELVE_DATA_API_KEY`, `ALPHA_VANTAGE_API_KEY`, `DATA_GOV_IN_API_KEY`, `MARKETS_ALLOW_AUTH_EVALUATION`.

Never paste secrets into issues, screenshots, browser URLs, audit reports, or AI prompts. `.env.example` documents defaults and names, not production-ready security settings.

## Migrations, scheduler, tests, and audits

```powershell
php artisan migrate:status
php artisan migrate
npm run build
php artisan test
composer audit --no-dev
npm audit
git diff --check
```

The scheduled market and news sync commands are registered in `routes/console.php`. For a local demonstration, run the continuous scheduler in a separate terminal:

```powershell
php artisan schedule:work
```

Production may run the dedicated single `scheduler` service in `compose.yaml` (`schedule:work`) or use host-supported `schedule:run` once per minute. Do not enable both. Registered schedules do not execute without one persistent runner.

## Security and operational notes

- Role middleware, ownership/policy checks, CSRF, rate limits, verified-email gates, email-change reauthentication, OAuth-only password setup, audit logging, and security response headers are implemented in the application.
- The production container and environment templates are prepared, but Docker build/runtime, trusted TLS ingress/HSTS, actual host `expose_php`, credentials, backup/restore and scheduler execution remain unverified until approved infrastructure is configured.
- Provider-specific restrictions govern public quotes, exports, and AI transmission. Do not disable fail-closed licensing settings to make data visible.
- Report uploads use private storage paths; confirm deployment storage is persistent and backed up.
- A multi-stage PHP-FPM/unprivileged-Nginx Docker architecture is prepared in `Dockerfile` and `compose.yaml`; Docker was unavailable for image validation in this handover. Use the Sprint C deployment guide and verify before release.

## Known limitations and deferred work

- No live production deployment URL is claimed.
- Some live quotes/history remain delayed, unavailable, quota-limited, or evaluation-only; raw index feeds and commercial redistribution require appropriate provider access.
- Privacy/Terms text must be reviewed by the founder/operator for the real host, data flows, retention, contact channel, provider contracts, and applicable law.
- Production image build, HTTPS/HSTS and trusted-proxy verification, host PHP hardening, persistent storage/backup policy, and actual scheduler operation remain release gates.
- Payment/subscriptions, commercial dataset marketplace, advanced predictions, and ThinkLab SSO are explicitly deferred.

## Screenshots

No actual application screenshots are currently committed in this repository. Files under `public/images/market-databank/` are illustrative UI assets, not screenshots, and are not presented as product evidence.

## Author

Project attribution: Market Databank is a portfolio project maintained by the repository contributors.

## License

No root-level project `LICENSE` file is present in this checkout. Confirm the repository license before reusing project code. The absence of a license does not grant rights to third-party datasets, headlines, images, fonts, or API content.

## Production container and release preparation

A production multi-stage build uses PHP 8.4.28-FPM, a separate unprivileged Nginx service, locally compiled Vite assets, Composer production dependencies, and one optional dedicated scheduler service. Copy `.env.production.example` to a host-only `.env.production`, inject the actual values from a secret manager, and follow [the deployment guide](./MARKET_DATABANK_DEPLOYMENT_GUIDE.md). The filled environment file and local storage are excluded from Git/container context. Docker was not available in the Sprint C workstation, so the image and compose configuration have not yet been built or runtime-certified.

Production fail-closed defaults keep evaluation feeds and AI disabled until operator/provider rights approval. Do not run the development/demo `DatabaseSeeder` in production; it explicitly refuses production. Never import local user accounts, private reports, AI history or sessions into a public demo. Build a separate demo database from curated synthetic/demo rows and provision its admin independently.

Only one continuous scheduler may run per environment. The current scheduled quote sync includes alert evaluation; no queued job classes or asynchronous dispatch call sites were found, so a queue worker is not currently part of the deployment architecture. A future addition of queued work requires a separate queue implementation and monitoring.