<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('vehicles')) return;
        Schema::table('vehicles', function (Blueprint $table) {
            if (!Schema::hasColumn('vehicles', 'pending_roadtax_expiry')) {
                $table->date('pending_roadtax_expiry')->nullable();
            }
            if (!Schema::hasColumn('vehicles', 'pending_roadtax_document_path')) {
                $table->string('pending_roadtax_document_path')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('vehicles')) return;
        Schema::table('vehicles', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('vehicles', 'pending_roadtax_expiry')) $columns[] = 'pending_roadtax_expiry';
            if (Schema::hasColumn('vehicles', 'pending_roadtax_document_path')) $columns[] = 'pending_roadtax_document_path';
            if ($columns) $table->dropColumn($columns);
        });
    }
};
