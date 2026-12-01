# Intelligent Wishlist

A personal shopping-intelligence platform. Save the products you want; the app monitors retailers for
prices, promotional codes, cashback, stock and sale events, then tells you **where** to buy, **when** to
buy and **what you will actually pay**.

Built with Laravel 13, MySQL, Vue 3 + Inertia.js, Bootstrap 5 and Chart.js.

> **Honesty rules built into the code:** price history contains only recorded observations; deal
> indicators require a minimum amount of real history; promotional codes are never stacked unless
> every code involved allows it; cashback is shown separately from checkout price and labelled as not
> guaranteed; demonstration data is always stored with `is_demo = true` and labelled "Demo data".

See [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) for the technical plan, architecture, schema and
roadmap.

---

## Features (Phase 1 + Phase 2 foundations)

| Area | What it does |
|------|--------------|
| Authentication | Registration, login, logout, password reset, email verification, profile, password change, account deletion (Laravel Breeze) |
| Dashboard | Potential savings, products monitored / on sale / at target, wishlist breakdown donut, 30-day total trend, target reached, significant price drops, discovered offers, expiring codes, upcoming sales, restocks, latest alerts |
| Add product | **Search** connected providers · **URL** extraction (schema.org JSON-LD / OpenGraph, eBay item URLs) · **Manual** entry with all brief fields. Saved products enter the monitoring queue immediately |
| Wishlist | Card and table views, collections, status tabs (active / paused / purchased), refresh, pause, purchase, remove, edit preferences |
| Advanced filters | Pricing, dates, geography (incl. distance), shopping channel, product, offer type; 9 sort options; saved filter presets |
| Retailer comparison | Per-offer price, original, discount, promo code, shipping, estimated tax, checkout, cashback, effective price, stock, channel, expiry, verification, shop link. Lowest highlighted; exclude/prefer retailers; equivalence by condition / variant / size; report inaccurate offers |
| Deal engine | `checkout = price × qty − eligible codes + shipping + estimated tax`; `effective = checkout − estimated cashback`; eligibility (min spend, dates, region, scope, exclusions, membership, first-time, sale items, stacking, currency, free-shipping thresholds re-checked after discounts) |
| Indicators & advice | Excellent / good / typical / above-average / target reached / lowest recorded / insufficient history; Buy now / Consider / Wait / Target reached / Monitor upcoming sales / Insufficient data — each with a plain-language explanation |
| Price history | Chart.js charts (7d → all), per-retailer trends, min/max/avg/change, date of lowest |
| Codes & cashback | Code directory matched to wishlist items with eligibility per item, copy & report; cashback comparison with estimated amount |
| Sale calendar | Month grid distinguishing confirmed retailer promotions, general seasonal events and personal deadlines; alert subscriptions by event / retailer / category |
| Notifications | In-app centre + email; immediate / daily / weekly digest; minimum drop %, quiet hours (timezone aware), per-type toggles; deduplication and per-item daily cap |
| Monitoring | Scheduler + queue; hourly → weekly or manual; one job per product shared by all watchers; unique jobs, retries with exponential backoff, rate limits & quotas per provider, job status records |
| Administration | Health, API usage & cost, users, products, categories, retailers, providers, promo codes, cashback, sale events, monitoring & failed jobs, reported offers, product-matching review |
| Privacy | Strict per-user authorization, JSON data export, account deletion |
| Design | Dark-first premium dashboard (lime accent), light mode, responsive, collapsible sidebar, accessible focus states |

---

## Requirements

- PHP **8.3+** with `pdo_mysql`, `mbstring`, `intl`, `dom`, `curl` (`redis` optional)
- Composer 2
- Node.js 20+ and npm
- MySQL **8.0+** (MariaDB 10.11 also works)
- Optional: Redis for cache/queues

## Installation

```bash
git clone https://github.com/mirandadlp/intelligent-shopper.git
cd intelligent-shopper
composer install
npm install
cp .env.example .env
php artisan key:generate
```

### MySQL setup

```sql
CREATE DATABASE intelligent_wishlist CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE intelligent_wishlist_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'wishlist'@'localhost' IDENTIFIED BY 'secret';
GRANT ALL ON intelligent_wishlist.* TO 'wishlist'@'localhost';
GRANT ALL ON intelligent_wishlist_test.* TO 'wishlist'@'localhost';
FLUSH PRIVILEGES;
```

Adjust `DB_*` in `.env` if you use different credentials, then:

```bash
php artisan migrate --seed
```

Seeding creates the category tree, cashback providers, computed seasonal sale events, provider
records, exchange rates and two local accounts:

| Email | Password | Role |
|-------|----------|------|
| `admin@example.com` | `password` | Administrator |
| `demo@example.com` | `password` | User with **demo** wishlist (6 fictional products, codes, cashback, simulated history) |

Set `DEMO_DATA_ENABLED=false` before seeding to skip demo data. **Change these passwords** for any
shared environment.

## Running locally

Run each in its own terminal:

```bash
php artisan serve
```

```bash
npm run dev
```

```bash
php artisan queue:work --queue=monitoring,default --tries=4
```

```bash
php artisan schedule:work
```

Open http://localhost:8000. For a production-style asset build use `npm run build`.

### Scheduler

`routes/console.php` defines the schedule:

| Command | Frequency | Purpose |
|---------|-----------|---------|
| `monitoring:dispatch` | every 5 min | Queue checks for due products (deduplicated per product) |
| `notifications:digests immediate` | hourly | Send emails held during quiet hours |
| `notifications:digests daily_digest` / `weekly_digest` | daily 08:00 / Mon 08:00 | Digest emails |
| `offers:check-expiring` | daily 07:00 | Expire stale codes/offers; expiring-code, upcoming-sale and deadline alerts |
| `providers:sync` | hourly | Refresh provider connection status |
| `currency:refresh` | daily | Refresh exchange rates |
| `monitoring:prune` | weekly | Prune old job/provider logs (price history is never pruned) |

In production add one cron entry:

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

Useful manual commands: `php artisan monitoring:run {productId}` (synchronous check, prints result),
`php artisan providers:sync`.

## Environment configuration

All secrets live in `.env` only; none are displayed or editable in the UI. Key variables (see
`.env.example` for the full list):

| Variable | Purpose |
|----------|---------|
| `DEMO_DATA_ENABLED` | Enable the labelled demonstration provider and demo seed data |
| `STRUCTURED_DATA_ENABLED` | Read schema.org / OpenGraph product data from product URLs |
| `PROVIDER_USER_AGENT`, `PROVIDER_RESPECT_ROBOTS` | Identify the bot and honour robots.txt |
| `EBAY_ENABLED`, `EBAY_CLIENT_ID`, `EBAY_CLIENT_SECRET`, `EBAY_MARKETPLACE_ID`, `EBAY_ENVIRONMENT` | eBay Browse API |
| `SERPAPI_ENABLED`, `SERPAPI_KEY`, `SERPAPI_DAILY_QUOTA`, `SERPAPI_COST_PER_REQUEST` | Google Shopping via SerpAPI |
| `EXCHANGE_RATES_URL` | Optional exchange-rate JSON endpoint |
| `DEALS_FRESHNESS_HOURS`, `DEALS_MIN_OBSERVATIONS` | Deal-engine thresholds (more in `config/deals.php`) |
| `QUEUE_CONNECTION`, `CACHE_STORE`, `REDIS_*` | Use `redis` for both in production |
| `MAIL_*` | SMTP settings for email alerts |

Thresholds for indicators, recommendations and estimated sales-tax tables are in
`config/deals.php`; provider quotas and priorities in `config/providers.php` (overridable per provider
in **Admin → Providers**).

## API integrations

| Integration | Status | How to enable |
|-------------|--------|---------------|
| Structured data from product URLs | **Live, no key** | Enabled by default. Respects robots.txt; pages behind logins, CAPTCHAs or bot protection are reported as restricted and never bypassed |
| eBay Browse API | **Implemented** (search, URL lookup, pricing) | Create an app at developer.ebay.com, set `EBAY_CLIENT_ID/SECRET`, `EBAY_ENABLED=true`, run `php artisan providers:sync` |
| SerpAPI Google Shopping | **Implemented** (search) | Paid SerpAPI plan; set `SERPAPI_KEY`, `SERPAPI_ENABLED=true` |
| DataForSEO | Placeholder adapter | Requires paid account; adapter to be implemented |
| Amazon product data, Awin, CJ, Impact, Rakuten Advertising | Not implemented | Require affiliate/publisher approval. Implement the relevant contract (below) once approved |
| Rakuten, TopCashback, Capital One Shopping | No public APIs | Cashback offers are admin-managed until a partnership/feed exists |

### Adding a provider

1. Create a class in `app/Services/Providers/<Name>/` extending `AbstractProvider` and implementing
   one or more contracts from `app/Services/Providers/Contracts`: `ProductDiscoveryProvider`,
   `ProductUrlLookupProvider`, `RetailerPricingProvider`, `PromoCodeProvider`,
   `CashbackSourceProvider`, `LocalInventoryProvider`, `HistoricalPricingProvider`.
2. Wrap every outbound call in `$this->registry->call($this, 'operation', $target, fn () => ...)` to get
   rate limiting, quotas, logging and status tracking for free.
3. Register it in `config/providers.php` with its env-driven settings and run
   `php artisan providers:sync`.

## Testing

Tests run against the MySQL database `intelligent_wishlist_test` (see `phpunit.xml`). No test makes a
real network request.

```bash
php artisan test
```

249 tests cover authentication, wishlist permissions, product creation & deduplication, product
matching, price calculations, promo-code and cashback eligibility, currency handling, monitoring
jobs, price history & indicators, buy-or-wait advice, notification triggers, filters, provider
failures and parsing, SSRF/URL security, data export/account deletion, and the admin area.

## Security

- Laravel auth, CSRF protection, hashed passwords, Eloquent parameter binding, Vue output escaping
- Per-user policies on wishlist items, collections, alerts, saved filters, notifications; role-based admin middleware
- Rate limits on product lookups, refreshes and mutations
- **SSRF protection** (`app/Services/Security/UrlGuard.php`): http/https only, no credentials, ports 80/443, blocks localhost / `.local` / `.internal`, private, loopback, link-local (cloud metadata), CGNAT, multicast and reserved ranges, IPv4-mapped IPv6 and numeric-host tricks; DNS is resolved and the connection pinned to the validated IP; every redirect re-validated; response size and time limits
- Imported content is stripped of HTML/scripts; image URLs must be http(s)
- Lookup results are cached server-side and referenced by token, so users cannot inject forged prices into the shared catalog
- Security headers middleware; no payment card data is stored

## Production deployment considerations

- `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, strong `APP_KEY`; run `php artisan config:cache route:cache view:cache` and `npm run build`
- Use Redis for `QUEUE_CONNECTION` and `CACHE_STORE`; run queue workers under Supervisor (or Laravel Horizon) with `--queue=monitoring,default`
- Configure the scheduler cron, SMTP mail, log shipping and error monitoring
- Back up MySQL regularly (e.g. `mysqldump --single-transaction` nightly plus binlogs); `price_history` grows continuously — partition or archive by month at scale
- Add a Content-Security-Policy suited to your asset host
- Review each data source's terms of service, robots policy and affiliate-disclosure requirements before going live
- Replace seeded accounts and disable `DEMO_DATA_ENABLED`

## Known limitations

- Only the structured-data provider works without credentials; many large retailers block automated access, in which case manual entry or an authorized API is required
- Exchange rates fall back to static approximate values unless `EXCHANGE_RATES_URL` is set
- Sales tax is a state/province-level estimate (no local/county rates); VAT-inclusive countries add no tax
- Seasonal events are computed calendar dates, not confirmed retailer promotions; confirmed promotions must come from an admin or a feed
- Promo-code and cashback feeds are admin-managed until affiliate/partner access is granted
- Local inventory, browser extension, mobile API and personalised recommendations are Phase 3 (contracts exist; not implemented)
- The demo provider simulates price movement for fictional products only; it never affects real products
