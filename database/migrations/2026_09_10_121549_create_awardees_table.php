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
            $table->string('full_name');
            // The public awardee page is addressed by this value instead of the
            // sequential identifier, so that an address does not tell how many records
            // the registry holds. It is transliterated from the full name per
            // ДСТУ 9112:2021 once, when the record is created, and then kept.
            $table->string('slug')->unique();
            $table->string('rank')->index();
            $table->boolean('is_posthumous')->default(false);
            $table->timestamps();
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
