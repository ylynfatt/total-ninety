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
        Schema::table('games', function (Blueprint $table) {
            // Third bracket coordinate, alongside round and bracket_position:
            // which half of a multi-bracket knockout the game sits in
            // ('winners', 'losers', 'grand_final' — see BracketType).
            //
            // Null means the stage has a single bracket, which covers every
            // existing game: non-bracket formats and single elimination alike.
            // Leaving those null keeps the current (round, bracket_position)
            // coordinate and every query over it working untouched.
            //
            // Deliberately no new index. The existing
            // (stage_id, round, bracket_position) index already narrows to the
            // one or two rows sharing a slot, and a stage holds at most 2n-2
            // bracket games, so filtering bracket on top of it costs nothing.
            // A (stage_id, bracket, round, bracket_position) index would
            // duplicate that one's leading column without serving a distinct
            // query.
            $table->string('bracket')->nullable()->after('bracket_position');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Dropping the column discards which bracket each double-elimination game
     * belonged to, which cannot be recovered from the remaining coordinates.
     * Single-elimination and non-bracket stages are unaffected, since their
     * games leave the column null. Prefer a forward fix in production.
     */
    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('bracket');
        });
    }
};
