<?php

use App\Contracts\AwardDecreeSynchronizer;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('reports the decrees and the awardees it has imported', function () {
    $this->mock(AwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->once()
        ->andReturn(['added' => 2, 'awardees' => 5, 'amendments' => 0, 'skipped' => 0, 'failedSearches' => 0]);

    $this->artisan('decrees:sync')
        ->expectsOutput(__('Looking for the new decrees about state awards...'))
        ->expectsOutput(__('New decrees added: :count', ['count' => 2]))
        ->expectsOutput(__('Imported awardees: :count', ['count' => 5]))
        ->expectsOutput(__('Linked amendments: :count', ['count' => 0]))
        ->assertSuccessful();
});

it('reports the decrees it has skipped because of errors', function () {
    $this->mock(AwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->once()
        ->andReturn(['added' => 0, 'awardees' => 0, 'amendments' => 0, 'skipped' => 3, 'failedSearches' => 0]);

    $this->artisan('decrees:sync')
        ->expectsOutput(__('Looking for the new decrees about state awards...'))
        ->expectsOutput(__('Decrees skipped because of errors: :total', ['total' => 3]))
        ->assertSuccessful();
});

it('reports the searches it has failed to read', function () {
    $this->mock(AwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->once()
        ->andReturn(['added' => 0, 'awardees' => 0, 'amendments' => 0, 'skipped' => 0, 'failedSearches' => 2]);

    $this->artisan('decrees:sync')
        ->expectsOutput(__('Looking for the new decrees about state awards...'))
        ->expectsOutput(__('Failed decree searches: :count', ['count' => 2]))
        ->assertSuccessful();
});

it('is scheduled hourly in the daytime timezone window of the site', function () {
    $this->artisan('schedule:list')->assertSuccessful();

    $event = collect(app(Schedule::class)->events())
        ->sole(fn (Event $event): bool => str_contains((string) $event->command, 'decrees:sync'));

    expect($event->expression)->toBe('0 * * * *')
        ->and($event->timezone)->toBe('Europe/Kyiv')
        ->and($event->withoutOverlapping)->toBeTrue();
});
it('passes the period to the synchronizer when the options are given', function () {
    $this->mock(AwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->once()
        ->with('2010-01-01', '2013-12-31')
        ->andReturn(['added' => 0, 'awardees' => 0, 'amendments' => 0, 'skipped' => 0, 'failedSearches' => 0]);
    $this->artisan('decrees:sync', ['--from' => '2010-01-01', '--to' => '2013-12-31'])
        ->expectsOutput(__('Looking for the new decrees about state awards...'))
        ->expectsOutput(__('New decrees added: :count', ['count' => 0]))
        ->assertSuccessful();
});
it('rejects a date of the period that is not in the Y-m-d format', function () {
    $this->mock(AwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->never();
    $this->artisan('decrees:sync', ['--from' => '01-01-2010'])
        ->expectsOutput(__('The --:option option must be a date in the Y-m-d format: :value', [
            'option' => 'from',
            'value' => '01-01-2010',
        ]))
        ->assertFailed();
});
it('requires the start date when the end date is given', function () {
    $this->mock(AwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->never();
    $this->artisan('decrees:sync', ['--to' => '2013-12-31'])
        ->expectsOutput(__('The --from option is required when the --to option is given.'))
        ->assertFailed();
});
