<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ai_feedback') && !Schema::hasColumn('ai_feedback', 'normalized_merchant')) {
            Schema::table('ai_feedback', function (Blueprint $table) {
                $table->string('normalized_merchant', 191)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ai_feedback') && Schema::hasColumn('ai_feedback', 'normalized_merchant')) {
            Schema::table('ai_feedback', function (Blueprint $table) {
                $table->dropIndex(['normalized_merchant']);
                $table->dropColumn('normalized_merchant');
            });
        }
    }
};
