<?php

use App\Models\Awardee;
use Illuminate\Support\Facades\Schema;

it('indexes the awardees rank column', function () {
    $indexes = collect(Schema::getIndexes('awardees'));

    expect($indexes->contains(
        fn (array $index): bool => $index['name'] === 'awardees_rank_index'
            && $index['columns'] === ['rank'],
    ))->toBeTrue();
});

it('collates the awardees rank column in the Ukrainian alphabet', function () {
    $rank = collect(Schema::getColumns('awardees'))->firstWhere('name', 'rank');

    expect($rank['collation'])->toBe('ukrainian_ci');
});

it('sorts the ranks in the Ukrainian alphabet', function () {
    foreach (['Інженера', 'Агронома', 'Кухаря', 'Їжака'] as $rank) {
        Awardee::factory()->create(['rank' => $rank]);
    }

    // The code-point order would put "І..." and "Ї..." before "А...".
    expect(Awardee::query()->orderBy('rank')->pluck('rank')->all())
        ->toBe(['Агронома', 'Інженера', 'Їжака', 'Кухаря']);
});
