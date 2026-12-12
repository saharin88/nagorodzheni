<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sorts the awardee names in the Ukrainian alphabet on the database level.
 *
 * The collation is registered by AppServiceProvider as a PHP callback over
 * Collator('uk_UA'), because SQLite ships only BINARY, NOCASE and RTRIM. Once
 * the column itself carries it, the same order applies everywhere: ORDER BY
 * full_name, the cursor pagination comparisons of the awardee tables and the
 * B-tree keys of the index, which stops the full table re-sort on every page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('awardees', function (Blueprint $table): void {
            $table->string('full_name')->collation('UKRAINIAN_CI')->change();
        });

        // The orders cursor pagination compares by this index instead of sorting
        // the whole table, so it must hold the collated keys.
        Schema::table('awardees', function (Blueprint $table): void {
            $table->index('full_name');
        });
    }

    public function down(): void
    {
        Schema::table('awardees', function (Blueprint $table): void {
            $table->dropIndex(['full_name']);
        });

        Schema::table('awardees', function (Blueprint $table): void {
            $table->string('full_name')->change();
        });
    }
};
