<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** An event can have a colour the user picked (one of the app's palette names); null means "pick one from its id". */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('color', 16)->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('color');
        });
    }
};
