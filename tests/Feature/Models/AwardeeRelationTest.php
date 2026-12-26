<?php

use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('stores the decree and the award on the awardee record', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();

    $awardee = $decree->awardees()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'rank' => 'капітан',
        'award_id' => $award->getKey(),
    ]);

    $this->assertDatabaseHas('awardees', [
        'id' => $awardee->getKey(),
        'decree_id' => $decree->getKey(),
        'award_id' => $award->getKey(),
        'full_name' => 'Іваненко Іван Іванович',
        'rank' => 'капітан',
        'is_posthumous' => false,
    ]);

    expect($awardee->decree->is($decree))->toBeTrue()
        ->and($awardee->award->is($award))->toBeTrue();
});

it('stores the posthumous flag on the awardee', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();

    $awardee = $decree->awardees()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'rank' => 'капітан',
        'award_id' => $award->getKey(),
        'is_posthumous' => true,
    ]);

    expect($awardee->is_posthumous)->toBeTrue()
        ->and($awardee->fresh()->is_posthumous)->toBeTrue();
});

it('stores the deprived flag on the awardee', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();

    $awardee = $decree->awardees()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'rank' => 'капітан',
        'award_id' => $award->getKey(),
        'is_deprived' => true,
    ]);

    expect($awardee->is_deprived)->toBeTrue()
        ->and($awardee->fresh()->is_deprived)->toBeTrue();
});

it('keeps the full namesakes of one decree as separate awardees', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();

    $attributes = [
        'full_name' => 'Іваненко Іван Іванович',
        'rank' => 'капітан',
        'award_id' => $award->getKey(),
    ];

    $firstAwardee = $decree->awardees()->create($attributes);
    $secondAwardee = $decree->awardees()->create($attributes);

    expect($decree->awardees()->count())->toBe(2)
        ->and($firstAwardee->isNot($secondAwardee))->toBeTrue();
});

it('stores the same person as a separate awardee per decree', function () {
    $firstDecree = Decree::factory()->create();
    $secondDecree = Decree::factory()->create();
    $firstAward = Award::factory()->create();
    $secondAward = Award::factory()->create();

    $firstAwardee = $firstDecree->awardees()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'rank' => 'капітан',
        'award_id' => $firstAward->getKey(),
    ]);
    $secondAwardee = $secondDecree->awardees()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'rank' => 'капітан',
        'award_id' => $secondAward->getKey(),
    ]);

    expect(Awardee::query()->where('full_name', 'Іваненко Іван Іванович')->count())->toBe(2)
        ->and($firstAwardee->decree->is($firstDecree))->toBeTrue()
        ->and($secondAwardee->decree->is($secondDecree))->toBeTrue();
});

it('selects awardees of a current award together with its historical predecessors in one query', function () {
    $currentAward = Award::factory()->create();
    $historicalAward = Award::factory()->create(['successor_id' => $currentAward->getKey()]);
    $otherAward = Award::factory()->create();

    $currentAwardee = Awardee::factory()->for($currentAward, 'award')->create();
    $historicalAwardee = Awardee::factory()->for($historicalAward, 'award')->create();
    $otherAwardee = Awardee::factory()->for($otherAward, 'award')->create();

    DB::enableQueryLog();

    $awardeeIds = Awardee::query()
        ->ofAwards([$currentAward->getKey()])
        ->pluck('id')
        ->all();

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($awardeeIds)->toEqualCanonicalizing([$currentAwardee->getKey(), $historicalAwardee->getKey()])
        ->and($awardeeIds)->not->toContain($otherAwardee->getKey())
        ->and($queries)->toHaveCount(1);
});

it('refuses to delete a decree that still has awardees', function () {
    $decree = Decree::factory()->create();
    $awardee = Awardee::factory()->create(['decree_id' => $decree->getKey()]);

    expect(fn () => $decree->delete())->toThrow(QueryException::class);

    expect(Decree::query()->whereKey($decree->getKey())->exists())->toBeTrue()
        ->and(Awardee::query()->whereKey($awardee->getKey())->exists())->toBeTrue();
});

it('refuses to delete an award that still has awardees', function () {
    $award = Award::factory()->create();
    $awardee = Awardee::factory()->for($award, 'award')->create();

    expect(fn () => $award->delete())->toThrow(QueryException::class);

    expect(Award::query()->whereKey($award->getKey())->exists())->toBeTrue()
        ->and(Awardee::query()->whereKey($awardee->getKey())->exists())->toBeTrue();
});

it('deletes a decree and an award that have no awardees', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();

    $decree->delete();
    $award->delete();

    expect(Decree::query()->whereKey($decree->getKey())->exists())->toBeFalse()
        ->and(Award::query()->whereKey($award->getKey())->exists())->toBeFalse();
});
