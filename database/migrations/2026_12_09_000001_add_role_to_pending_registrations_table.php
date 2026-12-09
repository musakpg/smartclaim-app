<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pending_registrations') && !Schema::hasColumn('pending_registrations', 'role')) {
            Schema::table('pending_registrations', function (Blueprint $table) {
                $table->string('role')->default('Staff');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pending_registrations') && Schema::hasColumn('pending_registrations', 'role')) {
            Schema::table('pending_registrations', function (Blueprint $table) {
                $table->dropColumn('role');
            });
        }
    }
};
