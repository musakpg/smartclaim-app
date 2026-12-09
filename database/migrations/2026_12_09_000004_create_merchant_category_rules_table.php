<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('merchant_category_rules')) {
            Schema::create('merchant_category_rules', function (Blueprint $table) {
                $table->id();
                $table->string('normalized_merchant', 191)->unique();
                $table->string('merchant_label', 191);
                $table->unsignedBigInteger('category_id');
                $table->unsignedInteger('support_count')->default(2);
                $table->timestamp('last_confirmed_at')->nullable();
                $table->timestamps();
                $table->foreign('category_id')->references('id')->on('categories')->cascadeOnDelete();
                $table->index(['category_id', 'support_count']);
            });
        }

        if (!Schema::hasTable('provider_health_events')) {
            Schema::create('provider_health_events', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 40);
                $table->string('operation', 60);
                $table->string('status', 20);
                $table->unsignedInteger('latency_ms')->nullable();
                $table->boolean('fallback_used')->default(false);
                $table->boolean('is_demo')->nullable()->index();
                $table->timestamps();
                $table->index(['provider', 'created_at']);
                $table->index(['status', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_health_events');
        Schema::dropIfExists('merchant_category_rules');
    }
};
