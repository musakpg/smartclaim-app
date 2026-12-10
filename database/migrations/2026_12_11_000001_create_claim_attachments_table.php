<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claim_attachments', function (Blueprint $table) {
            $table->id('attachment_id');
            $table->string('path', 255)->unique();
            $table->string('mime_type', 100);
            $table->string('original_name', 255)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->longText('content_base64');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_attachments');
    }
};
