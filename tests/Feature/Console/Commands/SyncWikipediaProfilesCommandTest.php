<?php

use App\Jobs\SyncWikipediaProfilesJob;
use App\Models\Awardee;
use App\Models\Decree;
use Illuminate\Support\Facades\Queue;

it('queues wikipedia profile sync jobs for the decree number filter', function () {
    Queue::fake([SyncWikipediaProfilesJob::class]);

    $decree = Decree::factory()->create(['number' => '875/2026']);
    $otherDecree = Decree::factory()->create(['number' => '876/2026']);

    $first = Awardee::factory()->for($decree, 'decree')->create();
    $second = Awardee::factory()->for($decree, 'decree')->create();
    $third = Awardee::factory()->for($decree, 'decree')->create();
    Awardee::factory()->for($otherDecree, 'decree')->create();

    $this->artisan('wikipedia:profiles:sync', [
        '--decree-number' => '875/2026',
        '--chunk' => 2,
    ])
        ->expectsOutput(__('Awardee records queued for Wikipedia sync: :count', ['count' => 3]))
        ->expectsOutput(__('Queued jobs: :count', ['count' => 2]))
        ->assertSuccessful();

    Queue::assertPushedTimes(SyncWikipediaProfilesJob::class, 2);
    Queue::assertPushed(SyncWikipediaProfilesJob::class, fn (SyncWikipediaProfilesJob $job): bool => $job->awardeeIds === [(int) $first->getKey(), (int) $second->getKey()]);
    Queue::assertPushed(SyncWikipediaProfilesJob::class, fn (SyncWikipediaProfilesJob $job): bool => $job->awardeeIds === [(int) $third->getKey()]);
});

it('fails when the chunk option is not a positive integer', function () {
    Queue::fake([SyncWikipediaProfilesJob::class]);

    $this->artisan('wikipedia:profiles:sync', ['--chunk' => '0'])
        ->expectsOutput(__('The --:option option must be a positive integer.', ['option' => 'chunk']))
        ->assertFailed();

    Queue::assertNothingPushed();
});
