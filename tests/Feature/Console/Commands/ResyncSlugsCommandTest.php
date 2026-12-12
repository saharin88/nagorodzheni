<?php

use App\Models\Award;
use App\Models\Awardee;

it('rewrites the stored award slugs per the resolution', function () {
    $award = Award::factory()->create(['name' => 'Герой України', 'slug' => 'heroy-ukrayiny']);

    $this->artisan('slugs:resync')
        ->expectsOutput(__(':entity: checked :checked, updated :updated', [
            'entity' => __('Awards'),
            'checked' => 1,
            'updated' => 1,
        ]))
        ->assertSuccessful();

    expect($award->refresh()->slug)->toBe('heroi-ukrainy');
});

it('rewrites the stored awardee slugs per the resolution', function () {
    $awardee = Awardee::factory()->create([
        'full_name' => 'Сергієнко Андрій Петрович',
        'slug' => 'serhiyenko-andriy-petrovych',
    ]);

    $this->artisan('slugs:resync')->assertSuccessful();

    expect($awardee->refresh()->slug)->toBe('serhiienko-andrii-petrovych');
});

it('reports the changes without writing them on a dry run', function () {
    $award = Award::factory()->create(['name' => 'Герой України', 'slug' => 'heroy-ukrayiny']);

    $this->artisan('slugs:resync', ['--dry-run' => true])
        ->expectsOutput(__('Dry run: nothing is written.'))
        ->expectsOutput(__(':entity: checked :checked, to update :updated', [
            'entity' => __('Awards'),
            'checked' => 1,
            'updated' => 1,
        ]))
        ->expectsOutput('  heroy-ukrayiny -> heroi-ukrainy')
        ->assertSuccessful();

    expect($award->refresh()->slug)->toBe('heroy-ukrayiny');
});

it('changes nothing on a second run', function () {
    $award = Award::factory()->create(['name' => 'Герой України', 'slug' => 'heroy-ukrayiny']);
    Awardee::factory()->for($award)->create(['full_name' => 'Шевченко Тарас Григорович']);

    $this->artisan('slugs:resync')->assertSuccessful();

    $this->artisan('slugs:resync')
        ->expectsOutput(__(':entity: checked :checked, updated :updated', [
            'entity' => __('Awards'),
            'checked' => 1,
            'updated' => 0,
        ]))
        ->expectsOutput(__(':entity: checked :checked, updated :updated', [
            'entity' => __('Awardees'),
            'checked' => 1,
            'updated' => 0,
        ]))
        ->assertSuccessful();
});
