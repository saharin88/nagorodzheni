<?php

namespace App\Console\Commands;

use App\Jobs\SyncWikipediaProfilesJob;
use App\Models\Awardee;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

#[Signature('wikipedia:profiles:sync
    {--awardee-id= : Sync one awardee record by its numeric ID}
    {--award-id= : Sync awardees of one award ID}
    {--decree-id= : Sync awardees of one decree ID}
    {--decree-number= : Sync awardees of one decree number, for example 1131/2026}
    {--chunk=500 : Number of awardee records per queued job}
    {--queue= : Queue name to dispatch the jobs to}')]
#[Description('Queue Wikipedia profile synchronization jobs for awardee records')]
class SyncWikipediaProfilesCommand extends Command
{
    private bool $hasInvalidOption = false;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $chunk = $this->parsePositiveIntegerOption('chunk', $this->option('chunk'));

        if ($chunk === null || $this->hasInvalidOption) {
            return self::FAILURE;
        }

        $query = $this->buildAwardeesQuery();

        if ($this->hasInvalidOption) {
            return self::FAILURE;
        }

        $total = (clone $query)->count('awardees.id');

        if ($total === 0) {
            $this->warn(__('No awardee records match the given filters.'));

            return self::SUCCESS;
        }

        $queued = 0;
        $jobs = 0;
        $queueName = is_string($this->option('queue')) && $this->option('queue') !== ''
            ? (string) $this->option('queue')
            : null;

        $query
            ->select('awardees.id')
            ->orderBy('awardees.id')
            ->chunkById($chunk, function (Collection $awardees) use (&$queued, &$jobs, $queueName): void {
                /** @var array<int> $awardeeIds */
                $awardeeIds = $awardees
                    ->pluck('id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->all();

                $dispatch = SyncWikipediaProfilesJob::dispatch($awardeeIds);

                if ($queueName !== null) {
                    $dispatch->onQueue($queueName);
                }

                $queued += count($awardeeIds);
                $jobs++;
            });

        $this->info(__('Awardee records queued for Wikipedia sync: :count', ['count' => $queued]));
        $this->info(__('Queued jobs: :count', ['count' => $jobs]));

        return self::SUCCESS;
    }

    /**
     * @return Builder<Awardee>
     */
    private function buildAwardeesQuery(): Builder
    {
        $query = Awardee::query();

        $awardeeId = $this->parsePositiveIntegerOption('awardee-id', $this->option('awardee-id'));
        $awardId = $this->parsePositiveIntegerOption('award-id', $this->option('award-id'));
        $decreeId = $this->parsePositiveIntegerOption('decree-id', $this->option('decree-id'));
        $decreeNumber = trim((string) $this->option('decree-number'));

        if ($awardeeId !== null) {
            $query->whereKey($awardeeId);
        }

        if ($awardId !== null) {
            $query->where('awardees.award_id', $awardId);
        }

        if ($decreeId !== null) {
            $query->where('awardees.decree_id', $decreeId);
        }

        if ($decreeNumber !== '') {
            $query->whereHas('decree', fn (Builder $builder): Builder => $builder->where('number', $decreeNumber));
        }

        return $query;
    }

    private function parsePositiveIntegerOption(string $name, mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) && $value > 0) {
            return $value;
        }

        if (! is_string($value) || preg_match('/^\d+$/', $value) !== 1 || (int) $value < 1) {
            $this->error(__('The --:option option must be a positive integer.', ['option' => $name]));
            $this->hasInvalidOption = true;

            return null;
        }

        return (int) $value;
    }
}
