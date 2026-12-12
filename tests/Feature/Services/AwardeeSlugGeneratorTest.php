<?php

use App\Contracts\AwardeeSlugGenerator;
use App\Contracts\SlugGenerator;
use App\Models\Awardee;

beforeEach(function () {
    $this->generator = app(AwardeeSlugGenerator::class);
});

it('resolves the generic implementation for the awardees', function () {
    expect($this->generator)->toBeInstanceOf(SlugGenerator::class)
        ->and(app(AwardeeSlugGenerator::class))->toBe($this->generator);
});

it('transliterates the full name into a URL segment per постанова КМУ № 55', function () {
    expect($this->generator->slugify('Шевченко Тарас Григорович'))->toBe('shevchenko-taras-hryhorovych')
        ->and($this->generator->slugify('Ґанжа Іван Петрович'))->toBe('ganzha-ivan-petrovych')
        ->and($this->generator->slugify('Згорани Андрій Іванович'))->toBe('zghorany-andrii-ivanovych')
        ->and($this->generator->slugify('Юрій Якович'))->toBe('yurii-yakovych');
});

it('falls back to the awardee slug for a name without transliterable characters', function () {
    expect($this->generator->slugify('—'))->toBe('awardee');
});

it('makes the awardee slug unique', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Шевченко Тарас Григорович']);
    $sameSlugAwardee = Awardee::factory()->create(['full_name' => 'Шевченко Тарас Григорович']);

    expect($this->generator->uniqueSlug('Шевченко Тарас Григорович', $awardee))->toBe('shevchenko-taras-hryhorovych')
        ->and($sameSlugAwardee->slug)->toBe('shevchenko-taras-hryhorovych-2')
        ->and($this->generator->uniqueSlug('Шевченко Тарас Григорович'))->toBe('shevchenko-taras-hryhorovych-3');
});
