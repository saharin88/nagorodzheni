<?php

use App\Contracts\SlugGenerator;
use App\Models\Award;
use App\Models\Decree;
use App\Services\AbstractSlugGenerator;
use Illuminate\Database\Eloquent\Model;

/**
 * The abstract generator is configured through small hooks, so a test implementation
 * proves that the policy itself is entity-agnostic.
 *
 * @param  class-string<Model>  $modelClass
 */
function slugGenerator(
    string $modelClass = Award::class,
    string $column = 'slug',
    string $fallback = SlugGenerator::DEFAULT_FALLBACK,
    int $maxLength = 200,
): AbstractSlugGenerator {
    return new class($modelClass, $column, $fallback, $maxLength) extends AbstractSlugGenerator
    {
        /**
         * @param  class-string<Model>  $modelClass
         */
        public function __construct(
            private readonly string $configuredModel,
            private readonly string $configuredColumn,
            private readonly string $configuredFallback,
            private readonly int $configuredMaxLength,
        ) {}

        protected function modelClass(): string
        {
            return $this->configuredModel;
        }

        protected function column(): string
        {
            return $this->configuredColumn;
        }

        protected function fallback(): string
        {
            return $this->configuredFallback;
        }

        protected function maxLength(): int
        {
            return $this->configuredMaxLength;
        }
    };
}

it('falls back to the default slug when the source has nothing to transliterate', function () {
    expect(SlugGenerator::DEFAULT_FALLBACK)->toBe('slug')
        ->and(slugGenerator()->slugify('—'))->toBe('slug')
        ->and(slugGenerator()->slugify(''))->toBe('slug');
});

it('uses the fallback it is configured with', function () {
    expect(slugGenerator(fallback: 'award')->slugify('—'))->toBe('award');
});

it('trims the surrounding separators of the slug', function () {
    expect(slugGenerator()->slugify('  «Золоте серце»  '))->toBe('zolote-sertse');
});

it('limits the length of the slug, so that a numeric suffix still fits the column', function () {
    expect(slugGenerator(maxLength: 10)->slugify('Орден Богдана Хмельницького'))->toBe('orden-bohd')
        ->and(slugGenerator()->slugify(str_repeat('а', 500)))->toHaveLength(200);
});

it('leaves a slug that nobody uses unchanged', function () {
    expect(slugGenerator()->uniqueSlug('Герой України'))->toBe('heroy-ukrayiny');
});

it('appends a numeric suffix to a slug that is taken', function () {
    Award::factory()->create(['name' => 'Герой України']);

    expect(slugGenerator()->uniqueSlug('ГЕРОЙ УКРАЇНИ'))->toBe('heroy-ukrayiny-2');
});

it('skips the suffixes that are taken already', function () {
    Award::factory()->create(['slug' => 'heroy-ukrayiny']);
    Award::factory()->create(['slug' => 'heroy-ukrayiny-2']);
    Award::factory()->create(['slug' => 'heroy-ukrayiny-4']);

    expect(slugGenerator()->uniqueSlug('Герой України'))->toBe('heroy-ukrayiny-3');
});

it('does not add a suffix for a slug that only shares the prefix', function () {
    Award::factory()->create(['slug' => 'heroy-ukrayiny-extra']);

    expect(slugGenerator()->uniqueSlug('Герой України'))->toBe('heroy-ukrayiny');
});

it('ignores the record that keeps its own slug', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);
    Award::factory()->create(['slug' => 'heroy-ukrayiny-2']);

    expect(slugGenerator()->uniqueSlug('Герой України', $award))->toBe('heroy-ukrayiny');
});

it('ignores a record that has no key yet', function () {
    Award::factory()->create(['slug' => 'heroy-ukrayiny']);

    expect(slugGenerator()->uniqueSlug('Герой України', new Award))->toBe('heroy-ukrayiny-2');
});

it('checks the uniqueness against the column it is configured with', function () {
    Award::factory()->create(['name' => 'Герой України']);

    expect(slugGenerator()->uniqueSlug('Герой України'))->toBe('heroy-ukrayiny-2')
        ->and(slugGenerator(column: 'name')->uniqueSlug('Герой України'))->toBe('heroy-ukrayiny');
});

it('works for another model than the awards', function () {
    Decree::factory()->create(['number' => 'ukaz-2026']);

    expect(slugGenerator(Decree::class, column: 'number')->uniqueSlug('Указ 2026'))
        ->toBe('ukaz-2026-2');
});
