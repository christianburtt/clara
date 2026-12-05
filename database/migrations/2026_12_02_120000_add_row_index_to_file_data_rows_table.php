<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('file_data_rows', function (Blueprint $table) {
            // Clara T. reassembles records by scanning a file's cells in row order.
            $table->index(['saved_file_id', 'row_number']);
        });
    }

    public function down(): void
    {
        Schema::table('file_data_rows', function (Blueprint $table) {
            $table->dropIndex(['saved_file_id', 'row_number']);
        });
    }
};
