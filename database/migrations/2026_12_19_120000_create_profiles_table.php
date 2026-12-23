<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A profile describes a person, while the registry keeps one awardee record
     * per award conferred, so the awardee_profile pivot points every record of
     * the person at the same profile: an award record holds one profile, while
     * a profile is shared by all award records of the person.
     */
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->string('title')->collation('UKRAINIAN_CI');
            $table->text('bio')->nullable();
            // Either a URL of an external image or a path on the public disk.
            $table->string('photo', 2048)->nullable();
            // The Wikipedia article the biography was generated from, linked from its end.
            $table->string('wikipedia_url', 2048)->nullable();
            $table->boolean('is_published')->default(false);
            $table->boolean('is_ai_generated')->default(false);
            $table->timestamps();

            $table->index('title');
        });

        Schema::create('awardee_profile', function (Blueprint $table) {
            $table->foreignId('awardee_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('profile_id')
                ->constrained()
                ->cascadeOnDelete();
            // One profile per award record; the profile itself is shared.
            $table->unique('awardee_id');
            $table->index('profile_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('awardee_profile');
        Schema::dropIfExists('profiles');
    }
};
