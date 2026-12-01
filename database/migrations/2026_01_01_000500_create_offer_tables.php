<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offers: retailer listings, current offers, price observations, promo codes, cashback, sale events.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_providers', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name', 120);
            $table->json('capabilities')->comment('discovery|pricing|promo_codes|cashback|local_inventory|history');
            $table->boolean('is_enabled')->default(false);
            $table->string('status', 20)->default('not_configured')->comment('connected|not_configured|error|disabled|demo');
            $table->string('status_message', 500)->nullable();
            $table->unsignedInteger('requests_per_minute')->default(30);
            $table->unsignedInteger('daily_quota')->nullable();
            $table->decimal('cost_per_request', 10, 5)->default(0);
            $table->unsignedSmallInteger('priority')->default(100);
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->timestamps();
        });

        Schema::create('provider_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_key', 60);
            $table->string('operation', 60);
            $table->string('target', 500)->nullable();
            $table->boolean('success');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->decimal('estimated_cost', 10, 5)->default(0);
            $table->string('error', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['provider_key', 'created_at']);
        });

        Schema::create('retailer_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('retailer_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 190)->comment('Retailer/provider listing id or URL hash');
            $table->string('url', 2000)->nullable();
            $table->string('title', 255)->nullable();
            $table->string('source_provider', 60);
            $table->decimal('match_confidence', 4, 3)->default(1)->comment('0..1 product matching confidence');
            $table->string('match_status', 20)->default('matched')->comment('matched|needs_review|rejected');
            $table->string('match_notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->unique(['retailer_id', 'external_id']);
            $table->index(['product_id', 'is_active']);
        });

        Schema::create('retailer_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retailer_product_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('retailer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('retailer_location_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('price', 12, 2);
            $table->decimal('original_price', 12, 2)->nullable();
            $table->char('currency', 3);
            $table->decimal('source_price', 12, 2)->nullable()->comment('Price in source currency before conversion');
            $table->char('source_currency', 3)->nullable();
            $table->decimal('exchange_rate', 16, 8)->nullable();
            $table->decimal('shipping_cost', 12, 2)->nullable()->comment('null = unknown, 0 = free');
            $table->string('availability', 30)->default('unknown')->comment('in_stock|low_stock|out_of_stock|preorder|backorder|unknown');
            $table->string('condition', 20)->default('new');
            $table->string('variant_label', 160)->nullable();
            $table->boolean('is_online')->default(true);
            $table->boolean('is_in_store')->default(false);
            $table->boolean('pickup_available')->default(false);
            $table->boolean('same_day_delivery')->default(false);
            $table->boolean('ships_internationally')->default(false);
            $table->json('tags')->nullable()->comment('clearance|flash_sale|seasonal_sale|loyalty|first_time|membership|bundle|free_gift');
            $table->string('verification_status', 20)->default('unverified')->comment('verified|reported|unverified|expired|unavailable');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('discovered_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamp('last_price_change_at')->nullable();
            $table->decimal('previous_price', 12, 2)->nullable();
            $table->string('source_provider', 60);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['product_id', 'price']);
            $table->index(['retailer_id', 'availability']);
            $table->index('expires_at');
        });

        Schema::create('price_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('retailer_product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('retailer_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 12, 2);
            $table->decimal('original_price', 12, 2)->nullable();
            $table->decimal('shipping_cost', 12, 2)->nullable();
            $table->char('currency', 3);
            $table->decimal('source_price', 12, 2)->nullable();
            $table->char('source_currency', 3)->nullable();
            $table->decimal('exchange_rate', 16, 8)->nullable();
            $table->string('availability', 30)->default('unknown');
            $table->string('source', 60)->comment('Provider key that produced the observation');
            $table->boolean('is_demo')->default(false);
            $table->timestamp('observed_at');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['retailer_product_id', 'observed_at']);
            $table->index(['product_id', 'observed_at']);
        });

        Schema::create('promotional_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retailer_id')->constrained()->cascadeOnDelete();
            $table->string('code', 80);
            $table->string('title', 255)->nullable();
            $table->string('discount_type', 20)->comment('percent|fixed|free_shipping');
            $table->decimal('discount_value', 12, 2)->default(0);
            $table->char('currency', 3)->default('USD');
            $table->decimal('max_discount', 12, 2)->nullable();
            $table->decimal('min_purchase', 12, 2)->nullable();
            $table->string('scope', 20)->default('sitewide')->comment('sitewide|category|brand|product');
            $table->json('eligible_category_ids')->nullable();
            $table->json('eligible_brand_ids')->nullable();
            $table->json('eligible_product_ids')->nullable();
            $table->json('excluded_brand_ids')->nullable();
            $table->json('excluded_product_ids')->nullable();
            $table->json('excluded_category_ids')->nullable();
            $table->text('restrictions')->nullable();
            $table->json('countries')->nullable()->comment('ISO codes where valid; null = retailer default');
            $table->boolean('stackable')->default(false);
            $table->boolean('requires_membership')->default(false);
            $table->boolean('first_time_customer_only')->default(false);
            $table->boolean('excludes_sale_items')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('verification_status', 20)->default('unverified');
            $table->unsignedInteger('report_count')->default(0);
            $table->string('source', 60)->default('admin');
            $table->string('source_url', 1000)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['retailer_id', 'code']);
            $table->index(['expires_at', 'verification_status']);
        });

        Schema::create('offer_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('reportable');
            $table->string('reason', 30)->comment('invalid|expired|wrong_price|wrong_product|other');
            $table->text('comment')->nullable();
            $table->string('status', 20)->default('open')->comment('open|resolved|dismissed');
            $table->timestamps();
            $table->unique(['user_id', 'reportable_type', 'reportable_id'], 'offer_reports_user_reportable_unique');
        });

        Schema::create('cashback_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('type', 20)->default('portal')->comment('portal|loyalty|card');
            $table->string('website', 255)->nullable();
            $table->string('integration_status', 20)->default('not_configured');
            $table->string('payout_terms', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('cashback_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cashback_provider_id')->constrained()->cascadeOnDelete();
            $table->foreignId('retailer_id')->constrained()->cascadeOnDelete();
            $table->string('rate_type', 10)->default('percent')->comment('percent|fixed');
            $table->decimal('rate', 8, 2);
            $table->decimal('previous_rate', 8, 2)->nullable();
            $table->decimal('max_cashback', 12, 2)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->text('requirements')->nullable();
            $table->text('exclusions')->nullable();
            $table->json('excluded_category_ids')->nullable();
            $table->json('excluded_brand_ids')->nullable();
            $table->boolean('requires_membership')->default(false);
            $table->boolean('new_members_only')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('verification_status', 20)->default('unverified');
            $table->string('source_url', 1000)->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['cashback_provider_id', 'retailer_id']);
        });

        Schema::create('sale_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete()->comment('Set for user-defined deadlines');
            $table->foreignId('retailer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('wishlist_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('type', 30)->comment('seasonal|retailer_promotion|brand_promotion|clearance|user_deadline');
            $table->boolean('is_confirmed')->default(false)->comment('true = confirmed by retailer; false = general seasonal expectation');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('discount_summary', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('source_url', 1000)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['starts_on', 'ends_on']);
        });

        Schema::create('sale_event_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('retailer_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('notify_days_before')->default(2);
            $table->timestamps();
            $table->unique(['user_id', 'sale_event_id', 'retailer_id', 'category_id'], 'sale_event_subscriptions_unique');
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->char('base', 3);
            $table->char('quote', 3);
            $table->decimal('rate', 16, 8);
            $table->string('source', 60)->default('config');
            $table->timestamp('fetched_at');
            $table->timestamps();
            $table->unique(['base', 'quote']);
        });

        Schema::table('wishlist_items', function (Blueprint $table) {
            $table->foreign('best_offer_id')->references('id')->on('retailer_offers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('wishlist_items', fn (Blueprint $table) => $table->dropForeign(['best_offer_id']));
        foreach (['exchange_rates', 'sale_event_subscriptions', 'sale_events', 'cashback_offers', 'cashback_providers',
            'offer_reports', 'promotional_codes', 'price_history', 'retailer_offers', 'retailer_products',
            'provider_logs', 'data_providers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
