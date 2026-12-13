<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The decrees of the President of Ukraine.
 *
 * The columns that later migrations added live here as well: the database is
 * shipped as a whole by a single developer, so the schema stays one readable
 * definition per table instead of a replay of every change that led to it.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('decrees', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->date('date')->index();
            $table->string('url');
            // The decree confers the title of Hero of Ukraine; the list of decrees
            // marks it with a star and filters by this flag.
            $table->boolean('is_hero')->default(false);
            // The decree only amends other decrees and confers no award itself. The
            // flag keeps it out of the awardee statistics while its amendment
            // records stay in place.
            $table->boolean('is_amendment')->default(false)->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('decrees');
    }
};
