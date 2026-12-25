<?php

use App\Contracts\AwardSorter;
use App\Models\Award;

it('moves the selected awards to the end of the sort order in their current order', function () {
    $firstAward = Award::factory()->create(['sort' => 10]);
    $secondAward = Award::factory()->create(['sort' => 20]);
    $thirdAward = Award::factory()->create(['sort' => 30]);
    $fourthAward = Award::factory()->create(['sort' => 40]);

    $moved = app(AwardSorter::class)->moveToEnd(collect([$fourthAward, $secondAward]));

    expect($moved)->toBe(2)
        ->and($firstAward->refresh()->sort)->toBe(10)
        ->and($thirdAward->refresh()->sort)->toBe(30)
        ->and($secondAward->refresh()->sort)->toBe(41)
        ->and($fourthAward->refresh()->sort)->toBe(42);
});

it('moves the selected awards past the last stored position even when one of them is already last', function () {
    $firstAward = Award::factory()->create(['sort' => 1]);
    $lastAward = Award::factory()->create(['sort' => 3]);

    $moved = app(AwardSorter::class)->moveToEnd(collect([$lastAward, $firstAward]));

    expect($moved)->toBe(2)
        ->and($firstAward->refresh()->sort)->toBe(4)
        ->and($lastAward->refresh()->sort)->toBe(5);
});

it('does nothing when no awards are selected', function () {
    Award::factory()->create(['sort' => 1]);

    expect(app(AwardSorter::class)->moveToEnd(collect()))->toBe(0)
        ->and(Award::query()->value('sort'))->toBe(1);
});

it('places an award right after the selected award', function () {
    $firstAward = Award::factory()->create(['sort' => 10]);
    $secondAward = Award::factory()->create(['sort' => 20]);
    $thirdAward = Award::factory()->create(['sort' => 30]);
    $fourthAward = Award::factory()->create(['sort' => 40]);

    $moved = app(AwardSorter::class)->placeAfter($fourthAward, $secondAward);

    expect($moved)->toBeTrue()
        ->and($firstAward->refresh()->sort)->toBe(0)
        ->and($secondAward->refresh()->sort)->toBe(1)
        ->and($fourthAward->refresh()->sort)->toBe(2)
        ->and($thirdAward->refresh()->sort)->toBe(3);
});

it('places an award after the last award', function () {
    $firstAward = Award::factory()->create(['sort' => 10]);
    $secondAward = Award::factory()->create(['sort' => 20]);
    $thirdAward = Award::factory()->create(['sort' => 30]);

    $moved = app(AwardSorter::class)->placeAfter($firstAward, $thirdAward);

    expect($moved)->toBeTrue()
        ->and($secondAward->refresh()->sort)->toBe(0)
        ->and($thirdAward->refresh()->sort)->toBe(1)
        ->and($firstAward->refresh()->sort)->toBe(2);
});

it('keeps the sort positions when the award already follows the selected one', function () {
    $firstAward = Award::factory()->create(['sort' => 10]);
    $secondAward = Award::factory()->create(['sort' => 20]);

    $moved = app(AwardSorter::class)->placeAfter($secondAward, $firstAward);

    expect($moved)->toBeFalse()
        ->and($firstAward->refresh()->sort)->toBe(10)
        ->and($secondAward->refresh()->sort)->toBe(20);
});

it('rejects placing an award after itself', function () {
    $award = Award::factory()->create(['sort' => 10]);

    expect(fn () => app(AwardSorter::class)->placeAfter($award, $award))
        ->toThrow(InvalidArgumentException::class, 'Нагороду не можна розмістити після самої себе.');
});

it('rejects placing an award after a missing award', function () {
    $award = Award::factory()->create(['sort' => 10]);
    $missingAward = (new Award)->forceFill(['id' => 999]);

    expect(fn () => app(AwardSorter::class)->placeAfter($award, $missingAward))
        ->toThrow(InvalidArgumentException::class, 'Обраної нагороди не існує.')
        ->and($award->refresh()->sort)->toBe(10);
});

it('rejects placing an award that does not exist yet', function () {
    $anchorAward = Award::factory()->create(['sort' => 10]);

    expect(fn () => app(AwardSorter::class)->placeAfter(Award::factory()->make(), $anchorAward))
        ->toThrow(InvalidArgumentException::class, 'Нагороди для розміщення не існує.')
        ->and($anchorAward->refresh()->sort)->toBe(10);
});

it('returns the award preceding the given award in the sort order', function () {
    $firstAward = Award::factory()->create(['sort' => 10]);
    $secondAward = Award::factory()->create(['sort' => 20]);
    $thirdAward = Award::factory()->create(['sort' => 30]);

    $sorter = app(AwardSorter::class);

    expect($sorter->precedingAward($secondAward)?->is($firstAward))->toBeTrue()
        ->and($sorter->precedingAward($thirdAward)?->is($secondAward))->toBeTrue()
        ->and($sorter->precedingAward($firstAward))->toBeNull();
});
