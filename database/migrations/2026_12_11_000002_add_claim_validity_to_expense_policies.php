<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('expense_policies', function (Blueprint $table) {
            $table->unsignedSmallInteger('validity_days')->default(config('claims.validity_days'));
            $table->string('date_violation_action', 10)->default(config('claims.date_violation_action'));
        });
    }

    public function down(): void
    {
        Schema::table('expense_policies', fn (Blueprint $table) => $table->dropColumn(['validity_days', 'date_violation_action']));
    }
};
