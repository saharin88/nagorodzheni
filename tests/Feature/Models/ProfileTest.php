<?php

use App\Models\Awardee;
use App\Models\Profile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;

it('defaults the AI-generated flag to false', function () {
    $profile = Profile::factory()->create();

    expect($profile->is_ai_generated)->toBeFalse();
});

it('shares one profile between the award records of a person', function () {
    $profile = Profile::factory()->create(['title' => 'Білецький Андрій Євгенійович']);

    $heroRecord = Awardee::factory()->create([
        'full_name' => 'Білецькому Андрію Євгенійовичу',
        'full_name_nominative' => 'Білецький Андрій Євгенійович',
    ]);
    $orderRecord = Awardee::factory()->create([
        'full_name' => 'Білецькому Андрію Євгенійовичу',
        'full_name_nominative' => 'Білецький Андрій Євгенійович',
    ]);

    $heroRecord->profileLink()->updateOrCreate([], ['profile_id' => $profile->getKey()]);
    $orderRecord->profileLink()->updateOrCreate([], ['profile_id' => $profile->getKey()]);

    expect($profile->awardees()->count())->toBe(2)
        ->and($heroRecord->fresh()->profile?->is($profile))->toBeTrue()
        ->and($orderRecord->fresh()->profile?->is($profile))->toBeTrue();
});

it('keeps one profile per award record', function () {
    $awardee = Awardee::factory()->create();
    $profile = Profile::factory()->create();

    $awardee->profileLink()->updateOrCreate([], ['profile_id' => $profile->getKey()]);

    expect(fn () => $awardee->profileLink()->create(['profile_id' => $profile->getKey()]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('removes the pivot link when the award record is deleted and keeps the shared profile', function () {
    $profile = Profile::factory()->create();

    $first = Awardee::factory()->create();
    $second = Awardee::factory()->create();

    $first->profileLink()->updateOrCreate([], ['profile_id' => $profile->getKey()]);
    $second->profileLink()->updateOrCreate([], ['profile_id' => $profile->getKey()]);

    $first->delete();

    expect(Profile::query()->whereKey($profile->getKey())->exists())->toBeTrue()
        ->and($profile->awardees()->count())->toBe(1);

    $second->delete();

    // The profile belongs to the person, so it outlives the records that showed it.
    expect(Profile::query()->whereKey($profile->getKey())->exists())->toBeTrue()
        ->and($profile->awardees()->count())->toBe(0);
});

it('removes the pivot link when the profile is deleted', function () {
    $profile = Profile::factory()->create();
    $awardee = Awardee::factory()->create();

    $awardee->profileLink()->updateOrCreate([], ['profile_id' => $profile->getKey()]);

    $profile->delete();

    $this->assertDatabaseMissing('awardee_profile', [
        'awardee_id' => $awardee->getKey(),
    ]);

    expect($awardee->fresh()->profile)->toBeNull();
});

it('finds the profiles by the title ignoring the Cyrillic case and apostrophes', function () {
    Profile::factory()->create(['title' => 'Пономаренко В\'ячеслав Анатолійович']);
    Profile::factory()->create(['title' => 'Стус Василь Семенович']);

    $titles = Profile::query()
        ->searchByTitle('пономаренко в’ячеслав')
        ->pluck('title')
        ->all();

    expect($titles)->toBe(['Пономаренко В\'ячеслав Анатолійович']);
});

it('treats the percent and underscore of the search as literal characters', function () {
    Profile::factory()->create(['title' => 'Стус Василь Семенович']);

    expect(Profile::query()->searchByTitle('Стус_Василь')->count())->toBe(0)
        ->and(Profile::query()->searchByTitle('Стус%Василь')->count())->toBe(0);
});

it('resolves an external photo url as is', function () {
    $profile = Profile::factory()->create([
        'photo' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
    ]);

    expect($profile->hasExternalPhoto())->toBeTrue()
        ->and($profile->photoUrl())->toBe('https://upload.wikimedia.org/wikipedia/commons/example.jpg');
});

it('resolves a stored photo through the public disk', function () {
    Storage::fake('public');

    $profile = Profile::factory()->create(['photo' => 'profile-photos/example.jpg']);

    expect($profile->hasExternalPhoto())->toBeFalse()
        ->and($profile->photoUrl())->toBe(Storage::disk('public')->url('profile-photos/example.jpg'));
});

it('has no photo url when the photo is empty', function () {
    $profile = Profile::factory()->create(['photo' => null]);

    expect($profile->photoUrl())->toBeNull()
        ->and($profile->hasExternalPhoto())->toBeFalse();
});
