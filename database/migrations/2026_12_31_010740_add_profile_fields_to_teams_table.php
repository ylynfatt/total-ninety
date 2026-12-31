<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            // Kit colours as 7-character hex ("#DA291C"), the form the colour
            // input and CSS both already speak, so nothing has to convert.
            $table->string('primary_colour', 7)->nullable()->after('logo');
            $table->string('secondary_colour', 7)->nullable()->after('primary_colour');

            // Club details. All optional — a pub-league team has a name and
            // little else, and should not be made to invent the rest.
            $table->string('city')->nullable()->after('home_ground');
            $table->string('country')->nullable()->after('city');
            $table->string('manager')->nullable()->after('country');
            $table->string('website')->nullable()->after('manager');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Safe to reverse: every column added here is optional and nothing else
     * derives from them, so dropping them loses only what was entered.
     */
    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn(['primary_colour', 'secondary_colour', 'city', 'country', 'manager', 'website']);
        });
    }
};
