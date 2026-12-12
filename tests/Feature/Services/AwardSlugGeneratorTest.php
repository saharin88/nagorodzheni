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
    expect($this->generator->slugify('Герой України'))->toBe('heroi-ukrainy')
        ->and($this->generator->slugify('Орден Богдана Хмельницького ІІІ ступеня'))->toBe('orden-bohdana-khmelnytskoho-iii-stupenia');
});
it('falls back to the award slug for a name without transliterable characters', function () {
    expect($this->generator->slugify('—'))->toBe('award');
});
it('makes the award slug unique', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);
    $sameSlugAward = Award::factory()->create(['name' => 'ГЕРОЙ УКРАЇНИ']);
    expect($this->generator->uniqueSlug('Герой України', $award))->toBe('heroi-ukrainy')
        ->and($sameSlugAward->slug)->toBe('heroi-ukrainy-2')
        ->and($this->generator->uniqueSlug('ГЕРОЙ УКРАЇНИ'))->toBe('heroi-ukrainy-3');
});
