<?php

use App\Models\Awardee;

it('generates a transliterated slug when the awardee is created', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Кумов Ігор Миколайович']);

    expect($awardee->slug)->toBe('kumov-ihor-mykolaiovych');
});

it('keeps the slug that is provided explicitly', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Кумов Ігор Миколайович', 'slug' => 'kumov']);

    expect($awardee->slug)->toBe('kumov');
});

it('adds a numeric suffix when the transliterated name is already taken', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Кумов Ігор Миколайович']);
    $sameNameAwardee = Awardee::factory()->create(['full_name' => 'Кумов Ігор Миколайович']);
    $thirdAwardee = Awardee::factory()->create(['full_name' => 'Кумов  Ігор Миколайович']);

    expect($awardee->slug)->toBe('kumov-ihor-mykolaiovych')
        ->and($sameNameAwardee->slug)->toBe('kumov-ihor-mykolaiovych-2')
        ->and($thirdAwardee->slug)->toBe('kumov-ihor-mykolaiovych-3');
});

it('does not change the slug when the name is filled later', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Кумова Ігоря Миколайовича']);

    $awardee->update(['full_name_nominative' => 'Кумов Ігор Миколайович']);

    expect($awardee->refresh()->slug)->toBe('kumova-ihoria-mykolaiovycha');
});

it('generates a new slug when the stored one is cleared', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Кумов Ігор Миколайович']);

    $awardee->update(['slug' => null]);

    expect($awardee->refresh()->slug)->toBe('kumov-ihor-mykolaiovych');
});

it('uses the slug as the route key', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Кумов Ігор Миколайович']);

    expect($awardee->getRouteKeyName())->toBe('slug')
        ->and($awardee->getRouteKey())->toBe('kumov-ihor-mykolaiovych');
});
