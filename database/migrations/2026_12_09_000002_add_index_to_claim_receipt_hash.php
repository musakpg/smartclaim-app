<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('claims') && Schema::hasColumn('claims', 'receipt_image_hash')) {
            Schema::table('claims', function (Blueprint $table) {
                $table->index('receipt_image_hash', 'claims_receipt_image_hash_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('claims')) {
            Schema::table('claims', function (Blueprint $table) {
                $table->dropIndex('claims_receipt_image_hash_index');
            });
        }
    }
};
