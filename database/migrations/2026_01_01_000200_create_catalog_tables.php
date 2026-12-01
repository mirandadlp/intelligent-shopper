<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalog: categories, brands, retailers, retailer locations, products and variants.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('icon', 60)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['parent_id', 'sort_order']);
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 180)->unique();
            $table->string('website', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('retailers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 180)->unique();
            $table->string('domain', 190)->unique();
            $table->string('logo_url', 500)->nullable();
            $table->char('country_code', 2)->default('US');
            $table->char('currency', 3)->default('USD');
            $table->boolean('is_authorized')->default(true)->comment('Authorized/official seller for the brands it carries');
            $table->boolean('is_marketplace')->default(false);
            $table->boolean('has_online')->default(true);
            $table->boolean('has_in_store')->default(false);
            $table->boolean('offers_pickup')->default(false);
            $table->boolean('offers_same_day')->default(false);
            $table->boolean('ships_internationally')->default(false);
            $table->json('ships_to')->nullable()->comment('ISO country codes the retailer ships to');
            $table->decimal('free_shipping_threshold', 12, 2)->nullable();
            $table->decimal('standard_shipping_cost', 12, 2)->nullable();
            $table->string('loyalty_program', 160)->nullable();
            $table->string('affiliate_network', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['country_code', 'is_active']);
        });

        Schema::create('retailer_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retailer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('address_line', 255)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->char('country_code', 2);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('offers_pickup')->default(false);
            $table->boolean('offers_same_day')->default(false);
            $table->string('external_id', 120)->nullable();
            $table->timestamps();
            $table->unique(['retailer_id', 'external_id']);
            $table->index(['country_code', 'region', 'city']);
            $table->index('postal_code');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 120)->nullable();
            $table->string('sku', 120)->nullable();
            $table->string('gtin', 20)->nullable()->comment('UPC/EAN/ISBN');
            $table->string('mpn', 120)->nullable();
            $table->text('description')->nullable();
            $table->string('image_url', 1000)->nullable();
            $table->string('fingerprint', 64)->unique()->comment('Normalized identity hash used for deduplication across users');
            $table->char('reference_currency', 3)->default('USD');
            // Summary columns maintained by the monitoring service (reference currency).
            $table->decimal('lowest_price', 12, 2)->nullable();
            $table->decimal('reference_price', 12, 2)->nullable()->comment('Original / list price');
            $table->foreignId('lowest_offer_retailer_id')->nullable()->constrained('retailers')->nullOnDelete();
            $table->decimal('lowest_recorded_price', 12, 2)->nullable();
            $table->timestamp('lowest_recorded_at')->nullable();
            $table->decimal('highest_recorded_price', 12, 2)->nullable();
            $table->string('availability', 30)->default('unknown');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_price_change_at')->nullable();
            $table->decimal('last_price_change_pct', 7, 2)->nullable();
            $table->timestamp('next_check_at')->nullable();
            $table->string('monitoring_frequency', 20)->default('daily');
            $table->string('monitoring_status', 20)->default('pending');
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index('gtin');
            $table->index('mpn');
            $table->index(['next_check_at', 'monitoring_status']);
            $table->index('name');
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('size', 60)->nullable();
            $table->string('color', 60)->nullable();
            $table->string('condition', 20)->default('new');
            $table->decimal('pack_quantity', 10, 2)->default(1);
            $table->string('unit', 20)->nullable()->comment('e.g. oz, ml, g, count');
            $table->string('sku', 120)->nullable();
            $table->string('gtin', 20)->nullable();
            $table->string('signature', 64)->comment('hash of normalized size/color/condition/pack');
            $table->timestamps();
            $table->unique(['product_id', 'signature']);
            $table->index('gtin');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('retailer_locations');
        Schema::dropIfExists('retailers');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
    }
};
