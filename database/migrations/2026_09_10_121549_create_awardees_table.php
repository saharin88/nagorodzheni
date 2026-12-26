<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The award records: who received which award under which decree.
 *
 * The columns and indexes that later migrations added live here as well: the
 * database is shipped as a whole by a single developer, so the schema stays one
 * readable definition per table instead of a replay of every change that led to
 * it.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('awardees', function (Blueprint $table) {
            $table->id();
            // A decree and an award are the only reason an award record exists, so a
            // record must never outlive either of them. The restriction turns the
            // domain rule into a schema guarantee: a decree or an award that still
            // has awardees cannot be deleted.
            $table->foreignId('decree_id')
                ->constrained()
                ->restrictOnDelete();
            $table->foreignId('award_id')
                ->constrained()
                ->restrictOnDelete();
            // The Ukrainian collation is registered by AppServiceProvider as a PHP
            // callback over Collator('uk_UA'), because SQLite ships only BINARY,
            // NOCASE and RTRIM. It applies to both the column and its B-tree keys,
            // so the code-point order no longer puts "І..." before "А...".
            $table->string('full_name')->collation('UKRAINIAN_CI');
            $table->string('full_name_nominative')->nullable()->collation('UKRAINIAN_CI');
            // A decree states the position, the title and the organisation in one
            // phrase, and the parser joins several phrases when the same person is
            // listed more than once, so the column is wider than a name. It keeps
            // its index: the rank filter groups by it and both awardee tables sort
            // by it.
            $table->string('rank', 500)->collation('UKRAINIAN_CI')->index();
            $table->boolean('is_posthumous')->default(false);
            $table->boolean('is_deprived')->default(false);
            // The public awardee page is addressed by this value instead of the
            // sequential identifier, so that an address does not tell how many records
            // the registry holds. It is transliterated from the full name per
            // ДСТУ 9112:2021 once, when the record is created, and then kept.
            $table->string('slug')->unique();
            $table->timestamps();

            // The decree index serves the restriction check of the foreign key and
            // the relation lookups; the name indexes back Ukrainian ordering,
            // exact nominative-name lookups and the cursor pagination.
            $table->index('decree_id');
            $table->index('full_name');
            $table->index('full_name_nominative');

            // The lists, the filters and the counters all narrow the awardees down
            // by decree, award and posthumous marker at once.
            $table->index(['decree_id', 'award_id', 'is_posthumous'], 'awardees_decree_award_posthumous_index');
            $table->index(['award_id', 'is_posthumous'], 'awardees_award_posthumous_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('awardees');
    }
};
