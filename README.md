# BlocPoint Core API

[![Laravel](https://img.shields.io/badge/Laravel-12.0+-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com/)
[![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-15+-4169E1?style=for-the-badge&logo=postgresql&logoColor=white)](https://www.postgresql.org/)
[![Redis](https://img.shields.io/badge/Redis-7.0+-DC382D?style=for-the-badge&logo=redis&logoColor=white)](https://redis.io/)
[![Laravel Octane](https://img.shields.io/badge/Octane-Swoole-00B2B2?style=for-the-badge&logo=swoole&logoColor=white)](https://laravel.com/docs/12.x/octane)

> **High-performance central financial monolith powering BlocPoint's transaction engine, ledger, and administrative portal.**

---

## 🏛️ System Architecture

BlocPoint follows a **Pragmatic Monolith-First Approach**, utilizing a modular Laravel architecture modeled on Domain-Driven Design (DDD). It separates domain logic into self-contained modules, simplifying future microservices extraction if database write load requires it.

```mermaid
graph TD
    subgraph Client Layer
        A[Mobile PWA - Vue 3 / Vite]
        B[Admin UI - Inertia.js / Vue 3]
        C[Third-Party Clients]
    end

    subgraph API Gateways & Middleware
        D[Nginx Reverse Proxy]
        E[Laravel Routing & Middleware]
        E1[Sanctum Auth]
        E2[Rate Limiting]
        E3[Idempotency Enforcement]
    end

    subgraph Application Core - Laravel Monolith
        F[19 Domain Modules app/Modules/*]
        G[Repository Abstraction Layer]
        H[Event Bus & Listeners]
    end

    subgraph Data Stores
        DB_CORE[(blocpoint_core pgSQL)]
        DB_ADMIN[(blocpoint_admin pgSQL)]
        DB_ANALYTICS[(blocpoint_analytics pgSQL)]
        REDIS[(Redis Cache / Queue)]
    end

    subgraph Integrations
        I[FIRS Tax Gateway]
        J[NIBSS NIP Network]
        K[Yellow Card Stablecoins]
        L[SoftPOS Service Spring Boot Kotlin]
    end

    A & B & C --> D
    D --> E
    E --> F
    E -.-> E1 & E2 & E3
    F --> G
    F --> H
    G --> DB_CORE & DB_ADMIN & DB_ANALYTICS
    F -.-> REDIS
    F --> I & J & K
    L -.->|REST API| F
```

### 🧩 Core Architectural Pillars

#### 1. Domain-Driven Modules (`app/Modules/*`)
The application is structured into **19 cohesive modules**. Each module functions as an isolated domain containing its own models, service logic, controllers, events, listeners, database migrations, and tests:
*   **Admin**: Backoffice user management, configurations, auditing
*   **Agent**: User profiles, tiers (1 to 3), KYC progression
*   **Auth**: OTP flows, device binding, Laravel Sanctum token creation
*   **Compliance**: Tax engine, FIRS integration, TIN tracking
*   **Conversion**: Currency swapping and reconciliation engines
*   **Dispute**: Agent payment disputes, support cases
*   **GiftCard**: Digital inventory procurement, redemption
*   **Ledger**: Double-entry bookkeeping ledger
*   **Lending**: Micro-credit limits, borrowing logic
*   **Notification**: Termii SMS, SMTP, push alerts
*   **Payment**: Contactless SoftPOS payment orchestration
*   **Reporting**: Transaction analytics, settlement exports
*   **Risk**: AML thresholds, velocity limiters
*   **Savings**: High-yield agent savings systems
*   **Stablecoin**: Yellow Card liquidity integration (Tier 3 USDT/USDC)
*   **Transaction**: Central payment orchestrator, state transition engine
*   **Transfer**: External NIP transfers, beneficiary database
*   **VirtualCard**: Bridgecard integration, USD virtual cards
*   **Wallet**: Multi-currency ledger balances and reservation holds

#### 2. Repository Pattern Abstraction
Direct Eloquent execution is strictly decoupled from business services using Repository interfaces. If a high-throughput module is migrated (e.g., Ledger database logic to a Spring Boot service), only the repository binding is changed, keeping the application services intact.

```php
// Binding definition inside RepositoryServiceProvider
$this->app->bind(WalletRepositoryInterface::class, EloquentWalletRepository::class);
```

#### 3. Loose Coupling via Domain Events
Communication between modules is entirely event-driven. Modules trigger events, and listeners run synchronously or asynchronously in queues to post ledger entries, calculate taxes, or alert agents.

#### 4. Isolated Database Connections
For scaling, security, and backup efficiency, the monolith utilizes three distinct database configurations:
*   `core`: All critical transaction records, ledger entries, wallets, and user balances.
*   `admin`: Operational users, auditing metadata, RBAC tables.
*   `analytics`: Snapshots, performance reporting aggregations, daily audits.

---

## 🗄️ Database Architecture

Below is a relational view of the primary financial transaction and double-entry ledger structures in `blocpoint_core`:

```mermaid
erDiagram
    AGENTS {
        uuid id PK
        varchar phone UK
        varchar pin_hash
        uuid tier_id FK
        varchar status
        timestamptz created_at
    }
    WALLETS {
        uuid id PK
        varchar owner_type
        uuid owner_id
        varchar currency_code
        decimal available_balance
        decimal pending_balance
        varchar status
        timestamptz created_at
    }
    LEDGER_ENTRIES {
        uuid id PK
        uuid correlation_id
        uuid txn_id FK
        varchar entry_type
        text description
        timestamptz created_at
    }
    LEDGER_LINES {
        uuid id PK
        uuid entry_id FK
        varchar account_code
        uuid wallet_id FK
        varchar dr_cr
        decimal amount
        timestamptz created_at
    }
    TRANSACTIONS {
        uuid id PK
        uuid agent_id FK
        varchar type
        decimal amount
        varchar currency_code
        varchar status
        uuid idempotency_key UK
        uuid correlation_id
        timestamptz created_at
    }
    TAX_RECORDS {
        uuid id PK
        uuid txn_id FK
        uuid agent_id FK
        decimal income_amount
        decimal tax_rate
        decimal tax_due
        varchar status
        timestamptz created_at
    }

    AGENTS ||--o{ WALLETS : "owns"
    AGENTS ||--o{ TRANSACTIONS : "performs"
    WALLETS ||--o{ LEDGER_LINES : "references"
    LEDGER_ENTRIES ||--|{ LEDGER_LINES : "contains"
    TRANSACTIONS ||--o| LEDGER_ENTRIES : "posts"
    TRANSACTIONS ||--o| TAX_RECORDS : "generates"
    AGENTS ||--o{ TAX_RECORDS : "pays"
```

---

## 🛠️ Technology Stack

| Layer | Component | Version | Description |
|---|---|---|---|
| **App Core** | **Laravel** | `12.x` | Monolithic framework engine |
| **Language** | **PHP** | `8.2+` | Strict typehinting, read-only classes |
| **Server Engine**| **Laravel Octane** | `Swoole` | High-concurrency worker memory persistence |
| **Datastore** | **PostgreSQL** | `15+` | Primary database cluster |
| **In-Memory** | **Redis** | `7.x` | Sessions, cache layer, and Redis queues |
| **Fulltext Index**| **Meilisearch** | `1.x` | Agent-facing search (Laravel Scout integration) |
| **Admin UI** | **Inertia.js** | `Vue 3` | Single Page Admin operations panel |
| **Auth Gateway** | **Laravel Sanctum**| `Token-based`| Fast Sanctum API authorization |

---

## 📡 API Documentation

### 🔒 Standard Request Headers

Except for login, all endpoints require:

```http
Authorization: Bearer {access_token}
X-Correlation-Id: {uuid}
Idempotency-Key: {uuid}
X-Device-Id: {device_fingerprint}
```

---

### 🌐 Endpoints Summary

#### 1. Authentication (`/api/v1/auth/*`)
*   `POST /auth/request-otp`: Request temporary phone validation token.
*   `POST /auth/verify-otp`: Validates verification code, returning `otp_token`.
*   `POST /auth/setup-pin`: Binds phone, `otp_token`, new PIN, and device ID, returning authorization token.
*   `POST /auth/login`: Authenticate with Phone + PIN.
*   `POST /auth/logout`: Revokes current Sanctum Bearer token.

#### 2. Wallets (`/api/v1/wallets/*`)
*   `GET /wallets`: Retrieve all agent wallets.
*   `GET /wallets/available-currencies`: List supported currencies.
*   `GET /wallets/{currency}`: Retrieve details for a specific currency wallet.
*   `GET /wallets/{currency}/balance`: Immediate account balances.
*   `GET /wallets/{currency}/holds`: Retrieve active pending transaction holds.

#### 3. Transfers (`/api/v1/transfers/*`)
*   `POST /transfers/resolve-account`: Bank routing query using NIBSS.
*   `POST /transfers/resolve-internal`: Resolve wallet address tags for peer agents.
*   `POST /transfers`: Dispatches external NIP bank transfers (Idempotent).
*   `POST /transfers/internal`: Perform internal peer-to-peer wallet transfers.
*   `GET /transfers/{id}`: Detailed payment transfer log details.

#### 4. Compliance & Tax (`/api/v1/tax/*`)
*   `GET /tax/dashboard`: Agent metrics (Monthly earnings, YTD tax, FIRS status).
*   `GET /tax/records`: Paginated logs of transaction taxes.
*   `GET /tax/summary/{period}`: Monthly or annual taxable summaries.
*   `POST /tax/remit`: Dispatch accumulated taxes directly to FIRS (Idempotent).
*   `GET /tax/settings`: Read TIN settings and auto-remit preferences.
*   `PUT /tax/settings`: Modify auto-remit intervals or update configurations.

#### 5. Virtual Cards (`/api/v1/cards/*`)
*   `GET /cards/fx-rate`: Check daily USD-NGN swap rate.
*   `POST /cards`: Issue a new card (Idempotent).
*   `GET /cards/{card}`: Read status details.
*   `patch /cards/{card}/fund`: Transfer funds into USD balance.
*   `patch /cards/{card}/freeze`: Temporarily block card.
*   `GET /cards/{card}/transactions`: View list of card expenditures.

#### 6. Gift Cards (`/api/v1/gift-cards/*`)
*   `GET /gift-cards/products`: Fetch active catalog products and prices.
*   `POST /gift-cards/orders`: Create dynamic voucher purchase requests.

#### 7. Stablecoins (`/api/v1/stablecoins/*`)
*   `POST /stablecoins/quotes`: Request USDT/USDC conversion rates.
*   `POST /stablecoins/orders`: Complete crypto swaps (Tier 3 agents only).

---

## 🚀 Setup & Local Development

### Prerequisites
*   PHP `^8.2` (including ext-swoole/ext-pcntl for Octane speedups)
*   Composer `^2.2`
*   Node.js `^20.0`
*   PostgreSQL `^15`
*   Redis `^7.0`

### 1. Installation
Clone the codebase and install packages:
```bash
cd blocpoint-api
composer install
npm install
```

### 2. Configure Environment
Copy the example config and generate application keys:
```bash
cp .env.example .env
php artisan key:generate
```
Configure your database connections (`DB_CONNECTION=core`, `DB_ADMIN_CONNECTION=admin`, etc.) inside `.env`.

### 3. Migrations & Seeds
Populate the database tables, default roles, and seed data:
```bash
php artisan migrate
php artisan db:seed
```

### 4. Running the Monolith

```bash
# Option A: Start Laravel Octane (Recommended for production emulation)
php artisan octane:start --server=swoole --port=8000 --workers=4

# Option B: Standard development server
php artisan serve

# Build admin dashboard assets
npm run dev

# Start queue processing tasks
php artisan queue:work --tries=3
```

### 5. Running Automated Tests
```bash
# Run unit & integration suites
php artisan test
```

---

## 🔒 Production Optimization

When deploying the API service to high-load VPS platforms:

```bash
# Caching bootstrap configurations
composer install --optimize-autoloader --no-dev
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Run system processes under supervisord management
php artisan octane:start --server=swoole --port=8000 --workers=8
```
