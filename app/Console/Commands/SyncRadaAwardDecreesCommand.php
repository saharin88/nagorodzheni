<?php

namespace App\Console\Commands;

use App\Contracts\RadaAwardDecreeSynchronizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('decrees:sync-rada {--from=1991 : The first year of the period to search the decrees for} {--to=1999 : The last year of the period to search the decrees for}')]
#[Description('Import the decrees about state awards and their awardees from the Verkhovna Rada site')]
class SyncRadaAwardDecreesCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(RadaAwardDecreeSynchronizer $synchronizer): int
    {
        try {
            $fromYear = $this->parseYearOption('from', $this->option('from'));
            $toYear = $this->parseYearOption('to', $this->option('to'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($fromYear > $toYear) {
            $this->error(__('The period start year must not be later than its end year.'));

            return self::FAILURE;
        }

        $this->info(__('Looking for the new decrees about state awards on the Verkhovna Rada site...'));

        $result = $synchronizer->sync($fromYear, $toYear);

        $this->info(__('New decrees added: :count', ['count' => $result['added']]));
        $this->info(__('Imported awardees: :count', ['count' => $result['awardees']]));

        if ($result['zeroAwardees'] > 0) {
            $this->warn(__('Decrees stored without awardees: :count', ['count' => $result['zeroAwardees']]));
        }
        if ($result['skipped'] > 0) {
            $this->line(__('Decrees skipped: :count', ['count' => $result['skipped']]));
        }
        if ($result['noText'] > 0) {
            $this->warn(__('Decrees without text: :count', ['count' => $result['noText']]));
        }
        if ($result['failedLists'] > 0) {
            $this->error(__('Failed decree searches: :count', ['count' => $result['failedLists']]));
        }
        if ($result['failedDownloads'] > 0) {
            $this->error(__('Failed decree downloads: :count', ['count' => $result['failedDownloads']]));
        }

        return self::SUCCESS;
    }

    private function parseYearOption(string $name, mixed $value): int
    {
        if (! is_string($value) || preg_match('/^\d{4}$/', $value) !== 1) {
            throw new InvalidArgumentException(__('The --:option option must be a four-digit year: :value', [
                'option' => $name,
                'value' => is_scalar($value) ? (string) $value : '',
            ]));
        }

        return (int) $value;
    }
}
