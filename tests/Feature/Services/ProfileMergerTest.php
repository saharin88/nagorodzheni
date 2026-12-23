<?php

use App\Contracts\ProfileMerger;
use App\Models\Awardee;
use App\Models\Profile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

it('links award records to the profile with the most linked award records', function () {
    $primaryProfile = Profile::factory()->create(['title' => 'Шевченко Тарас Григорович']);
    $duplicateProfile = Profile::factory()->create(['title' => 'Шевченко Т. Г.']);

    $primaryAwardees = Awardee::factory()->count(2)->create();
    $duplicateAwardee = Awardee::factory()->create();

    foreach ($primaryAwardees as $awardee) {
        $awardee->profileLink()->create(['profile_id' => $primaryProfile->getKey()]);
    }
    $duplicateAwardee->profileLink()->create(['profile_id' => $duplicateProfile->getKey()]);

    $mergedProfile = app(ProfileMerger::class)->merge(
        Profile::query()->whereKey([$duplicateProfile->getKey(), $primaryProfile->getKey()])->get(),
    );

    expect($mergedProfile->is($primaryProfile))->toBeTrue()
        ->and($duplicateAwardee->fresh()->profile?->is($primaryProfile))->toBeTrue();

    $this->assertDatabaseMissing('profiles', ['id' => $duplicateProfile->getKey()]);
    $this->assertDatabaseCount('profiles', 1);
    $this->assertDatabaseCount('awardee_profile', 3);
});

it('merges profiles in the link count order rather than selection order', function () {
    $smallProfile = Profile::factory()->create();
    $largeProfile = Profile::factory()->create();

    Awardee::factory()->create()->profileLink()->create(['profile_id' => $smallProfile->getKey()]);
    foreach (Awardee::factory()->count(3)->create() as $awardee) {
        $awardee->profileLink()->create(['profile_id' => $largeProfile->getKey()]);
    }

    $mergedProfile = app(ProfileMerger::class)->merge(
        Profile::query()->whereKey([$smallProfile->getKey(), $largeProfile->getKey()])->orderBy('id')->get(),
    );

    expect($mergedProfile->is($largeProfile))->toBeTrue()
        ->and(Profile::query()->whereKey($smallProfile->getKey())->exists())->toBeFalse();
});

it('merges profiles with an equal link count into the oldest one', function () {
    $oldestProfile = Profile::factory()->create();
    $newestProfile = Profile::factory()->create();

    Awardee::factory()->create()->profileLink()->create(['profile_id' => $oldestProfile->getKey()]);
    Awardee::factory()->create()->profileLink()->create(['profile_id' => $newestProfile->getKey()]);

    $mergedProfile = app(ProfileMerger::class)->merge(
        Profile::query()->whereKey([$oldestProfile->getKey(), $newestProfile->getKey()])->orderByDesc('id')->get(),
    );

    expect($mergedProfile->is($oldestProfile))->toBeTrue()
        ->and(Profile::query()->whereKey($newestProfile->getKey())->exists())->toBeFalse();
});

it('keeps profiles that were not selected and their award records', function () {
    $primaryProfile = Profile::factory()->create();
    $duplicateProfile = Profile::factory()->create();
    $untouchedProfile = Profile::factory()->create();

    $primaryAwardee = Awardee::factory()->create();
    $primaryAwardee->profileLink()->create(['profile_id' => $primaryProfile->getKey()]);
    $duplicateAwardee = Awardee::factory()->create();
    $duplicateAwardee->profileLink()->create(['profile_id' => $duplicateProfile->getKey()]);
    $untouchedAwardee = Awardee::factory()->create();
    $untouchedAwardee->profileLink()->create(['profile_id' => $untouchedProfile->getKey()]);

    app(ProfileMerger::class)->merge(
        Profile::query()->whereKey([$primaryProfile->getKey(), $duplicateProfile->getKey()])->get(),
    );

    expect($untouchedAwardee->fresh()->profile?->is($untouchedProfile))->toBeTrue()
        ->and(Profile::query()->whereKey($untouchedProfile->getKey())->exists())->toBeTrue();
});

it('refuses to merge fewer than two profiles', function () {
    $profile = Profile::factory()->create();

    app(ProfileMerger::class)->merge(
        Profile::query()->whereKey($profile->getKey())->get(),
    );
})->throws(InvalidArgumentException::class, 'Виберіть щонайменше два профілі для об\'єднання.');

it('merges profiles without award records into the oldest one', function () {
    $oldestProfile = Profile::factory()->create();
    $newestProfile = Profile::factory()->create();

    app(ProfileMerger::class)->merge(
        Profile::query()->whereKey([$newestProfile->getKey(), $oldestProfile->getKey()])->get(),
    );

    expect(Profile::query()->whereKey($oldestProfile->getKey())->exists())->toBeTrue()
        ->and(Profile::query()->whereKey($newestProfile->getKey())->exists())->toBeFalse();
});

it('removes the stored photo of a merged duplicate profile', function () {
    Storage::fake('public');
    Storage::disk('public')->put('profile-photos/primary.jpg', 'primary photo');
    Storage::disk('public')->put('profile-photos/duplicate.jpg', 'duplicate photo');

    $primaryProfile = Profile::factory()->create(['photo' => 'profile-photos/primary.jpg']);
    $duplicateProfile = Profile::factory()->create(['photo' => 'profile-photos/duplicate.jpg']);

    Awardee::factory()->count(2)->create()->each(
        fn (Awardee $awardee) => $awardee->profileLink()->create(['profile_id' => $primaryProfile->getKey()]),
    );
    Awardee::factory()->create()->profileLink()->create(['profile_id' => $duplicateProfile->getKey()]);

    app(ProfileMerger::class)->merge(
        Profile::query()->whereKey([$primaryProfile->getKey(), $duplicateProfile->getKey()])->get(),
    );

    Storage::disk('public')->assertExists('profile-photos/primary.jpg');
    Storage::disk('public')->assertMissing('profile-photos/duplicate.jpg');
});

it('keeps a stored photo that is still used by another profile', function () {
    Storage::fake('public');
    Storage::disk('public')->put('profile-photos/shared.jpg', 'shared photo');

    $primaryProfile = Profile::factory()->create(['photo' => 'profile-photos/shared.jpg']);
    $duplicateProfile = Profile::factory()->create(['photo' => 'profile-photos/shared.jpg']);
    $untouchedProfile = Profile::factory()->create(['photo' => 'profile-photos/shared.jpg']);

    Awardee::factory()->count(2)->create()->each(
        fn (Awardee $awardee) => $awardee->profileLink()->create(['profile_id' => $primaryProfile->getKey()]),
    );
    Awardee::factory()->create()->profileLink()->create(['profile_id' => $duplicateProfile->getKey()]);

    app(ProfileMerger::class)->merge(
        Profile::query()->whereKey([$primaryProfile->getKey(), $duplicateProfile->getKey()])->get(),
    );

    Storage::disk('public')->assertExists('profile-photos/shared.jpg');
    expect($untouchedProfile->refresh()->photo)->toBe('profile-photos/shared.jpg');
});

it('does not treat an external photo link as a local file', function () {
    Storage::fake('public');

    $primaryProfile = Profile::factory()->create([
        'photo' => 'https://upload.wikimedia.org/wikipedia/commons/primary.jpg',
    ]);
    $duplicateProfile = Profile::factory()->create([
        'photo' => 'https://upload.wikimedia.org/wikipedia/commons/duplicate.jpg',
    ]);

    Awardee::factory()->count(2)->create()->each(
        fn (Awardee $awardee) => $awardee->profileLink()->create(['profile_id' => $primaryProfile->getKey()]),
    );
    Awardee::factory()->create()->profileLink()->create(['profile_id' => $duplicateProfile->getKey()]);

    app(ProfileMerger::class)->merge(
        Profile::query()->whereKey([$primaryProfile->getKey(), $duplicateProfile->getKey()])->get(),
    );

    expect($primaryProfile->refresh()->photo)
        ->toBe('https://upload.wikimedia.org/wikipedia/commons/primary.jpg')
        ->and(Profile::query()->whereKey($duplicateProfile->getKey())->exists())->toBeFalse();
});
