<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The state awards the decrees confer.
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
        Schema::create('awards', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            // The kind of state award the Law of Ukraine "On State Awards of
            // Ukraine" defines, as an App\Enums\AwardType value.
            $table->string('type');
            // The public award page is addressed by the slug instead of the
            // sequential identifier. The observer fills it from the name when the
            // record is created and keeps it afterwards, so an existing address
            // does not break.
            $table->string('slug')->unique();
            // The hand-tuned order of the awards on the public pages.
            $table->integer('sort')->default(0);
            $table->string('image_path')->nullable();
            $table->text('description')->nullable();
            $table->date('established_date')->nullable();
            $table->string('legislation_path')->nullable();
            $table->string('legislation_url', 500)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('awards');
    }
};
