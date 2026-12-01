<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('currency', 3)->default('USD');
            $table->char('country_code', 2)->default('US');
            $table->string('region', 120)->nullable()->comment('State / province code');
            $table->string('city', 120)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('tax_rate_override', 6, 3)->nullable()->comment('Percent; overrides regional estimate');
            $table->json('memberships')->nullable()->comment('Retailer IDs where the user holds a membership/loyalty account');
            $table->json('first_time_customer_at')->nullable()->comment('Retailer IDs where user would be a first-time customer');
            $table->string('default_monitoring_frequency', 20)->default('daily');
            $table->string('theme', 10)->default('dark');
            $table->string('wishlist_view', 10)->default('cards');
            // Notification preferences
            $table->string('notification_mode', 20)->default('immediate')->comment('immediate|daily_digest|weekly_digest');
            $table->boolean('notify_in_app')->default(true);
            $table->boolean('notify_email')->default(false);
            $table->decimal('min_price_drop_pct', 5, 2)->default(5);
            $table->time('quiet_hours_start')->nullable();
            $table->time('quiet_hours_end')->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->json('notification_types')->nullable()->comment('Enabled notification type keys; null = all');
            $table->timestamp('last_digest_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('user_retailer_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('retailer_id')->constrained()->cascadeOnDelete();
            $table->string('preference', 12)->comment('preferred|excluded');
            $table->timestamps();
            $table->unique(['user_id', 'retailer_id']);
        });

        Schema::create('saved_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('context', 30)->comment('wishlist|offers|discover|promotions');
            $table->string('name', 120);
            $table->json('filters');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'context', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_filters');
        Schema::dropIfExists('user_retailer_preferences');
        Schema::dropIfExists('user_preferences');
    }
};
