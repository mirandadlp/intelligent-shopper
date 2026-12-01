<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wishlist_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('title', 255);
            $table->text('body')->nullable();
            $table->json('data')->nullable();
            $table->string('action_url', 500)->nullable();
            $table->string('dedupe_key', 191);
            $table->string('severity', 10)->default('info')->comment('info|success|warning|danger');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->boolean('pending_digest')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'dedupe_key']);
            $table->index(['user_id', 'read_at']);
            $table->index(['pending_digest', 'user_id']);
        });

        Schema::create('monitoring_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('trigger', 20)->default('scheduled')->comment('scheduled|manual|import');
            $table->string('status', 20)->default('queued')->comment('queued|running|succeeded|partial|failed|skipped');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('offers_checked')->default(0);
            $table->unsignedSmallInteger('offers_updated')->default(0);
            $table->unsignedSmallInteger('observations_recorded')->default(0);
            $table->unsignedSmallInteger('notifications_created')->default(0);
            $table->text('error')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitoring_jobs');
        Schema::dropIfExists('notifications');
    }
};
