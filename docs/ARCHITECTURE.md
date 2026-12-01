# Intelligent Wishlist — Technical Plan & Architecture

## 1. Environment inspection (initial)

| Tool | Version found | Notes |
|------|---------------|-------|
| PHP | 8.3.6 (pdo_mysql, intl, redis, gd, sodium) | Laravel 13 requires PHP ≥ 8.3 |
| Composer | 2.8.12 | |
| Node.js / npm | 22.x / 10.x | Vite 8 |
| MySQL | MariaDB 10.11 (MySQL-compatible) | Installed for local development; the app targets MySQL 8.0+ and uses only portable MySQL features |
| Redis | available | Optional cache / queue backend |

The repository was empty, so the application was scaffolded from `laravel/laravel` (v13) with
Laravel Breeze (Vue 3 + Inertia stack) for authentication. Breeze's Tailwind UI was replaced with
Bootstrap 5 and a custom design system.

## 2. Architecture overview

```
┌────────────── Vue 3 + Inertia (resources/js) ──────────────┐
│ Pages/  Layouts/AppLayout  Components/ (cards, filters,      │
│ charts, tables)  Bootstrap 5 + custom SCSS theme, Chart.js  │
└──────────────────────────┬──────────────────────────────────┘
                           │ Inertia requests (CSRF protected)
┌──────────────────────────▼──────────────────────────────────┐
│ HTTP layer: Controllers (thin) · FormRequests · Policies     │
│ Middleware: auth, verified, admin, throttle                  │
├──────────────────────────────────────────────────────────────┤
│ Domain services (app/Services)                               │
│  Deal/      DealCalculator, PromoEligibility, CashbackElig., │
│             DealIndicatorService, PriceStatistics            │
│  Recommendation/ BuyOrWaitAdvisor                            │
│  Monitoring/ ProductMonitor, MonitoringScheduler,            │
│              WishlistItemEvaluator                           │
│  Catalog/   ProductImporter, ProductMatcher                  │
│  Filters/   WishlistFilter, OfferFilter                      │
│  Notifications/ NotificationDispatcher (dedupe, quiet hours, │
│              digests, thresholds)                            │
│  Security/  UrlGuard (SSRF), SafeHttpClient, ContentSanitizer│
│  Currency/  CurrencyConverter (configurable rates)           │
├──────────────────────────────────────────────────────────────┤
│ Provider adapters (app/Services/Providers)                   │
│  Contracts: ProductDiscovery, RetailerPricing, PromoCode,    │
│             Cashback, LocalInventory, HistoricalPricing      │
│  Adapters:  StructuredData (schema.org JSON-LD/OpenGraph),   │
│             EbayBrowse, SerpApiShopping, Demo                │
│  ProviderRegistry — enable/disable, quotas, rate limits,     │
│             logging to provider_logs, cost estimation        │
├──────────────────────────────────────────────────────────────┤
│ Jobs & scheduling: MonitorProductJob (unique per product,    │
│ retries + exponential backoff), DispatchDueMonitoring,       │
│ SendNotificationDigests, CheckExpiringOffers                 │
├──────────────────────────────────────────────────────────────┤
│ MySQL (normalized schema, decimals for money, ISO currency)  │
└──────────────────────────────────────────────────────────────┘
```

Adding a new data source means writing one class that implements one or more provider contracts
and registering it in `config/providers.php`. Nothing else in the app changes.

## 3. Key design decisions

* **Products are global, wishlist items are private.** A `product` (and its `retailer_products`)
  is shared across all users who save the same item, so monitoring is deduplicated: one
  `MonitorProductJob` per product, regardless of how many users watch it. All user-specific data
  (target price, size, colour, notes, frequency, collection) lives on `wishlist_items`, which are
  protected by a policy.
* **Effective price is computed per user** (tax region, quantity, membership flags, excluded
  retailers) by `DealCalculator` and cached on `wishlist_items` (`best_checkout_price`,
  `best_effective_price`, `best_offer_id`, …) so filtering and sorting stay in SQL.
* **Checkout price and cashback are separate.**
  `checkout = price − best single eligible promo (or stackable combination) + shipping + estimated tax`;
  `effective = checkout − estimated eligible cashback`. Codes are never stacked unless every code
  involved is flagged `stackable`.
* **No fabricated data.** Price history contains only observations recorded by monitoring or
  imported from a legitimate source. Demo/sample data is stored with `is_demo = true` and is always
  labelled “Demo data” in the UI. Deal indicators require a configurable minimum number of
  observations; otherwise the indicator is “Insufficient pricing history”.
* **Security.** All outbound fetches of user-supplied URLs go through `UrlGuard`: http/https only,
  standard ports, no embedded credentials, DNS-resolved IPs must be public (blocks loopback,
  private, link-local, metadata endpoints), redirects are followed manually and re-validated,
  responses are size- and time-limited, and `robots.txt` is honoured. Imported text is stripped
  of HTML; image URLs must be http(s).

## 4. Database schema (summary)

| Table | Purpose / key columns |
|-------|-----------------------|
| users | Breeze users + `role` (user/admin) |
| user_preferences | currency, country, region, city, postal code, lat/lng, tax override, membership flags, notification settings (channels, mode, min drop %, quiet hours, types), theme |
| user_retailer_preferences | user ↔ retailer with `preference` = preferred / excluded |
| categories | self-referencing `parent_id` for subcategories, slug unique |
| brands | name/slug unique |
| products | canonical product: name, brand, category, gtin/mpn/sku, image, description, `fingerprint` unique, summary columns (lowest price, lowest recorded, last checked, next check), `is_demo` |
| product_variants | size / color / condition / quantity; unique per product+attributes |
| wishlists | user collections (Home, Beauty, …) |
| wishlist_items | user + product + wishlist, preferences, target/max price, frequency, status (active/paused/purchased), cached evaluation |
| retailers | name, domain unique, country, currency, authorized flag, free-shipping threshold, shipping cost, ships to (json), channels |
| retailer_locations | physical stores (address, lat/lng, pickup, same-day) |
| retailer_products | product listing at a retailer: url, external_id, variant; unique (retailer, external_id) |
| retailer_offers | current offer per listing: price, original, currency, shipping, availability, channel flags, condition, offer tags, verification status, expires_at, last_verified_at, source |
| price_history | timestamped observations; unique (retailer_product_id, observed_at); source currency & conversion |
| promotional_codes | retailer, code, type/value, min purchase, scope & exclusions (json), stackable, membership / first-time flags, countries, dates, verification, source |
| promo_code_reports | user reports of invalid codes/offers |
| cashback_providers | Rakuten, TopCashback, loyalty programmes, … + integration status |
| cashback_offers | provider + retailer, rate, max, requirements, exclusions, expiry, verification |
| sale_events | seasonal (general) vs confirmed retailer promotions vs user deadlines |
| sale_event_subscriptions | user alerts for events / retailers / categories |
| price_alerts | per wishlist item alert rules (target price, % drop, restock) |
| notifications | in-app notifications with `dedupe_key` unique per user, digest/email tracking |
| saved_filters | per-user filter presets per page |
| monitoring_jobs | run log per product check: status, attempts, error, timings |
| data_providers | registry: key, capabilities, enabled, status, quotas, cost per request |
| provider_logs | each provider request: status, latency, cost, error |
| purchases | mark-as-purchased record with price paid and savings |
| exchange_rates | currency conversion rates (base, quote, rate, fetched_at) |

All money columns are `DECIMAL(12,2)`, currencies are `CHAR(3)` ISO 4217.

## 5. External integrations — credential / approval requirements

| Integration | Status in code | Requirement |
|-------------|----------------|-------------|
| Structured data (schema.org JSON-LD, OpenGraph) from product URLs | **Implemented, live** | None. Honours robots.txt; many retailers block automated access — the app reports it instead of bypassing it. |
| eBay Browse API | **Implemented** (discovery + pricing) | Free eBay developer account; `EBAY_CLIENT_ID`/`EBAY_CLIENT_SECRET` (OAuth client credentials). Production keys require eBay approval. |
| SerpAPI Google Shopping | **Implemented** (discovery) | Paid SerpAPI plan; `SERPAPI_KEY`. |
| DataForSEO | Adapter stub | Paid account, login/password. |
| Amazon Product Advertising / Creators API | Not implemented | Associates account with qualifying sales. |
| Awin, CJ, Impact, Rakuten Advertising | Not implemented (contract ready) | Publisher approval per network and per advertiser. |
| Rakuten / TopCashback / Capital One Shopping cashback | Not implemented | No public APIs; requires partnership. Cashback data is admin-managed until then. |
| Promotional code feeds | Admin-managed; feed contract ready | Affiliate-network voucher feeds require approval. |
| Exchange rates | Config-based static rates; command to refresh from a configurable endpoint | Optional API key. |

Where no live integration is configured, the Demo provider supplies clearly labelled demo data and
the Retailers/Admin pages show each integration's connection status.

## 6. Roadmap

* **Phase 1 (this milestone):** auth, dashboard, URL + manual entry, wishlist & collections,
  categories, advanced filters, comparison, structured-data + eBay integrations, price history,
  target alerts, automated monitoring, responsive UI.
* **Phase 2 (foundations included now):** promo matching, cashback, effective price, buy/wait
  advice, sale calendar, saved filters, enhanced notifications — implemented with admin-managed and
  demo data; live feeds pending provider approval.
* **Phase 3:** local inventory provider, browser extension, mobile API, personalised
  recommendations, purchase analytics. Not started until monitoring is proven reliable.
