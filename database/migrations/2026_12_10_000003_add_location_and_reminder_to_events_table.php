<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Where an event is, and how many minutes before it starts to remind the user (null: no reminder). */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('location', 200)->nullable()->after('description');
            $table->unsignedSmallInteger('reminder_minutes')->nullable()->after('all_day');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['location', 'reminder_minutes']);
        });
    }
};
