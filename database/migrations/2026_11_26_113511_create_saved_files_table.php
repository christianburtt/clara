<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_files', function (Blueprint $table) {
            $table->id();
            $table->string('original_name');
            $table->string('stored_name');
            $table->string('path');
            $table->string('size');
            $table->string('extension');
            $table->string('mime_type');
            $table->timestamps();

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_files');
    }
};
