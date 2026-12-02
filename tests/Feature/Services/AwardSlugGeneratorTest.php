<?php

use App\Contracts\AwardSlugGenerator;
use App\Contracts\SlugGenerator;
use App\Models\Award;

beforeEach(function () {
    $this->generator = app(AwardSlugGenerator::class);
});
it('resolves the generic implementation for the awards', function () {
    expect($this->generator)->toBeInstanceOf(SlugGenerator::class)
        ->and(app(AwardSlugGenerator::class))->toBe($this->generator);
});
it('transliterates the award name into a URL segment', function () {
    expect($this->generator->slugify('Герой України'))->toBe('heroy-ukrayiny')
        ->and($this->generator->slugify('Орден Богдана Хмельницького ІІІ ступеня'))->toBe('orden-bohdana-khmelnytskoho-iii-stupenia');
});
it('falls back to the award slug for a name without transliterable characters', function () {
    expect($this->generator->slugify('—'))->toBe('award');
});
it('makes the award slug unique', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);
    $sameSlugAward = Award::factory()->create(['name' => 'ГЕРОЙ УКРАЇНИ']);
    expect($this->generator->uniqueSlug('Герой України', $award))->toBe('heroy-ukrayiny')
        ->and($sameSlugAward->slug)->toBe('heroy-ukrayiny-2')
        ->and($this->generator->uniqueSlug('ГЕРОЙ УКРАЇНИ'))->toBe('heroy-ukrayiny-3');
});
