<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Notion-style pages: a note can sit inside another note (sub-page) and carry an emoji icon.
     * Deleting a page deletes its sub-pages.
     */
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('user_id')->constrained('notes')->cascadeOnDelete();
            $table->string('icon', 16)->nullable()->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('icon');
        });
    }
};
