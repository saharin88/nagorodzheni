<?php

use App\Models\Award;

it('generates a transliterated slug when the award is created', function () {
    $award = Award::factory()->create(['name' => 'Орден Богдана Хмельницького ІІІ ступеня']);

    expect($award->slug)->toBe('orden-bohdana-khmelnytskoho-iii-stupenia');
});

it('keeps the slug that is provided explicitly', function () {
    $award = Award::factory()->create(['name' => 'Герой України', 'slug' => 'hero']);

    expect($award->slug)->toBe('hero');
});

it('adds a numeric suffix when the transliterated name is already taken', function () {
    Award::factory()->create(['name' => 'Герой України', 'slug' => 'heroi-ukrainy']);

    $sameSlugAward = Award::factory()->create(['name' => 'ГЕРОЙ УКРАЇНИ']);
    $thirdAward = Award::factory()->create(['name' => 'Герой  України']);

    expect($sameSlugAward->slug)->toBe('heroi-ukrainy-2')
        ->and($thirdAward->slug)->toBe('heroi-ukrainy-3');
});

it('does not change the slug when the award is renamed', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    $award->update(['name' => 'Орден Богдана Хмельницького']);

    expect($award->refresh()->slug)->toBe('heroi-ukrainy');
});

it('generates a new slug when the stored one is cleared', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    $award->update(['slug' => null]);

    expect($award->refresh()->slug)->toBe('heroi-ukrainy');
});

it('uses the slug as the route key', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    expect($award->getRouteKeyName())->toBe('slug')
        ->and($award->getRouteKey())->toBe('heroi-ukrainy');
});
