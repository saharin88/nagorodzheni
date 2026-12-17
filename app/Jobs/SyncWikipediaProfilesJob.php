<?php

namespace App\Jobs;

use App\Models\Awardee;
use App\Services\WikipediaProfileSynchronizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Tries(3)]
#[Timeout(900)]
#[Backoff([5, 30, 120])]
class SyncWikipediaProfilesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  array<int>  $awardeeIds
     */
    public function __construct(
        public array $awardeeIds
    ) {}

    public function handle(WikipediaProfileSynchronizer $synchronizer): void
    {
        if ($this->awardeeIds === []) {
            return;
        }

        $awardees = Awardee::query()
            ->whereIn('id', $this->awardeeIds)
            ->with(['wikipediaProfile'])
            ->get();

        foreach ($awardees as $awardee) {
            try {
                $synchronizer->syncAwardee($awardee);
            } catch (Throwable $exception) {
                Log::warning('Wikipedia profile sync failed for one awardee record.', [
                    'awardee_id' => $awardee->getKey(),
                    'exception' => $exception,
                ]);
            }
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error(__('Wikipedia profiles synchronization job failed.'), [
            'awardee_ids' => $this->awardeeIds,
            'exception' => $exception,
        ]);
    }
}
