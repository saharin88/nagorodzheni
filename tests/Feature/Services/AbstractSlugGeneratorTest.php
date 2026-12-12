<?php

use App\Contracts\SlugGenerator;
use App\Contracts\UkrainianTransliterator;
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
    string $sourceColumn = 'name',
): AbstractSlugGenerator {
    return new class($modelClass, $column, $fallback, $maxLength, $sourceColumn, app(UkrainianTransliterator::class)) extends AbstractSlugGenerator
    {
        /**
         * @param  class-string<Model>  $modelClass
         */
        public function __construct(
            private readonly string $configuredModel,
            private readonly string $configuredColumn,
            private readonly string $configuredFallback,
            private readonly int $configuredMaxLength,
            private readonly string $configuredSourceColumn,
            UkrainianTransliterator $transliterator,
        ) {
            parent::__construct($transliterator);
        }

        public function sourceColumn(): string
        {
            return $this->configuredSourceColumn;
        }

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
    expect(slugGenerator()->uniqueSlug('Герой України'))->toBe('heroi-ukrainy');
});

it('appends a numeric suffix to a slug that is taken', function () {
    Award::factory()->create(['name' => 'Герой України']);

    expect(slugGenerator()->uniqueSlug('ГЕРОЙ УКРАЇНИ'))->toBe('heroi-ukrainy-2');
});

it('skips the suffixes that are taken already', function () {
    Award::factory()->create(['slug' => 'heroi-ukrainy']);
    Award::factory()->create(['slug' => 'heroi-ukrainy-2']);
    Award::factory()->create(['slug' => 'heroi-ukrainy-4']);

    expect(slugGenerator()->uniqueSlug('Герой України'))->toBe('heroi-ukrainy-3');
});

it('does not add a suffix for a slug that only shares the prefix', function () {
    Award::factory()->create(['slug' => 'heroi-ukrainy-extra']);

    expect(slugGenerator()->uniqueSlug('Герой України'))->toBe('heroi-ukrainy');
});

it('ignores the record that keeps its own slug', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);
    Award::factory()->create(['slug' => 'heroi-ukrainy-2']);

    expect(slugGenerator()->uniqueSlug('Герой України', $award))->toBe('heroi-ukrainy');
});

it('ignores a record that has no key yet', function () {
    Award::factory()->create(['slug' => 'heroi-ukrainy']);

    expect(slugGenerator()->uniqueSlug('Герой України', new Award))->toBe('heroi-ukrainy-2');
});

it('checks the uniqueness against the column it is configured with', function () {
    Award::factory()->create(['name' => 'Герой України']);

    expect(slugGenerator()->uniqueSlug('Герой України'))->toBe('heroi-ukrainy-2')
        ->and(slugGenerator(column: 'name')->uniqueSlug('Герой України'))->toBe('heroi-ukrainy');
});

it('works for another model than the awards', function () {
    Decree::factory()->create(['number' => 'ukaz-2026']);

    expect(slugGenerator(Decree::class, column: 'number')->uniqueSlug('Указ 2026'))
        ->toBe('ukaz-2026-2');
});

it('rebuilds the stored slugs that no longer match the source', function () {
    $award = Award::factory()->create(['name' => 'Герой України', 'slug' => 'heroy-ukrayiny']);
    $otherAward = Award::factory()->create([
        'name' => 'Орден Богдана Хмельницького',
        'slug' => 'orden-bohdana-khmelnytskoho',
    ]);

    $result = slugGenerator()->resync();

    expect($award->refresh()->slug)->toBe('heroi-ukrainy')
        ->and($otherAward->refresh()->slug)->toBe('orden-bohdana-khmelnytskoho')
        ->and($result['checked'])->toBe(2)
        ->and($result['updated'])->toBe(1)
        ->and($result['samples'])->toBe([
            ['id' => $award->getKey(), 'from' => 'heroy-ukrayiny', 'to' => 'heroi-ukrainy'],
        ]);
});

it('hands the suffixes of a rebuild the way a new record gets them', function () {
    $firstAward = Award::factory()->create(['name' => 'Герой України', 'slug' => 'first']);
    $secondAward = Award::factory()->create(['name' => 'ГЕРОЙ УКРАЇНИ', 'slug' => 'second']);

    slugGenerator()->resync();

    expect($firstAward->refresh()->slug)->toBe('heroi-ukrainy')
        ->and($secondAward->refresh()->slug)->toBe('heroi-ukrainy-2');
});

it('keeps a slug a rebuild does not change', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    $result = slugGenerator()->resync();

    expect($result['updated'])->toBe(0)
        ->and($result['samples'])->toBe([])
        ->and($award->refresh()->slug)->toBe('heroi-ukrainy');
});

it('writes nothing on a dry run of a rebuild', function () {
    $award = Award::factory()->create(['name' => 'Герой України', 'slug' => 'heroy-ukrayiny']);

    $result = slugGenerator()->resync(dryRun: true);

    expect($award->refresh()->slug)->toBe('heroy-ukrayiny')
        ->and($result['updated'])->toBe(1)
        ->and($result['samples'])->toHaveCount(1);
});
