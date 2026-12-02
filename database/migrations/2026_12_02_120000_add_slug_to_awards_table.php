<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // The column is added as nullable on purpose: the awards that already exist have
        // to be filled before the NOT NULL constraint and the unique index can be applied.
        Schema::table('awards', function (Blueprint $table) {
            $table->string('slug')->nullable()->after('name');
        });

        $this->fillSlugs();

        Schema::table('awards', function (Blueprint $table) {
            $table->string('slug')->nullable(false)->change();
            $table->unique('slug');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The unique index is dropped in a separate call: on SQLite the table is rebuilt
        // when a column is dropped, and an index on that column blocks the rebuild.
        Schema::table('awards', function (Blueprint $table) {
            $table->dropUnique(['slug']);
        });

        Schema::table('awards', function (Blueprint $table) {
            $table->dropColumn('slug');
        });
    }

    /**
     * Give every existing award a unique slug, so that the column can be made NOT NULL.
     */
    private function fillSlugs(): void
    {
        /** @var array<string, true> $takenSlugs */
        $takenSlugs = [];

        DB::table('awards')
            ->select(['id', 'name'])
            ->chunkById(200, function (Collection $awards) use (&$takenSlugs): void {
                foreach ($awards as $award) {
                    $slug = $this->uniqueSlug((string) $award->name, $takenSlugs);
                    $takenSlugs[$slug] = true;

                    DB::table('awards')
                        ->where('id', $award->id)
                        ->update(['slug' => $slug]);
                }
            });
    }

    /**
     * Build a slug no other award has taken yet.
     *
     * The policy is deliberately duplicated here instead of being delegated to
     * App\Services\AbstractSlugGenerator: a migration has to keep producing the same
     * result no matter how the application code changes afterwards.
     *
     * @param  array<string, true>  $takenSlugs
     */
    private function uniqueSlug(string $name, array $takenSlugs): string
    {
        $base = rtrim(Str::substr(Str::slug($name, '-', 'uk'), 0, 200), '-');

        if ($base === '') {
            $base = 'award';
        }

        $slug = $base;
        $suffix = 2;

        while (isset($takenSlugs[$slug])) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
};
