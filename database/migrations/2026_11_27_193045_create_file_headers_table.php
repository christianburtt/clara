<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_headers', function (Blueprint $table) {
            $table->id();
            $table->string('header_name');
            $table->integer('position');
            $table->foreignId('saved_file_id');
            $table->string('header_type');
            $table->timestamps();

            $table->index(['saved_file_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_headers');
    }
};
