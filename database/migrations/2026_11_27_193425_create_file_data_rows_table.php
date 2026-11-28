<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_data_rows', function (Blueprint $table) {
            $table->id();
            $table->integer('row_number')->nullable();
            $table->string('value')->nullable();
            $table->foreignId('file_header_id');
            $table->foreignId('saved_file_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_data_rows');
    }
};
