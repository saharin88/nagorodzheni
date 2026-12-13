<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The links between a decree that amends and the decrees it amends.
 *
 * The `decrees.is_amendment` flag that used to be added by the same migration is
 * declared in the create-decrees migration now.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('decree_amendments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('amending_decree_id')
                ->constrained('decrees')
                ->cascadeOnDelete();
            // The decrees that amend an awarding decree reach back to the years the
            // registry does not cover, so the target may be missing while its number
            // and date are still known.
            $table->foreignId('amended_decree_id')
                ->nullable()
                ->constrained('decrees')
                ->nullOnDelete();
            $table->string('amended_number', 20);
            $table->date('amended_date');
            $table->unsignedSmallInteger('positions_count')->default(0);
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->unique(['amending_decree_id', 'amended_number']);
            $table->index(['amended_decree_id', 'applied_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('decree_amendments');
    }
};
