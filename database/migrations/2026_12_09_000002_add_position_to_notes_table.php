<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pages keep an order among their siblings (drag to reorder in the sidebar).
     * Existing pages are numbered in the order they were created, which is how they were shown before.
     */
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->unsignedInteger('position')->default(0)->after('parent_id');
            $table->index(['user_id', 'parent_id', 'position']);
        });

        DB::table('notes')->update(['position' => DB::raw('id')]);
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'parent_id', 'position']);
            $table->dropColumn('position');
        });
    }
};
