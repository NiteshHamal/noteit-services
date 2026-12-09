<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A page can have a coloured cover band above its icon and title (one of the app's palette names). */
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->string('cover', 16)->nullable()->after('icon');
        });
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->dropColumn('cover');
        });
    }
};
