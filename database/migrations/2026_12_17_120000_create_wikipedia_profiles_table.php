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
        Schema::create('wikipedia_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('awardee_id')
                ->constrained()
                ->cascadeOnDelete()
                ->unique();

            // The article identity and the stable revision that anchors the cached lead.
            $table->unsignedBigInteger('wiki_page_id')->nullable()->index();
            $table->string('wiki_title');
            $table->unsignedBigInteger('stable_rev_id')->nullable()->index();

            // The public lead shown on the awardee page.
            $table->text('extract')->nullable();
            $table->string('thumbnail_url', 2048)->nullable();
            $table->string('page_url', 2048);

            // The time the profile data was last refreshed successfully.
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wikipedia_profiles');
    }
};
