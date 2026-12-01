<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('icon', 60)->nullable();
            $table->string('color', 20)->nullable();
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::create('wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wishlist_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('preferred_size', 60)->nullable();
            $table->string('preferred_color', 60)->nullable();
            $table->string('preferred_condition', 20)->default('new');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('known_price', 12, 2)->nullable()->comment('Price the user entered manually');
            $table->decimal('target_price', 12, 2)->nullable();
            $table->decimal('max_price', 12, 2)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->date('desired_purchase_date')->nullable();
            $table->json('preferred_retailer_ids')->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('source_url', 2000)->nullable();
            $table->text('notes')->nullable();
            $table->string('monitoring_frequency', 20)->default('daily');
            $table->string('status', 20)->default('active')->comment('active|paused|purchased');
            // Cached per-user evaluation (refreshed by WishlistItemEvaluator)
            $table->foreignId('best_offer_id')->nullable();
            $table->decimal('best_price', 12, 2)->nullable();
            $table->decimal('best_checkout_price', 12, 2)->nullable();
            $table->decimal('best_effective_price', 12, 2)->nullable();
            $table->decimal('best_cashback_amount', 12, 2)->nullable();
            $table->decimal('best_cashback_rate', 6, 2)->nullable();
            $table->decimal('reference_price', 12, 2)->nullable();
            $table->decimal('discount_pct', 6, 2)->nullable();
            $table->decimal('savings_amount', 12, 2)->nullable();
            $table->decimal('target_gap_pct', 8, 2)->nullable()->comment('% above target (negative = below target)');
            $table->boolean('has_promo_code')->default(false);
            $table->boolean('has_free_shipping')->default(false);
            $table->string('deal_indicator', 40)->nullable();
            $table->string('recommendation', 40)->nullable();
            $table->text('recommendation_reason')->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamp('purchased_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'product_id', 'product_variant_id'], 'wishlist_items_user_product_variant_unique');
            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'best_effective_price']);
            $table->index(['user_id', 'discount_pct']);
        });

        Schema::create('price_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wishlist_item_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30)->comment('target_price|percent_drop|restock|any_drop');
            $table->decimal('threshold_price', 12, 2)->nullable();
            $table->decimal('threshold_pct', 5, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_triggered_at')->nullable();
            $table->decimal('last_triggered_price', 12, 2)->nullable();
            $table->timestamps();
            $table->unique(['wishlist_item_id', 'type']);
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wishlist_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('retailer_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('price_paid', 12, 2);
            $table->char('currency', 3)->default('USD');
            $table->decimal('reference_price', 12, 2)->nullable();
            $table->decimal('savings_amount', 12, 2)->nullable();
            $table->string('promo_code_used', 80)->nullable();
            $table->decimal('cashback_expected', 12, 2)->nullable();
            $table->date('purchased_on');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'purchased_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('price_alerts');
        Schema::dropIfExists('wishlist_items');
        Schema::dropIfExists('wishlists');
    }
};
