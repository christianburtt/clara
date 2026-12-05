<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Constrain the parsed header and cell rows to their parent records so that
     * deleting a saved file (or a header) removes everything parsed from it.
     *
     * Orphaned rows left behind by earlier deletes are removed first, otherwise
     * the new constraints could not be created.
     */
    public function up(): void
    {
        DB::table('file_data_rows')
            ->whereNotIn('saved_file_id', DB::table('saved_files')->select('id'))
            ->orWhereNotIn('file_header_id', DB::table('file_headers')->select('id'))
            ->delete();

        DB::table('file_headers')
            ->whereNotIn('saved_file_id', DB::table('saved_files')->select('id'))
            ->delete();

        Schema::table('file_headers', function (Blueprint $table) {
            $table->foreign('saved_file_id')->references('id')->on('saved_files')->cascadeOnDelete();
        });

        Schema::table('file_data_rows', function (Blueprint $table) {
            $table->foreign('saved_file_id')->references('id')->on('saved_files')->cascadeOnDelete();
            $table->foreign('file_header_id')->references('id')->on('file_headers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('file_data_rows', function (Blueprint $table) {
            $table->dropForeign(['saved_file_id']);
            $table->dropForeign(['file_header_id']);
        });

        Schema::table('file_headers', function (Blueprint $table) {
            $table->dropForeign(['saved_file_id']);
        });
    }
};
