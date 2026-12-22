<?php

use App\Contracts\RadaAwardDecreeSynchronizer;

it('imports the Rada decrees and prints the statistics', function () {
    $this->mock(RadaAwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->once()
        ->with(1998, 2000)
        ->andReturn([
            'added' => 2,
            'awardees' => 3,
            'skipped' => 4,
            'noText' => 5,
            'failedLists' => 1,
            'failedDownloads' => 6,
            'zeroAwardees' => 1,
        ]);

    $this->artisan('decrees:sync-rada', ['--from' => '1998', '--to' => '2000'])
        ->expectsOutput(__('Looking for the new decrees about state awards on the Verkhovna Rada site...'))
        ->expectsOutput(__('New decrees added: :count', ['count' => 2]))
        ->expectsOutput(__('Imported awardees: :count', ['count' => 3]))
        ->expectsOutput(__('Decrees stored without awardees: :count', ['count' => 1]))
        ->expectsOutput(__('Decrees skipped: :count', ['count' => 4]))
        ->expectsOutput(__('Decrees without text: :count', ['count' => 5]))
        ->expectsOutput(__('Failed decree searches: :count', ['count' => 1]))
        ->expectsOutput(__('Failed decree downloads: :count', ['count' => 6]))
        ->assertSuccessful();
});

it('rejects the invalid year and the reversed period', function () {
    $this->mock(RadaAwardDecreeSynchronizer::class)->shouldNotReceive('sync');

    $this->artisan('decrees:sync-rada', ['--from' => '98'])
        ->expectsOutput(__('The --:option option must be a four-digit year: :value', ['option' => 'from', 'value' => '98']))
        ->assertFailed();

    $this->artisan('decrees:sync-rada', ['--from' => '2000', '--to' => '1998'])
        ->expectsOutput(__('The period start year must not be later than its end year.'))
        ->assertFailed();
});
